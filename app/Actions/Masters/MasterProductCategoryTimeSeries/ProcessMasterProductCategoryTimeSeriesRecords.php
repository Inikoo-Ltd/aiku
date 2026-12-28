<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 05 Jan 2026 01:53:32 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterProductCategoryTimeSeries;

use App\Actions\Masters\MasterProductCategoryTimeSeries\Hydrators\MasterProductCategoryTimeSeriesHydrateNumberRecords;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Helpers\TimeSeriesPeriodCalculator;
use App\Models\Catalogue\Shop;
use App\Models\Masters\MasterProductCategory;
use App\Models\Masters\MasterProductCategoryTimeSeries;
use App\Traits\BuildsInvoiceTransactionTimeSeriesQuery;
use App\Traits\UpsertsTimeSeriesRecords;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class ProcessMasterProductCategoryTimeSeriesRecords implements ShouldBeUnique
{
    use AsAction;
    use BuildsInvoiceTransactionTimeSeriesQuery;
    use UpsertsTimeSeriesRecords;

    public string $jobQueue = 'sales_slave';

    public function getJobUniqueId(?int $masterProductCategoryId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): string
    {
        if ($masterProductCategoryId === null) {
            return 'empty'.'_'.$from.'_'.$to;
        }

        return "$masterProductCategoryId:$frequency->value:$from:$to";
    }

    public function handle(?int $masterProductCategoryId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): void
    {
        if (!$masterProductCategoryId) {
            return;
        }

        $masterProductCategory = MasterProductCategory::find($masterProductCategoryId);

        if (!$masterProductCategory) {
            return;
        }

        [$from, $to] = TimeSeriesPeriodCalculator::expandWindowToFullPeriods($frequency, $from, $to);

        $timeSeries = MasterProductCategoryTimeSeries::where('master_product_category_id', $masterProductCategoryId)->where('frequency', $frequency->value)->first();

        if (!$timeSeries) {
            $timeSeries = $masterProductCategory->timeSeries()->create([
                'frequency' => $frequency,
                'type'      => $masterProductCategory->type->value
            ]);
        }

        $hasDropshipping = Shop::on('aiku_no_sticky')->where('master_shop_id', $masterProductCategory->master_shop_id)->where('type', ShopTypeEnum::DROPSHIPPING)->exists();

        $this->processTimeSeries($timeSeries, $from, $to, $hasDropshipping);

        MasterProductCategoryTimeSeriesHydrateNumberRecords::run($timeSeries->id);
    }

    protected function processTimeSeries(MasterProductCategoryTimeSeries $timeSeries, string $from, string $to, bool $hasDropshipping): void
    {
        $processedPeriods = [];
        $rows             = [];

        $categoryColumn = match ($timeSeries->type) {
            'department' => 'master_department_id',
            'sub_department' => 'master_sub_department_id',
            'family' => 'master_family_id',
        };

        $query = DB::connection('aiku_no_sticky')->table('invoice_transactions')
            ->where($categoryColumn, $timeSeries->master_product_category_id)
            ->where('date', '>=', $from)
            ->where('date', '<=', $to)
            ->whereNull('deleted_at');

        $results = $this->applyFrequencyGrouping($query, $timeSeries->frequency, [...$this->fullInvoiceTransactionSelects(), ...$this->partnerInvoiceTransactionSelects()])->get();

        foreach ($results as $result) {
            ['period' => $period, 'periodFrom' => $periodFrom, 'periodTo' => $periodTo] = TimeSeriesPeriodCalculator::resolvePeriod($result, $timeSeries->frequency);

            if ($hasDropshipping) {
                $metrics = $this->getPortfolioStats($timeSeries->master_product_category_id, $timeSeries->type, $periodFrom, $periodTo);
            } else {
                $metrics = ['dropshippers' => 0, 'listings' => 0];
            }

            $rows[] = [
                    'master_product_category_time_series_id' => $timeSeries->id,
                    'period'                                 => $period,
                    'type'                                   => match ($timeSeries->type) {
                        'department' => 'D',
                        'sub_department' => 'S',
                        'family' => 'F',
                    },
                    'frequency'                              => $timeSeries->frequency->singleLetter(),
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

        $this->syncTimeSeriesRecords($timeSeries, $rows, ['master_product_category_time_series_id', 'period', 'frequency', 'type'], $from, $to);
    }

    protected function periodsWithoutInvoicesRows(MasterProductCategoryTimeSeries $timeSeries, string $from, string $to, array $processedPeriods): array
    {
        $rows = [];

        $nonInvoicePeriods = TimeSeriesPeriodCalculator::getNonInvoicePeriods($timeSeries->frequency, $from, $to, $processedPeriods);

        foreach ($nonInvoicePeriods as $periodData) {
            $metrics = $this->getPortfolioStats($timeSeries->master_product_category_id, $timeSeries->type, $periodData['from'], $periodData['to']);

            $hasActivity = collect($metrics)->some(fn ($value) => $value != 0 && $value !== null);

            if (!$hasActivity) {
                continue;
            }

            $rows[] = [
                    'master_product_category_time_series_id' => $timeSeries->id,
                    'period'                                 => $periodData['period'],
                    'type'                                   => match ($timeSeries->type) {
                        'department' => 'D',
                        'sub_department' => 'S',
                        'family' => 'F',
                    },
                    'frequency'                              => $timeSeries->frequency->singleLetter(),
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

    protected function getPortfolioStats(int $masterProductCategoryId, string $type, Carbon $periodFrom, Carbon $periodTo): array
    {
        $categoryColumn = match ($type) {
            'department' => 'master_department_id',
            'sub_department' => 'master_sub_department_id',
            'family' => 'master_family_id',
        };

        $masterAssetIds = DB::connection('aiku_no_sticky')->table('master_assets')
            ->where($categoryColumn, $masterProductCategoryId)
            ->where('is_main', true)
            ->pluck('id');

        if ($masterAssetIds->isEmpty()) {
            return ['dropshippers' => 0, 'listings' => 0];
        }

        $productIds = DB::connection('aiku_no_sticky')->table('products')
            ->join('assets', 'assets.id', '=', 'products.asset_id')
            ->whereIn('assets.master_asset_id', $masterAssetIds)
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
