<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Ordering\SalesChannel;

use App\Actions\Ordering\SalesChannel\Hydrators\SalesChannelTimeSeriesHydrateNumberRecords;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Helpers\TimeSeriesPeriodCalculator;
use App\Models\Ordering\SalesChannel;
use App\Models\Ordering\SalesChannelTimeSeries;
use App\Traits\BuildsInvoiceTimeSeriesQuery;
use App\Traits\UpsertsTimeSeriesRecords;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class ProcessSalesChannelTimeSeriesRecords implements ShouldBeUnique
{
    use AsAction;
    use BuildsInvoiceTimeSeriesQuery;
    use UpsertsTimeSeriesRecords;

    public string $jobQueue = 'sales_slave';

    public function getJobUniqueId(int $salesChannelId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): string
    {
        return "$salesChannelId:$frequency->value:$from:$to";
    }

    public function handle(int $salesChannelId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): void
    {
        [$from, $to] = TimeSeriesPeriodCalculator::expandWindowToFullPeriods($frequency, $from, $to);

        $salesChannel = SalesChannel::find($salesChannelId);

        if (!$salesChannel) {
            return;
        }

        $timeSeries = SalesChannelTimeSeries::where('sales_channel_id', $salesChannel->id)->where('frequency', $frequency->value)->first();

        if (!$timeSeries) {
            $timeSeries = $salesChannel->timeSeries()->create(['frequency' => $frequency]);
        }

        $this->processTimeSeries($timeSeries, $from, $to);

        SalesChannelTimeSeriesHydrateNumberRecords::run($timeSeries->id);
    }

    protected function processTimeSeries(SalesChannelTimeSeries $timeSeries, string $from, string $to): void
    {
        $processedPeriods = [];
        $rows             = [];

        $query = DB::connection('aiku_no_sticky')->table('invoices')
            ->where('invoices.sales_channel_id', $timeSeries->sales_channel_id)
            ->where('invoices.in_process', false)
            ->where('invoices.date', '>=', $from)
            ->where('invoices.date', '<=', $to)
            ->whereNull('invoices.deleted_at');

        $results = $this->applyFrequencyGrouping($this->withoutServicesToPartnerInvoices($query), $timeSeries->frequency, customSelects: [...$this->fullInvoiceSelects(), ...$this->partnerInvoiceSelects(), ...$this->productionInvoiceSelects()])->get();

        foreach ($results as $result) {
            ['period' => $period, 'periodFrom' => $periodFrom, 'periodTo' => $periodTo] = TimeSeriesPeriodCalculator::resolvePeriod($result, $timeSeries->frequency);

            $rows[] = [
                'sales_channel_time_series_id' => $timeSeries->id,
                'period'                       => $period,
                'frequency'                    => $timeSeries->frequency->singleLetter(),
                ...[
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
                ]
            ];

            $processedPeriods[] = $period;
        }

        $rows = [...$rows, ...$this->periodsWithoutInvoicesRows($timeSeries, $from, $to, $processedPeriods)];

        $this->upsertTimeSeriesRecords($timeSeries, $rows, ['sales_channel_time_series_id', 'period', 'frequency']);
    }

    protected function periodsWithoutInvoicesRows(SalesChannelTimeSeries $timeSeries, string $from, string $to, array $processedPeriods): array
    {
        $rows = [];

        $nonInvoicePeriods = TimeSeriesPeriodCalculator::getNonInvoicePeriods($timeSeries->frequency, $from, $to, $processedPeriods);

        foreach ($nonInvoicePeriods as $periodData) {
            $rows[] = [
                'sales_channel_time_series_id' => $timeSeries->id,
                'period'                       => $periodData['period'],
                'frequency'                    => $timeSeries->frequency->singleLetter(),
                ...[
                    'from'                        => $periodData['from'],
                    'to'                          => $periodData['to'],
                    'sales_external'              => 0,
                    'sales_org_currency_external' => 0,
                    'sales_grp_currency_external' => 0,
                    'sales_internal'              => 0,
                    'sales_org_currency_internal' => 0,
                    'sales_grp_currency_internal' => 0,
                    'invoices_internal' => 0,
                    'refunds_internal' => 0,
                    'sales_production' => 0,
                    'sales_org_currency_production' => 0,
                    'sales_grp_currency_production' => 0,
                    'invoices_production' => 0,
                    'refunds_production' => 0,
                    'lost_revenue'                => 0,
                    'lost_revenue_org_currency'   => 0,
                    'lost_revenue_grp_currency'   => 0,
                    'customers_invoiced'          => 0,
                    'invoices'                    => 0,
                    'refunds'                     => 0,
                ]
            ];
        }

        return $rows;
    }
}
