<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Sep 2026 18:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\ProductionOutput;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\GetJobOrderDestinationAllocation;
use App\Actions\Production\JobOrder\ReceiveJobOrderIntoStock;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Inventory\Location;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\JobOrder;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class PutAwayFinishedJobOrder extends OrgAction
{
    /**
     * A partner bay takes the whole trip; stock goes item by item, each to its own location.
     *
     * @param  array<int, int>  $jobOrderIds
     * @param  string|array<int, string>  $locations  one code for everything, or job order item id => code
     * @param  array<int, float>  $quantities  job order item id => SKOs to put away now, the rest stays waiting
     * @return array<int, JobOrder>
     */
    public function handle(Warehouse $warehouse, array $jobOrderIds, string|array $locations, bool $allowNewLocations = false, array $quantities = []): array
    {
        $this->skosLeft           = [];
        $this->poolOfItem         = [];
        $this->allocator          = null;
        $this->partnerLocationIds = null;
        $this->bayLineIds         = [];

        $itemIdsByCode = is_string($locations)
            ? [$locations => null]
            : collect($locations)->map(fn ($code, $itemId) => ['code' => mb_strtolower(trim($code)), 'item_id' => (int) $itemId])
                ->groupBy('code')->map(fn ($rows) => $rows->pluck('item_id')->all())->all();

        $this->poolRequestedQuantities($itemIdsByCode, $quantities);
        $note = $this->putAwayNote($quantities);

        $jobOrders = JobOrder::whereIn('id', $jobOrderIds)->orderBy('id')->get();

        foreach ($jobOrders as $jobOrder) {
            if ($jobOrder->organisation_id !== $warehouse->organisation_id) {
                throw ValidationException::withMessages(['job_order' => __('Job order does not belong to this warehouse')]);
            }

            if ($jobOrder->isTrialRun()) {
                throw ValidationException::withMessages(['job_order' => __(':reference is a trial sample: it goes to the office, not into stock', ['reference' => $jobOrder->reference])]);
            }
        }

        $locationsByCode = [];
        foreach (array_keys($itemIdsByCode) as $code) {
            $locationsByCode[$code] = $warehouse->locations()->whereRaw('lower(code) = ?', [mb_strtolower(trim((string) $code))])->first()
                ?? throw ValidationException::withMessages(['location_code' => __('No location :code in this warehouse', ['code' => mb_strtoupper((string) $code)])]);
        }

        return DB::transaction(function () use ($jobOrders, $itemIdsByCode, $locationsByCode, $allowNewLocations, $note) {
            $received = [];

            foreach ($itemIdsByCode as $code => $itemIds) {
                $location = $locationsByCode[$code];

                foreach ($jobOrders as $jobOrder) {
                    $allocations = $this->allocationsFor($jobOrder, $location, $itemIds, $allowNewLocations);
                    if (!$allocations) {
                        continue;
                    }

                    $received[] = ReceiveJobOrderIntoStock::make()->action($jobOrder->refresh(), [
                        'location_id' => $location->id,
                        'allocations' => $allocations,
                        'user_id'     => $this->userId,
                        'note'        => $note,
                    ]);

                    $this->prePickLinesWhollyInTheirBay($jobOrder);
                }
            }

            if (!$received) {
                throw ValidationException::withMessages(['location_id' => __('Nothing from this job order goes to :code', ['code' => collect($locationsByCode)->pluck('code')->implode(', ')])]);
            }

            return $received;
        });
    }

    private ?int $userId = null;

    private ?GetJobOrderDestinationAllocation $allocator = null;

    /** @var Collection<int, int>|null */
    private ?Collection $partnerLocationIds = null;

    /** @var array<string, float> */
    private array $skosLeft = [];

    /** @var array<int, array<int, int>> job order id => ids of the partner lines this put away walked to a bay */
    private array $bayLineIds = [];

    /**
     * HELP-5287: made goods in a partner's bay are that line's stock, exactly like a pre-pick walked over,
     * so the line becomes pre-picked once all of it is there. Left unmarked, the bay stock was read as
     * other pre-picks already staged, the partner order took those lines and this one stayed open forever.
     * A line only partly in the bay waits for the rest, so no walk is asked for goods still being made.
     */
    private function prePickLinesWhollyInTheirBay(JobOrder $jobOrder): void
    {
        $lineIds = $this->bayLineIds[$jobOrder->id] ?? [];
        unset($this->bayLineIds[$jobOrder->id]);
        if (!$lineIds) {
            return;
        }

        $allocator   = GetJobOrderDestinationAllocation::make();
        $jobOrder    = $jobOrder->refresh();
        $made        = collect($allocator->handle($jobOrder))->whereNotNull('line');
        $outstanding = collect($allocator->outstanding($jobOrder))->whereNotNull('line');

        PartnerShoppingListItem::whereIn('id', $lineIds)
            ->whereNull('pre_picked_at')
            ->where('state', ShoppingListItemStateEnum::OPEN)
            ->get()
            ->each(function (PartnerShoppingListItem $line) use ($made, $outstanding) {
                $ofLine    = fn (array $allocation) => $allocation['line']->id === $line->id;
                $allocated = $made->filter($ofLine);
                if ($allocated->isEmpty()) {
                    return;
                }
                $packedIn = $allocated->first()['item']->artefact->packedIn();

                $wholeLineMade = (float) $allocated->sum('quantity') >= round($line->claimedSkos() * $packedIn) - 0.001;
                if ($wholeLineMade && $outstanding->filter($ofLine)->sum('quantity') <= 0) {
                    $line->update(['pre_picked_at' => now()]);
                }
            });
    }

    /** @var array<int, string> */
    private array $poolOfItem = [];

    /**
     * Says on each stock movement what the person asked for, so a put away that books several jobs of one row
     * can be told apart from one that booked more than was typed (HELP-5245).
     *
     * @param  array<int, float>  $quantities
     */
    private function putAwayNote(array $quantities): string
    {
        if (!$quantities) {
            return __('Production output: put away all');
        }

        $typed = array_sum($quantities);

        return trans_choice(
            'Production output: :quantity SKO typed, shared by the jobs of the row, oldest first|Production output: :quantity SKOs typed, shared by the jobs of the row, oldest first',
            $typed,
            ['quantity' => trimDecimalZeros($typed)]
        );
    }

    /**
     * A quantity typed on a row covers every line of that row (the parts of a carried job, HELP-5123):
     * lines sent to the same location share it, so no line of the row is put away in full on the side.
     *
     * @param  array<string, array<int, int>|null>  $itemIdsByCode
     * @param  array<int, float>  $quantities
     */
    private function poolRequestedQuantities(array $itemIdsByCode, array $quantities): void
    {
        foreach ($itemIdsByCode as $code => $itemIds) {
            $requested = array_intersect_key($quantities, array_flip($itemIds ?? []));
            if (!$requested) {
                continue;
            }

            $this->skosLeft['code:'.$code] = (float) array_sum($requested);
            foreach ($itemIds as $itemId) {
                $this->poolOfItem[$itemId] = 'code:'.$code;
            }
        }

        foreach ($quantities as $itemId => $skos) {
            if (!isset($this->poolOfItem[$itemId])) {
                $this->skosLeft['item:'.$itemId] = (float) $skos;
                $this->poolOfItem[$itemId]       = 'item:'.$itemId;
            }
        }
    }

    /**
     * What this job order owes this location, minus whatever earlier walks already put away.
     *
     * @param  array<int, int>|null  $itemIds
     * @return array<int, float>
     */
    private function allocationsFor(JobOrder $jobOrder, Location $location, ?array $itemIds, bool $allowNewLocations): array
    {
        $this->partnerLocationIds ??= $jobOrder->organisation->orgPartners()->whereNotNull('goods_out_location_id')->get()->flatMap(fn ($orgPartner) => $orgPartner->bayIds());
        $isPartnerBay               = $this->partnerLocationIds->contains($location->id);

        $allocations = [];

        $this->allocator ??= GetJobOrderDestinationAllocation::make();
        foreach ($this->allocator->outstanding($jobOrder) as $allocation) {
            $item     = $allocation['item'];
            $quantity = $allocation['quantity'];

            $goesHere = ($allocation['location_id'] === ($isPartnerBay ? $location->id : null))
                && ($itemIds === null || in_array($item->id, $itemIds, true));

            $pool = $this->poolOfItem[$item->id] ?? null;
            if ($goesHere && $pool !== null) {
                $packedIn                = max(1, (int) $item->artefact->orgStock?->packed_in);
                $quantity                = min($quantity, round($this->skosLeft[$pool] * $packedIn, 3));
                $this->skosLeft[$pool]  -= $quantity / $packedIn;
            }

            if ($quantity <= 0 || !$goesHere) {
                continue;
            }

            $orgStockId = $item->artefact->org_stock_id;
            if (!$isPartnerBay && !$allowNewLocations && $orgStockId
                && !LocationOrgStock::where('location_id', $location->id)->where('org_stock_id', $orgStockId)->exists()) {
                throw ValidationException::withMessages(['new_location' => __(':stock is not kept in :code yet', ['stock' => $item->artefact->code, 'code' => $location->code])]);
            }

            $allocations[$item->id] = ($allocations[$item->id] ?? 0) + $quantity;

            if ($isPartnerBay && $allocation['line']) {
                $this->bayLineIds[$jobOrder->id][] = $allocation['line']->id;
            }
        }

        return $allocations;
    }

    public function rules(): array
    {
        return [
            'location_code'       => ['required_without:item_locations', 'nullable', 'string'],
            'item_locations'      => ['required_without:location_code', 'nullable', 'array', 'min:1'],
            'item_locations.*'    => ['required', 'string'],
            'item_quantities'     => ['sometimes', 'array'],
            'item_quantities.*'   => ['numeric', 'gt:0'],
            'allow_new_locations' => ['sometimes', 'boolean'],
            'job_order_ids'       => ['required', 'array', 'min:1'],
            'job_order_ids.*'     => ['integer', Rule::exists('job_orders', 'id')->where('organisation_id', $this->organisation->id)],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo(["incoming.{$this->warehouse->id}.edit", "dispatching.{$this->warehouse->id}.edit"]);
    }

    /**
     * @param  array<int, int>  $jobOrderIds
     * @param  string|array<int, string>  $locations
     * @param  array<int, float>  $quantities
     * @return array<int, JobOrder>
     */
    public function action(Warehouse $warehouse, array $jobOrderIds, string|array $locations, bool $allowNewLocations = false, array $quantities = []): array
    {
        $this->asAction = true;
        $this->initialisationFromWarehouse($warehouse, [
            'job_order_ids'  => $jobOrderIds,
            ...(is_string($locations) ? ['location_code' => $locations] : ['item_locations' => $locations]),
        ]);

        return $this->handle($warehouse, $jobOrderIds, $locations, $allowNewLocations, $quantities);
    }

    /**
     * @return array<int, JobOrder>
     */
    public function asController(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): array
    {
        $this->userId = $request->user()->id;
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle(
            $warehouse,
            $this->validatedData['job_order_ids'],
            $this->validatedData['item_locations'] ?? $this->validatedData['location_code'],
            (bool) ($this->validatedData['allow_new_locations'] ?? false),
            $this->validatedData['item_quantities'] ?? [],
        );
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back()->with('notification', [
            'status' => 'success',
            'title'  => __('Production received into stock'),
        ]);
    }
}
