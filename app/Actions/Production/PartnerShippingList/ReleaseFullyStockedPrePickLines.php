<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 06 Oct 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\PartnerShippingList;

use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Inventory\OrgStock;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\Artefact;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

class ReleaseFullyStockedPrePickLines
{
    use AsAction;

    public string $commandSignature = 'production:release_pre_pick {--dry-run : List what would be released and queued, then roll everything back}';
    public string $commandDescription = 'Send whole partner lines to the warehouse when the shelf holds more than they ask, and send the shortfall of partly covered lines to To produce';

    /** One more than the line asks must be free, so the line can be released once it is made. */
    public const SHELF_BUFFER = 1;

    /**
     * A line is released whole only when the free stock exceeds it plus every line queued ahead of it,
     * so the warehouse never walks a partial. A line it only partly covers keeps waiting in pre-pick
     * and, when the SKO is made in house by a production with the switch on, what it misses goes to
     * To produce as our own restock line (HELP-5102), so it is made onto the shelf and the line is then
     * released whole. $everyProduction previews it for productions still switched off.
     *
     * @return array{released: int, queued: int}
     */
    public function handle(Organisation $seller, bool $everyProduction = false): array
    {
        $releasable = $this->waitingLines($seller)
            ->filter(fn (PartnerShoppingListItem $line) => (float) $line->queued_through < (float) $line->free_stock)
            ->sortBy(fn (PartnerShoppingListItem $line) => (float) $line->queued_through)
            ->map(fn (PartnerShoppingListItem $line) => ['id' => $line->id, 'quantity' => (float) $line->quantity])
            ->values()
            ->all();

        $released = $releasable
            ? PrePickPartnerShoppingListItems::make()->action($seller, $releasable, wholeLinesOnly: true)['pre_picked']
            : 0;

        $waiting = $this->waitingLines($seller);
        $this->withdrawStaleShortfalls($seller, $waiting);

        $queued = $waiting
            ->filter(fn (PartnerShoppingListItem $line) => (float) $line->shortfall > 0 && (float) $line->shortfall < (float) $line->quantity)
            ->sortBy(fn (PartnerShoppingListItem $line) => (float) $line->queued_through)
            ->filter(fn (PartnerShoppingListItem $line) => $this->queueShortfall($seller, $line, $everyProduction))
            ->count();

        return ['released' => $released, 'queued' => $queued];
    }

    /**
     * A line has one restock line at a time: while it is on To produce or on the floor it is the
     * production manager's to change, and one a person dismissed is never put back. Once it is made,
     * or filled from surplus, a line still short gets a new one for what is still missing.
     * Restock not started yet and what open jobs make beyond their lines (a restock job's whole
     * run included) count, so a run never asks twice.
     */
    private function queueShortfall(Organisation $seller, PartnerShoppingListItem $line, bool $everyProduction): bool
    {
        $ownRestock = PartnerShoppingListItem::where('shortfall_of_id', $line->id);
        if (PartnerShoppingListItem::whereOnToProduceBoard(clone $ownRestock)->exists()
            || (clone $ownRestock)->where('state', ShoppingListItemStateEnum::DISMISSED)->whereNotNull('dismissed_by_user_id')->exists()) {
            return false;
        }

        $orgStock = OrgStock::where('organisation_id', $seller->id)->where('stock_id', $line->stock_id)->first();
        $madeBySwitchedOnProduction = Artefact::where('organisation_id', $seller->id)
            ->where('org_stock_id', $orgStock?->id)
            ->when(!$everyProduction, fn ($query) => $query->whereHas('production', fn ($query) => $query->where('settings->pre_pick_shortfalls_to_produce', true)))
            ->exists();
        if (!$orgStock || !$madeBySwitchedOnProduction) {
            return false;
        }

        $inPipeline = (float) PartnerShoppingListItem::openRestockRequestsFor($orgStock)
            ->sum(DB::raw('coalesce(quantity_to_produce, quantity)'));

        $surplus = GetProductionSurplusInPipeline::run([$orgStock->id])[$orgStock->id] ?? [];
        $inPipeline += (float) ($surplus['pending_booking'] ?? 0) + (float) ($surplus['in_production'] ?? 0);

        $missing = ceil((float) $line->shortfall) + self::SHELF_BUFFER - $inPipeline;
        if ($missing <= 0) {
            return false;
        }

        PartnerShoppingListItem::create([
            'group_id'        => $seller->group_id,
            'organisation_id' => $seller->id,
            'stock_id'        => $line->stock_id,
            'org_stock_id'    => $orgStock->id,
            'quantity'        => $missing,
            'priority'        => $line->priority,
            'needed_by'       => $line->needed_by,
            'state'           => ShoppingListItemStateEnum::OPEN,
            'shortfall_of_id' => $line->id,
            'created_at'      => $line->created_at,
        ]);

        return true;
    }

    /**
     * A restock line nobody has started is taken back once the line it was raised for no longer
     * waits on it: pre-picked, closed, or fully short and on To produce itself, where it would be
     * made twice. A line covered exactly still waits for the one extra on the shelf, so it keeps it.
     *
     * @param  Collection<int, PartnerShoppingListItem>  $waiting
     */
    private function withdrawStaleShortfalls(Organisation $seller, Collection $waiting): void
    {
        $stillWaiting = $waiting
            ->filter(fn (PartnerShoppingListItem $line) => (float) $line->shortfall < (float) $line->quantity)
            ->pluck('id')
            ->all();

        PartnerShoppingListItem::query()
            ->where('organisation_id', $seller->id)
            ->whereNull('partner_organisation_id')
            ->whereNotNull('shortfall_of_id')
            ->whereNotIn('shortfall_of_id', $stillWaiting)
            ->where('state', ShoppingListItemStateEnum::OPEN)
            ->whereNull('job_order_id')
            ->whereNull('preparing_at')
            ->whereNull('pre_picked_at')
            ->get()
            ->each(fn (PartnerShoppingListItem $restock) => $restock->delete());
    }

    /** @return Collection<int, PartnerShoppingListItem> */
    private function waitingLines(Organisation $seller): Collection
    {
        return PartnerShoppingListItem::query()
            ->where('partner_organisation_id', $seller->id)
            ->where('state', ShoppingListItemStateEnum::OPEN)
            ->whereNull('pre_picked_at')
            ->whereNull('job_order_id')
            ->whereNull('preparing_at')
            ->select(['id', 'partner_organisation_id', 'stock_id', 'quantity', 'priority', 'needed_by', 'created_at'])
            ->selectRaw(PartnerShoppingListItem::queuedThroughSql().' as queued_through')
            ->selectRaw(PartnerShoppingListItem::freeStockSql().' as free_stock')
            ->selectRaw(PartnerShoppingListItem::shortfallSql().' as shortfall')
            ->get();
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        Organisation::where('is_manufacturing_hub', true)->get()->each(function (Organisation $seller) use ($command) {
            if ($command->option('dry-run')) {
                $this->dryRun($seller, $command);

                return;
            }

            $result = $this->handle($seller);
            if ($result['released'] || $result['queued']) {
                $command->info("$seller->code: {$result['released']} released, {$result['queued']} shortfalls sent to To produce");
            }
        });

        return 0;
    }

    /** A real run inside a transaction that is rolled back, so the preview is exactly what a live run would do. */
    private function dryRun(Organisation $seller, Command $command): void
    {
        $lastId     = (int) PartnerShoppingListItem::withTrashed()->max('id');
        $waitingIds = $this->waitingLines($seller)->pluck('id')->all();

        DB::beginTransaction();
        try {
            $this->handle($seller, everyProduction: true);

            $released = PartnerShoppingListItem::query()
                ->join('stocks', 'stocks.id', 'partner_shopping_list_items.stock_id')
                ->join('organisations', 'organisations.id', 'partner_shopping_list_items.organisation_id')
                ->where('partner_shopping_list_items.partner_organisation_id', $seller->id)
                ->whereIn('partner_shopping_list_items.id', $waitingIds)
                ->whereNotNull('partner_shopping_list_items.pre_picked_at')
                ->orderBy('stocks.code')
                ->get(['stocks.code as stock', 'organisations.code as for', 'partner_shopping_list_items.quantity'])
                ->map(fn ($row) => [$row->stock, $row->for, (float) $row->quantity])
                ->all();

            $queued = PartnerShoppingListItem::query()
                ->join('stocks', 'stocks.id', 'partner_shopping_list_items.stock_id')
                ->where('partner_shopping_list_items.organisation_id', $seller->id)
                ->whereNull('partner_shopping_list_items.partner_organisation_id')
                ->where('partner_shopping_list_items.id', '>', $lastId)
                ->orderBy('stocks.code')
                ->get(['stocks.code as stock', 'partner_shopping_list_items.quantity'])
                ->map(fn ($row) => [$row->stock, (float) $row->quantity])
                ->all();
        } finally {
            DB::rollBack();
        }

        $command->info("$seller->code (dry run, nothing saved): ".count($released).' lines would be released ('.array_sum(array_column($released, 2)).' SKOs), '.count($queued).' shortfalls would go to To produce, switched on or not ('.array_sum(array_column($queued, 1)).' SKOs)');
        if ($released) {
            $command->table(['Released', 'For', 'SKOs'], $released);
        }
        if ($queued) {
            $command->table(['To produce', 'SKOs'], $queued);
        }
    }
}
