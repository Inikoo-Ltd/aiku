<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-27 10:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\SupplierShareLink\UI;

use App\Actions\Procurement\OrgSupplier\PrepareSupplierPurchaseOrder;
use App\Enums\Procurement\SupplierOrderProposal\SupplierOrderProposalStateEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\Procurement\SupplierOrderProposal;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierProduct;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What the supplier can propose we order, direct or through its agent: per organisation, the products that need more
 * than we hold and have coming to last the lead time plus the months chosen (1 to 3), in the quantity Prepare order
 * would put on the draft for that horizon (PrepareSupplierPurchaseOrder::lines, so its gates apply: auto ordering,
 * season, cost, a SKO already on a draft, our largest order of the year). A line waiting for the buyer, or rejected in
 * the last REJECTED_REST_DAYS, is not offered again. The supplier sees the stock state, as on its Sales page, never
 * our quantities. Price and MOQ belong to the supplier product, so every organisation's line of a product shows the
 * same ones.
 */
class GetSupplierPortalOrderNow
{
    use AsObject;

    public const int DEFAULT_HORIZON_MONTHS = 1;

    public const int REJECTED_REST_DAYS = 14;

    public const int HISTORY_DAYS = 90;

    private const array INTERNAL_KEYS = ['org_supplier_id', 'organisation_id'];

    public static function horizonMonths(mixed $months): int
    {
        return min(max((int) $months ?: self::DEFAULT_HORIZON_MONTHS, 1), PrepareSupplierPurchaseOrder::MAX_HORIZON_MONTHS);
    }

    /**
     * The proposals already sent come a page at a time from IndexSupplierPortalOrderProposals.
     *
     * @return array{currency: string|null, horizon_months: int, max_horizon_months: int, organisations: list<array{code: string, name: string}>, lines: list<array<string, mixed>>}
     */
    public function handle(Supplier $supplier, ?string $token = null, int $horizonMonths = self::DEFAULT_HORIZON_MONTHS): array
    {
        $horizonMonths = self::horizonMonths($horizonMonths);

        return [
            'currency'           => $supplier->currency?->code,
            'horizon_months'     => $horizonMonths,
            'max_horizon_months' => PrepareSupplierPurchaseOrder::MAX_HORIZON_MONTHS,
            'organisations'      => $this->orgSuppliers($supplier)
                ->map(fn (OrgSupplier $orgSupplier) => ['code' => $orgSupplier->organisation->code, 'name' => $orgSupplier->organisation->name])
                ->unique('code')->sortBy('code')->values()->all(),
            'lines'              => $this->lines($supplier, $token, $horizonMonths)->map(fn (array $line) => Arr::except($line, self::INTERNAL_KEYS))->values()->all(),
        ];
    }

    /**
     * @return Collection<int, OrgSupplier>
     */
    private function orgSuppliers(Supplier $supplier): Collection
    {
        return $supplier->orgSuppliers()->where('status', true)->with('organisation')->get()
            ->filter(fn (OrgSupplier $orgSupplier) => $orgSupplier->organisation->type !== OrganisationTypeEnum::AGENT);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function lines(Supplier $supplier, ?string $token = null, int $horizonMonths = self::DEFAULT_HORIZON_MONTHS): Collection
    {
        $horizonMonths = self::horizonMonths($horizonMonths);
        $orgSuppliers  = $this->orgSuppliers($supplier);

        $resting = SupplierOrderProposal::where('supplier_id', $supplier->id)
            ->where(fn ($query) => $query->where('state', SupplierOrderProposalStateEnum::PENDING)
                ->orWhere(fn ($query) => $query->where('state', SupplierOrderProposalStateEnum::REJECTED)->where('decided_at', '>', now()->subDays(self::REJECTED_REST_DAYS))))
            ->pluck('org_supplier_product_id')
            ->flip();

        $rows = $orgSuppliers->flatMap(fn (OrgSupplier $orgSupplier) => collect(PrepareSupplierPurchaseOrder::make()->lines($orgSupplier, $horizonMonths))
            ->filter(fn (array $line) => !$resting->has($line['org_supplier_product_id']))
            ->map(fn (array $line) => [...$line, 'org_supplier' => $orgSupplier]));

        if ($rows->isEmpty()) {
            return collect();
        }

        $orgSupplierProducts = OrgSupplierProduct::whereIn('id', $rows->pluck('org_supplier_product_id'))->pluck('supplier_product_id', 'id');
        $products            = SupplierProduct::whereIn('id', $orgSupplierProducts->values())->with(['image', 'tradeUnits.image'])->get()->keyBy('id');

        return $rows->map(function (array $row) use ($orgSupplierProducts, $products, $token) {
            $product    = $products->get($orgSupplierProducts->get($row['org_supplier_product_id']));
            $imageOwner = $product?->image_id ? $product : $product?->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null);
            $perCarton  = (int) ($product?->units_per_carton ?? 0);
            $units      = round((float) $row['quantity_units'], 3);

            return [
                'id'                   => $row['org_supplier_product_id'],
                'org_supplier_id'      => $row['org_supplier']->id,
                'organisation_id'      => $row['org_supplier']->organisation_id,
                'supplier_product_id'  => $product?->id,
                'code'                 => $product?->code,
                'name'                 => $product?->name,
                'image'                => $imageOwner?->imageSources(80, 80),
                'image_full'           => $imageOwner?->image ? IndexSupplierPortalProducts::make()->fullResolutionUrls($imageOwner->image, $token) : null,
                'organisation'         => $row['org_supplier']->organisation->name,
                'organisation_code'    => $row['org_supplier']->organisation->code,
                'bucket'               => $row['bucket'],
                'quantity_units'       => $units,
                'units_per_carton'     => $perCarton ?: null,
                'unit_cost'            => (float) ($product?->cost ?? 0),
                'minimum_carton_order' => $product?->minimum_carton_order ? (int) $product->minimum_carton_order : null,
                'value'                => round((float) $row['cost'], 2),
            ];
        })->sortBy(fn (array $line) => [$line['organisation'], array_search($line['bucket'], PrepareSupplierPurchaseOrder::HORIZON_BUCKETS, true), (string) $line['code']])->values();
    }
}
