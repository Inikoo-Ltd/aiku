<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2025, Steven Wicca Alfredo
 */

namespace App\Actions\Traits;

use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

trait WithTimeSeriesData
{
    /**
     * @var array<string, Collection>
     */
    private array $timeSeriesRecordsByFrequency = [];

    protected function timeSeriesSalesColumn(): string
    {
        return 'sales_grp_currency_external';
    }

    /**
     * Every record of the model's series of one frequency, newest first, read once however many of the
     * figures below ask for it. A yearly series holds one row per year, a quarterly one four.
     */
    private function getTimeSeriesRecords(Model $model, TimeSeriesFrequencyEnum $frequency): ?Collection
    {
        $key = $model::class.':'.$model->getKey().':'.$frequency->value;

        if (!array_key_exists($key, $this->timeSeriesRecordsByFrequency)) {
            $timeSeries = $model->timeSeries()->where('frequency', $frequency)->first();

            $this->timeSeriesRecordsByFrequency[$key] = $timeSeries?->records()->orderBy('from', 'desc')->get();
        }

        return $this->timeSeriesRecordsByFrequency[$key];
    }

    protected function getYearlySalesData(Model $model, string $timeSeriesRecordsTable): array
    {
        $records = $this->getTimeSeriesRecords($model, TimeSeriesFrequencyEnum::YEARLY);

        if ($records === null) {
            return [];
        }

        $salesColumn = $this->timeSeriesSalesColumn();
        $byYear      = $records->reverse()->keyBy(fn ($record) => Carbon::parse($record->from)->year);

        return $records->take(5)
            ->map(function ($record) use ($byYear, $salesColumn) {
                $year = Carbon::parse($record->from)->year;

                return [
                    'year' => $year,
                    ...$this->salesComparedWithPreviousYear($record, $byYear->get($year - 1), $salesColumn),
                ];
            })
            ->reverse()
            ->values()
            ->toArray();
    }

    protected function getQuarterlySalesData(Model $model, string $timeSeriesRecordsTable): array
    {
        $records = $this->getTimeSeriesRecords($model, TimeSeriesFrequencyEnum::QUARTERLY);

        if ($records === null) {
            return [];
        }

        $salesColumn  = $this->timeSeriesSalesColumn();
        $byYearAndQuarter = $records->reverse()->keyBy(function ($record) {
            $from = Carbon::parse($record->from);

            return $from->year.'-'.$from->quarter;
        });

        return $records->take(5)
            ->map(function ($record) use ($byYearAndQuarter, $salesColumn) {
                $from    = Carbon::parse($record->from);
                $year    = $from->year;
                $quarter = $from->quarter;

                return [
                    'quarter'        => "Q{$quarter} ".substr((string) $year, -2),
                    'quarter_number' => $quarter,
                    'year'           => $year,
                    ...$this->salesComparedWithPreviousYear($record, $byYearAndQuarter->get(($year - 1).'-'.$quarter), $salesColumn),
                ];
            })
            ->reverse()
            ->values()
            ->toArray();
    }

    /**
     * @return array{total_sales: float, total_invoices: int, sales_delta: float, sales_delta_percentage: float, previous_year_sales: float, invoices_delta: int, invoices_delta_percentage: float, previous_year_invoices: int}
     */
    private function salesComparedWithPreviousYear(object $record, ?object $previousYearRecord, string $salesColumn): array
    {
        $previousYearSales    = $previousYearRecord->{$salesColumn} ?? 0;
        $previousYearInvoices = $previousYearRecord->invoices ?? 0;

        $salesDelta    = $record->{$salesColumn} - $previousYearSales;
        $invoicesDelta = $record->invoices - $previousYearInvoices;

        return [
            'total_sales'               => (float) $record->{$salesColumn},
            'total_invoices'            => (int) $record->invoices,
            'sales_delta'               => (float) $salesDelta,
            'sales_delta_percentage'    => (float) ($previousYearSales > 0 ? (($salesDelta / $previousYearSales) * 100) : 0),
            'previous_year_sales'       => (float) $previousYearSales,
            'invoices_delta'            => (int) $invoicesDelta,
            'invoices_delta_percentage' => (float) ($previousYearInvoices > 0 ? (($invoicesDelta / $previousYearInvoices) * 100) : 0),
            'previous_year_invoices'    => (int) $previousYearInvoices,
        ];
    }

    protected function getTotalSalesData(Model $model): array
    {
        $records = $this->getTimeSeriesRecords($model, TimeSeriesFrequencyEnum::YEARLY);

        if (!$records || $records->isEmpty()) {
            return [
                'all_sales_since' => null,
                'total_sales'     => 0,
                'total_invoices'  => 0,
            ];
        }

        $oldestFirst = $records->reverse();

        return [
            'all_sales_since' => Carbon::parse($oldestFirst->first()->from)->toDateString(),
            'total_sales'     => (float) $oldestFirst->sum($this->timeSeriesSalesColumn()),
            'total_invoices'  => (int) $oldestFirst->sum('invoices'),
        ];
    }

    protected function getTotalCustomersFromTimeSeries(Model $model, string $timeSeriesRecordsTable): int
    {
        return (int) ($this->getTimeSeriesRecords($model, TimeSeriesFrequencyEnum::YEARLY)?->max('customers_invoiced') ?? 0);
    }

    protected function emptyTimeSeriesResponse(string $currency): array
    {
        return [
            'all_sales_since' => null,
            'total_sales' => 0,
            'total_invoices' => 0,
            'customer_metrics' => [
                'total_customers' => 0,
            ],
            'yearly_sales' => [],
            'quarterly_sales' => [],
            'currency' => $currency,
        ];
    }
}
