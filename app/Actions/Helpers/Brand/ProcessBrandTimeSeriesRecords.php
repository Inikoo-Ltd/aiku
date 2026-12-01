<?php

namespace App\Actions\Helpers\Brand;

use App\Actions\Helpers\Brand\Hydrators\BrandTimeSeriesHydrateNumberRecords;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Helpers\TimeSeriesPeriodCalculator;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Brand;
use App\Models\Helpers\BrandTimeSeries;
use App\Traits\BuildsInvoiceTransactionTimeSeriesQuery;
use App\Traits\UpsertsTimeSeriesRecords;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class ProcessBrandTimeSeriesRecords implements ShouldBeUnique
{
    use AsAction;
    use BuildsInvoiceTransactionTimeSeriesQuery;
    use UpsertsTimeSeriesRecords;

    public string $jobQueue = 'sales_slave';

    public function getJobUniqueId(int $brandId, int $shopId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): string
    {
        return "$brandId:$shopId:$frequency->value:$from:$to";
    }

    public function handle(int $brandId, int $shopId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): void
    {
        [$from, $to] = TimeSeriesPeriodCalculator::expandWindowToFullPeriods($frequency, $from, $to);

        $brand = Brand::find($brandId);
        $shop  = Shop::find($shopId);

        if (!$brand || !$shop) {
            return;
        }

        $timeSeries = BrandTimeSeries::where('brand_id', $brand->id)->where('frequency', $frequency->value)->first();

        if (!$timeSeries) {
            $timeSeries = $brand->timeSeries()->create(['frequency' => $frequency]);
        }

        $this->processTimeSeries($timeSeries, $shop, $from, $to);

        BrandTimeSeriesHydrateNumberRecords::run($timeSeries->id);
    }

    protected function processTimeSeries(BrandTimeSeries $timeSeries, Shop $shop, string $from, string $to): void
    {
        $processedPeriods = [];
        $rows             = [];

        $query = DB::connection('aiku_no_sticky')->table('invoice_transactions')
            ->where('invoice_transactions.brand_id', '=', $timeSeries->brand_id)
            ->where('invoice_transactions.shop_id', '=', $shop->id)
            ->where('invoice_transactions.date', '>=', $from)
            ->where('invoice_transactions.date', '<=', $to)
            ->whereNull('invoice_transactions.deleted_at');

        $results = $this->applyFrequencyGrouping($query, $timeSeries->frequency, [...$this->fullInvoiceTransactionSelects(), ...$this->partnerInvoiceTransactionSelects(), ...$this->partnerInvoiceTransactionCountSelects(), ...$this->productionInvoiceTransactionSelects()])->get();

        foreach ($results as $result) {
            ['period' => $period, 'periodFrom' => $periodFrom, 'periodTo' => $periodTo] = TimeSeriesPeriodCalculator::resolvePeriod($result, $timeSeries->frequency);

            $rows[] = [
                'brand_time_series_id' => $timeSeries->id,
                'shop_id'              => $shop->id,
                'period'               => $period,
                'frequency'            => $timeSeries->frequency->singleLetter(),
                ...[
                    'organisation_id'             => $shop->organisation_id,
                    'from'                        => $periodFrom,
                    'to'                          => $periodTo,
                    'sales_external'              => $result->sales_external,
                    'sales_org_currency_external' => $result->sales_org_currency_external,
                    'sales_grp_currency_external' => $result->sales_grp_currency_external,
                    'sales_internal'              => $result->sales_internal,
                    'sales_org_currency_internal' => $result->sales_org_currency_internal,
                    'sales_grp_currency_internal' => $result->sales_grp_currency_internal,
                    'invoices_internal' => $result->invoices_internal,
                    'refunds_internal' => $result->refunds_internal,
                    'sales_production' => $result->sales_production,
                    'sales_org_currency_production' => $result->sales_org_currency_production,
                    'sales_grp_currency_production' => $result->sales_grp_currency_production,
                    'invoices_production' => $result->invoices_production,
                    'refunds_production' => $result->refunds_production,
                    'lost_revenue'                => $result->lost_revenue,
                    'lost_revenue_org_currency'   => $result->lost_revenue_org_currency,
                    'lost_revenue_grp_currency'   => $result->lost_revenue_grp_currency,
                    'customers_invoiced'          => $result->customers_invoiced,
                    'invoices'                    => $result->invoices,
                    'refunds'                     => $result->refunds,
                    'orders'                      => $result->orders,
                ]
            ];

            $processedPeriods[] = $period;
        }

        $this->syncTimeSeriesRecords($timeSeries, $rows, ['brand_time_series_id', 'shop_id', 'period', 'frequency'], $from, $to, ['shop_id' => $shop->id]);
    }
}
