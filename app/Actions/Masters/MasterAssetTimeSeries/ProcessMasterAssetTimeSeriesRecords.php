<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2025, Steven Wicca Alfredo
 */

namespace App\Actions\Masters\MasterAssetTimeSeries;

use App\Actions\Masters\MasterAssetTimeSeries\Hydrators\MasterAssetTimeSeriesHydrateNumberRecords;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Helpers\TimeSeriesPeriodCalculator;
use App\Models\Catalogue\Shop;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterAssetTimeSeries;
use App\Traits\BuildsInvoiceTransactionTimeSeriesQuery;
use App\Traits\UpsertsTimeSeriesRecords;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class ProcessMasterAssetTimeSeriesRecords implements ShouldBeUnique
{
    use AsAction;
    use BuildsInvoiceTransactionTimeSeriesQuery;
    use UpsertsTimeSeriesRecords;

    public string $jobQueue = 'sales_slave';

    public function getJobUniqueId(?int $masterAssetId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): string
    {
        if ($masterAssetId === null) {
            return 'empty'.'_'.$from.'_'.$to;
        }

        return "$masterAssetId:$frequency->value:$from:$to";
    }

    public function handle(?int $masterAssetId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): void
    {
        if (!$masterAssetId) {
            return;
        }

        $masterAsset = MasterAsset::find($masterAssetId);

        if (!$masterAsset) {
            return;
        }

        [$from, $to] = TimeSeriesPeriodCalculator::expandWindowToFullPeriods($frequency, $from, $to);

        $timeSeries = MasterAssetTimeSeries::where('master_asset_id', $masterAsset->id)->where('frequency', $frequency->value)->first();

        if (!$timeSeries) {
            $timeSeries = $masterAsset->timeSeries()->create(['frequency' => $frequency]);
        }

        $hasDropshipping = Shop::on('aiku_no_sticky')->where('master_shop_id', $masterAsset->master_shop_id)->where('type', ShopTypeEnum::DROPSHIPPING)->exists();

        $this->processTimeSeries($timeSeries, $from, $to, $hasDropshipping);

        MasterAssetTimeSeriesHydrateNumberRecords::run($timeSeries->id);
    }

    protected function processTimeSeries(MasterAssetTimeSeries $timeSeries, string $from, string $to, bool $hasDropshipping): void
    {
        $processedPeriods = [];
        $rows             = [];

        $query = DB::connection('aiku_no_sticky')->table('invoice_transactions')
            ->where('master_asset_id', $timeSeries->master_asset_id)
            ->where('date', '>=', $from)
            ->where('date', '<=', $to)
            ->whereNull('deleted_at');

        $results = $this->applyFrequencyGrouping($query, $timeSeries->frequency, [...$this->fullInvoiceTransactionSelects(), ...$this->partnerInvoiceTransactionSelects()])->get();

        foreach ($results as $result) {
            ['period' => $period, 'periodFrom' => $periodFrom, 'periodTo' => $periodTo] = TimeSeriesPeriodCalculator::resolvePeriod($result, $timeSeries->frequency);

            if ($hasDropshipping) {
                $metrics = $this->getPortfolioStats($timeSeries->master_asset_id, $periodFrom, $periodTo);
            } else {
                $metrics = ['dropshippers' => 0, 'listings' => 0];
            }

            $rows[] = [
                'master_asset_time_series_id' => $timeSeries->id,
                'period'                      => $period,
                'frequency'                   => $timeSeries->frequency->singleLetter(),
                ...[
                    'from'                        => $periodFrom,
                    'to'                          => $periodTo,
                    'sales_external'              => $result->sales_external,
                    'sales_org_currency_external' => $result->sales_org_currency_external,
                    'sales_grp_currency_external' => $result->sales_grp_currency_external,
                    'sales_internal'              => $result->sales_internal,
                    'sales_org_currency_internal' => $result->sales_org_currency_internal,
                    'sales_grp_currency_internal' => $result->sales_grp_currency_internal,
                    'customers_invoiced'          => $result->customers_invoiced,
                    'invoices'                    => $result->invoices,
                    'refunds'                     => $result->refunds,
                    'orders'                      => $result->orders,
                    'sold'                        => $result->sold,
                    ...$metrics,
                ]
            ];

            $processedPeriods[] = $period;
        }

        $rows = [...$rows, ...$this->periodsWithoutInvoicesRows($timeSeries, $from, $to, $processedPeriods)];

        $this->syncTimeSeriesRecords($timeSeries, $rows, ['master_asset_time_series_id', 'period', 'frequency'], $from, $to);
    }

    protected function periodsWithoutInvoicesRows(MasterAssetTimeSeries $timeSeries, string $from, string $to, array $processedPeriods): array
    {
        $rows = [];

        $nonInvoicePeriods = TimeSeriesPeriodCalculator::getNonInvoicePeriods($timeSeries->frequency, $from, $to, $processedPeriods);

        foreach ($nonInvoicePeriods as $periodData) {
            $metrics = $this->getPortfolioStats($timeSeries->master_asset_id, $periodData['from'], $periodData['to']);

            $hasActivity = collect($metrics)->some(fn ($value) => $value != 0 && $value !== null);

            if (!$hasActivity) {
                continue;
            }

            $rows[] = [
                'master_asset_time_series_id' => $timeSeries->id,
                'period'                      => $periodData['period'],
                'frequency'                   => $timeSeries->frequency->singleLetter(),
                ...[
                    'from'                        => $periodData['from'],
                    'to'                          => $periodData['to'],
                    'sales_external'              => 0,
                    'sales_org_currency_external' => 0,
                    'sales_grp_currency_external' => 0,
                    'sales_internal'              => 0,
                    'sales_org_currency_internal' => 0,
                    'sales_grp_currency_internal' => 0,
                    'customers_invoiced'          => 0,
                    'invoices'                    => 0,
                    'refunds'                     => 0,
                    'orders'                      => 0,
                    'sold'                        => 0,
                    ...$metrics,
                ]
            ];
        }

        return $rows;
    }

    protected function getPortfolioStats(int $masterAssetId, Carbon $periodFrom, Carbon $periodTo): array
    {
        $productIds = DB::connection('aiku_no_sticky')->table('products')
            ->join('assets', 'assets.id', '=', 'products.asset_id')
            ->where('assets.master_asset_id', $masterAssetId)
            ->pluck('products.id');

        if ($productIds->isEmpty()) {
            return ['dropshippers' => 0, 'listings' => 0];
        }

        $result = DB::connection('aiku_no_sticky')->table('portfolios')
            ->selectRaw('COUNT(id) as total_listed, COUNT(DISTINCT customer_id) as total_customers')
            ->where('item_type', 'Product')
            ->whereIn('item_id', $productIds)
            ->where('last_added_at', '>=', $periodFrom)
            ->where('last_added_at', '<=', $periodTo)
            ->whereNull('last_removed_at')
            ->first();

        return [
            'dropshippers' => $result->total_customers ?? 0,
            'listings'     => $result->total_listed ?? 0,
        ];
    }
}
