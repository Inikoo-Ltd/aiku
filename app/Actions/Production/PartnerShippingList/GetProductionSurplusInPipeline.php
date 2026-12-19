<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 28 Sep 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\PartnerShippingList;

use App\Actions\Production\JobOrder\GetJobOrderDestinationAllocation;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\JobOrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

class GetProductionSurplusInPipeline
{
    use AsAction;

    /**
     * What open job orders make beyond the lines they were made for, in SKOs, so a new order for the
     * same stock is not made twice while that surplus waits to be booked in.
     * Pending booking is made and not yet in stock; in production is still being made.
     *
     * @param  array<int, int>  $orgStockIds
     * @return array<int, array{pending_booking: float, in_production: float, job_orders: array<int, string>}>
     */
    public function handle(array $orgStockIds): array
    {
        if (!$orgStockIds) {
            return [];
        }

        $items = JobOrderItem::query()
            ->join('artefacts', 'artefacts.id', 'job_order_items.artefact_id')
            ->join('job_orders', 'job_orders.id', 'job_order_items.job_order_id')
            ->whereIn('artefacts.org_stock_id', $orgStockIds)
            ->whereIn('job_orders.state', JobOrderStateEnum::open())
            ->whereRaw("coalesce((job_orders.data->>'trial_run')::boolean, false) = false")
            ->select('job_order_items.*', 'artefacts.org_stock_id', 'job_orders.reference as job_order_reference')
            ->with(['artefact.orgStock', 'artefact.manufactureTasks', 'tasks.recipeStep', 'tasks.manufactureTask'])
            ->get();

        if ($items->isEmpty()) {
            return [];
        }

        $claimLines = $this->claimLines($items->pluck('job_order_id')->unique()->values()->all());
        $surplus    = [];

        foreach ($items->groupBy(fn (JobOrderItem $item) => $item->job_order_id.'-'.$item->artefact_id) as $jobItems) {
            /** @var JobOrderItem $item */
            $item     = $jobItems->first();
            $packedIn = $item->artefact->packedIn();
            $claimed  = $this->claimedSkos($item, $claimLines->get($item->job_order_id.'-'.$item->artefact->orgStock?->stock_id, collect()));
            $quantity = (float) $jobItems->sum('quantity');
            $made     = max(0, $jobItems->sum(fn (JobOrderItem $jobItem) => min((float) $jobItem->quantity, GetJobOrderDestinationAllocation::make()->producedArtefacts($jobItem))) / $packedIn - $claimed);
            $planned  = max(0, $quantity / $packedIn - $claimed);
            $received = max(0, (float) $jobItems->sum('quantity_received') / $packedIn - $claimed);

            $pendingBooking = max(0, $made - $received);
            $inProduction   = max(0, $planned - max($made, $received));

            if ($pendingBooking + $inProduction <= 0) {
                continue;
            }

            $row                    = $surplus[$item->org_stock_id] ?? ['pending_booking' => 0.0, 'in_production' => 0.0, 'job_orders' => []];
            $row['pending_booking'] = round($row['pending_booking'] + $pendingBooking, 3);
            $row['in_production']   = round($row['in_production'] + $inProduction, 3);
            $row['job_orders'][]    = $item->job_order_reference;

            $surplus[$item->org_stock_id] = $row;
        }

        return $surplus;
    }

    /**
     * SKOs of this artefact already received into stock from the job order beyond what its lines
     * claimed. Claims are filled first, so surplus only starts once they are covered; a line split
     * between artisans shares one set of claims, so the other parts' receipts count too.
     */
    public function surplusReceived(JobOrderItem $item, float $receivedUnits): float
    {
        $packedIn       = $item->artefact->packedIn();
        $othersReceived = (float) JobOrderItem::where('job_order_id', $item->job_order_id)
            ->where('artefact_id', $item->artefact_id)
            ->where('id', '!=', $item->id)
            ->sum('quantity_received');

        return max(0, ($receivedUnits + $othersReceived) / $packedIn - $this->claimedSkos($item));
    }

    /**
     * A partner line takes what the partner asked for to its bay and an own customer line what
     * its order asked for; anything made on top, a batch rounded up, is stock. A restock line has no order:
     * everything it makes is stock, free for the backlog.
     */
    private function claimedSkos(JobOrderItem $item, ?Collection $lines = null): float
    {
        $lines ??= $this->claimingLines()
            ->where('job_order_id', $item->job_order_id)
            ->where('stock_id', $item->artefact->orgStock?->stock_id)
            ->get();

        return (float) $lines->sum(fn (PartnerShoppingListItem $line) => $line->partner_organisation_id
                ? $line->claimedSkos()
                : (float) $line->quantity);
    }

    /**
     * The claiming lines of these job orders, keyed "job order id-stock id" like claimedSkos reads them.
     *
     * @param  array<int, int>  $jobOrderIds
     * @return Collection<string, Collection<int, PartnerShoppingListItem>>
     */
    private function claimLines(array $jobOrderIds): Collection
    {
        return $this->claimingLines()
            ->whereIn('job_order_id', $jobOrderIds)
            ->get()
            ->groupBy(fn (PartnerShoppingListItem $line) => $line->job_order_id.'-'.$line->stock_id);
    }

    private function claimingLines(): Builder
    {
        return PartnerShoppingListItem::query()
            ->where(fn ($query) => $query->whereNotNull('partner_organisation_id')->orWhereNotNull('transaction_id'));
    }
}
