<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-27 10:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\SupplierShareLink;

use App\Actions\Procurement\OrgSupplier\PrepareSupplierPurchaseOrder;
use App\Actions\SupplyChain\SupplierShareLink\UI\GetSupplierPortalOrderNow;
use App\Enums\Procurement\SupplierOrderProposal\SupplierOrderProposalStateEnum;
use App\Models\Procurement\SupplierOrderProposal;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The supplier proposes, from its portal, lines of its Propose an order tab for the months it chose: only a line still
 * offered there can be proposed, in any quantity above zero: the buyer settles the quantity on accepting. With them it
 * may offer another unit price or MOQ (cartons) per product, kept on each organisation's line only when it differs
 * from the product's own; nothing changes until a buyer accepts. Each line waits for the buyer of its organisation,
 * who is told once per organisation.
 */
class StoreSupplierPortalOrderProposal
{
    use AsAction;

    public const int MAX_LINES = 200;

    /**
     * @param  list<array{id: int, quantity_units: float}>  $lines
     * @param  array<int, array{unit_cost?: float|null, minimum_carton_order?: int|null}>  $terms  keyed by supplier product id
     *
     * @return Collection<int, SupplierOrderProposal>
     *
     * @throws ValidationException
     */
    public function handle(SupplierShareLink $link, array $lines, ?string $note, int $horizonMonths = GetSupplierPortalOrderNow::DEFAULT_HORIZON_MONTHS, array $terms = []): Collection
    {
        $supplier  = $link->supplier;
        $proposals = DB::transaction(function () use ($supplier, $link, $lines, $note, $horizonMonths, $terms) {
            Supplier::whereKey($supplier->id)->lockForUpdate()->first();

            return $this->store($supplier, $link, $lines, $note, GetSupplierPortalOrderNow::horizonMonths($horizonMonths), $terms);
        });

        $proposals->groupBy('org_supplier_id')->each(fn (Collection $proposalsOfOrgSupplier) => NotifyPurchasingOfSupplierOrderProposal::run($proposalsOfOrgSupplier));

        return $proposals;
    }

    /**
     * @param  list<array{id: int, quantity_units: float}>  $lines
     * @param  array<int, array{unit_cost?: float|null, minimum_carton_order?: int|null}>  $terms
     *
     * @return Collection<int, SupplierOrderProposal>
     *
     * @throws ValidationException
     */
    private function store(Supplier $supplier, SupplierShareLink $link, array $lines, ?string $note, int $horizonMonths, array $terms): Collection
    {
        $offered = GetSupplierPortalOrderNow::make()->lines($supplier, horizonMonths: $horizonMonths)->keyBy('id');

        $chosen = collect($lines)->keyBy('id')->filter(fn (array $line, int $id) => $offered->has($id));
        if ($chosen->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('These products no longer need ordering. Reload the page to see what we need now.')]);
        }

        return $chosen->map(function (array $line, int $id) use ($offered, $supplier, $link, $note, $horizonMonths, $terms) {
            $offeredLine = $offered->get($id);
            $productTerm = $terms[$offeredLine['supplier_product_id']] ?? [];

            return SupplierOrderProposal::create([
                'group_id'                      => $supplier->group_id,
                'organisation_id'               => $offeredLine['organisation_id'],
                'supplier_id'                   => $supplier->id,
                'org_supplier_id'               => $offeredLine['org_supplier_id'],
                'org_supplier_product_id'       => $id,
                'supplier_product_id'           => $offeredLine['supplier_product_id'],
                'supplier_share_link_id'        => $link->id,
                'supplier_portal_contact_id'    => $link->supplier_portal_contact_id,
                'state'                         => SupplierOrderProposalStateEnum::PENDING,
                'bucket'                        => $offeredLine['bucket'],
                'horizon_months'                => $horizonMonths,
                'suggested_quantity_units'      => $offeredLine['quantity_units'],
                'quantity_units'                => (float) $line['quantity_units'],
                'unit_cost'                     => $offeredLine['unit_cost'],
                'proposed_unit_cost'            => $this->changedCost($productTerm['unit_cost'] ?? null, (float) $offeredLine['unit_cost']),
                'proposed_minimum_carton_order' => $this->changedMinimum($productTerm['minimum_carton_order'] ?? null, $offeredLine['minimum_carton_order']),
                'supplier_note'                 => $note,
            ]);
        })->values();
    }

    private function changedCost(?float $proposed, float $current): ?float
    {
        return $proposed !== null && round($proposed, 4) !== round($current, 4) ? round($proposed, 4) : null;
    }

    private function changedMinimum(?int $proposed, ?int $current): ?int
    {
        return $proposed !== null && $proposed !== $current ? $proposed : null;
    }

    public function asController(string $token, Request $request): JsonResponse
    {
        $link = SupplierShareLink::findLiveByToken($token);
        abort_if($link->needsCode(), 403);

        $validated = Validator::make($request->all(), [
            'lines'                          => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*.id'                     => ['required', 'integer', 'distinct'],
            'lines.*.quantity_units'         => ['required', 'numeric', 'gt:0'],
            'horizon_months'                 => ['nullable', 'integer', 'min:1', 'max:'.PrepareSupplierPurchaseOrder::MAX_HORIZON_MONTHS],
            'terms'                          => ['nullable', 'array', 'max:'.self::MAX_LINES],
            'terms.*.supplier_product_id'    => ['required', 'integer', 'distinct'],
            'terms.*.unit_cost'              => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'terms.*.minimum_carton_order'   => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'note'                           => ['nullable', 'string', 'max:2000'],
        ])->validate();

        $horizonMonths = GetSupplierPortalOrderNow::horizonMonths($validated['horizon_months'] ?? null);
        $terms         = collect($validated['terms'] ?? [])->mapWithKeys(fn (array $term) => [(int) $term['supplier_product_id'] => [
            'unit_cost'            => isset($term['unit_cost']) ? (float) $term['unit_cost'] : null,
            'minimum_carton_order' => isset($term['minimum_carton_order']) ? (int) $term['minimum_carton_order'] : null,
        ]])->all();

        $proposals = $this->handle(
            $link,
            array_map(fn (array $line) => ['id' => (int) $line['id'], 'quantity_units' => (float) $line['quantity_units']], $validated['lines']),
            $validated['note'] ?? null,
            $horizonMonths,
            $terms
        );

        return response()->json([
            'proposed'  => $proposals->count(),
            'order_now' => GetSupplierPortalOrderNow::make()->handle($link->supplier, $token, $horizonMonths),
        ]);
    }
}
