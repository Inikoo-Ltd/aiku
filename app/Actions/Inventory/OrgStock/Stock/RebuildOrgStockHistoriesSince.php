<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 01 Oct 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock\Stock;

use App\Actions\Inventory\OrganisationStockHistory\Hydrators\OrganisationStockHistoryHydrateFromOrgStockHistories;
use App\Models\Inventory\OrgStock;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Follows a change of cost: every caller reprices purchases and moves no stock, so a past day that was recorded keeps its
 * quantity and only takes the new prices. Working the quantity out again from the movements made April to 9 July 2026
 * thousands of units too low, as Aurora's location rows of those months do not add up (INI-751). Only a day that was
 * never recorded is worked out from the movements, at end of day; today comes from the live levels.
 */
class RebuildOrgStockHistoriesSince
{
    use AsAction;

    public string $jobQueue = 'stock-history';

    public function handle(int $orgStockId, string $fromDate): void
    {
        $orgStock = OrgStock::find($orgStockId);
        if (!$orgStock) {
            return;
        }

        $from      = Carbon::parse($fromDate)->startOfDay();
        $yesterday = Carbon::yesterday();
        $recorded  = $from->lte($yesterday) ? BackfillStockValuations::make()->repriceRecordedDays($orgStock, $from, $yesterday) : collect();

        $recordedDates = $recorded->pluck('date')->map(fn (string $date) => Carbon::parse($date)->toDateString())->flip();
        for ($date = $from->copy(); $date->lte($yesterday); $date->addDay()) {
            if (!$recordedDates->has($date->toDateString())) {
                CalculateOrgStockHistoricStockHistories::run($orgStock, $date->copy()->endOfDay());
            }
        }

        $recorded->pluck('organisation_stock_history_id')->filter()->unique()
            ->each(fn (int $organisationStockHistoryId) => OrganisationStockHistoryHydrateFromOrgStockHistories::dispatch($organisationStockHistoryId)->delay(30));

        CalculateOrgStockCurrentStockHistories::run($orgStockId);
    }
}
