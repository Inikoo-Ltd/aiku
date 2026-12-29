<?php

/*
 * Author: Steven Wicca <stewicalf@gmail.com>
 * Created: Thu, 13 Feb 2026 16:24:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Accounting\Reports\IntrastatImportTimeSeries;

use App\Actions\Accounting\Reports\Intrastat\GetIntrastatArrivals;
use App\Actions\Accounting\Reports\IntrastatImportTimeSeries\Hydrators\IntrastatImportTimeSeriesHydrateNumberRecords;
use App\Enums\Accounting\Intrastat\IntrastatDeliveryTermsEnum;
use App\Enums\Accounting\Intrastat\IntrastatNatureOfTransactionEnum;
use App\Enums\Accounting\Intrastat\IntrastatTransportModeEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Helpers\TimeSeriesPeriodCalculator;
use App\Models\Accounting\IntrastatImportTimeSeries;
use App\Models\Accounting\IntrastatImportTimeSeriesRecord;
use App\Models\GoodsIn\StockDelivery;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use App\Actions\Traits\AsUniqueUntilProcessingAction;

class ProcessIntrastatImportTimeSeriesRecords implements ShouldBeUniqueUntilProcessing
{
    use AsUniqueUntilProcessingAction;

    /**
     * Changes to the deliveries of a period collapse into one run while it waits, so two runs of the same
     * window rarely overlap now that a change during a run queues the next one.
     */
    public const int DEBOUNCE_SECONDS = 300;

    public string $jobQueue = 'sales_slave';

    public function getJobUniqueId(int $organisationId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): string
    {
        [$from, $to] = TimeSeriesPeriodCalculator::expandWindowToFullPeriods($frequency, $from, $to);

        return "$organisationId:$frequency->value:$from:$to";
    }

    public function handle(int $organisationId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): void
    {
        [$from, $to] = TimeSeriesPeriodCalculator::expandWindowToFullPeriods($frequency, $from, $to);

        $organisation = Organisation::find($organisationId);

        if (!$organisation) {
            return;
        }

        $lines      = GetIntrastatArrivals::run($organisation, $from, $to)->whereNotNull('tariff_code');
        $aggregated = [];

        foreach ($lines as $line) {
            ['period' => $period, 'periodFrom' => $periodFrom, 'periodTo' => $periodTo] = TimeSeriesPeriodCalculator::resolvePeriodFromDate(Carbon::parse($line->arrived_at), $frequency);

            $key = $period.'|'.$line->tariff_code.'|'.$line->country_id;

            $aggregated[$key] ??= [
                'period'           => $period,
                'period_from'      => $periodFrom,
                'period_to'        => $periodTo,
                'tariff_code'      => $line->tariff_code,
                'country_id'       => $line->country_id,
                'quantity'         => 0,
                'value'            => 0,
                'weight'           => 0,
                'stock_deliveries' => [],
                'parts'            => [],
                'invoices'         => [],
            ];

            $aggregated[$key]['quantity']                                  += $line->quantity;
            $aggregated[$key]['value']                                     += $line->value;
            $aggregated[$key]['weight']                                    += $line->quantity * (float) $line->gross_weight;
            $aggregated[$key]['stock_deliveries'][$line->stock_delivery_id] = true;
            $aggregated[$key]['parts'][$line->org_stock_id]                 = true;
            if ($line->invoice_reference) {
                $aggregated[$key]['invoices'][$line->invoice_reference] = true;
            }
        }

        $writtenIds = [];

        foreach ($aggregated as $data) {
            $timeSeries = IntrastatImportTimeSeries::firstOrCreate(
                [
                    'organisation_id' => $organisation->id,
                    'tariff_code'     => $data['tariff_code'],
                    'country_id'      => $data['country_id'],
                    'tax_category_id' => null,
                    'frequency'       => $frequency,
                ],
                [
                    'from' => null,
                    'to'   => null,
                ]
            );

            $writtenIds[] = $timeSeries->records()->updateOrCreate(
                [
                    'intrastat_import_time_series_id' => $timeSeries->id,
                    'period'                          => $data['period'],
                    'frequency'                       => $frequency->singleLetter(),
                ],
                [
                    'organisation_id'           => $organisation->id,
                    'from'                      => $data['period_from'],
                    'to'                        => $data['period_to'],
                    'quantity'                  => $data['quantity'],
                    'value_org_currency'        => $data['value'],
                    'weight'                    => (int) round($data['weight']),
                    'supplier_deliveries_count' => count($data['stock_deliveries']),
                    'parts_count'               => count($data['parts']),
                    'invoices_count'            => count($data['invoices']),
                    'supplier_tax_numbers'      => null,
                    'valid_tax_numbers_count'   => 0,
                    'invalid_tax_numbers_count' => 0,
                    'mode_of_transport'         => IntrastatTransportModeEnum::ROAD,
                    'delivery_terms'            => IntrastatDeliveryTermsEnum::DAP,
                    'nature_of_transaction'     => IntrastatNatureOfTransactionEnum::OUTRIGHT_PURCHASE,
                ]
            )->id;

            IntrastatImportTimeSeriesHydrateNumberRecords::run($timeSeries->id);
        }

        $this->deleteStaleRecords($organisation, $frequency, $from, $to, $writtenIds);
    }

    /**
     * @param  list<int>  $writtenIds
     */
    private function deleteStaleRecords(Organisation $organisation, TimeSeriesFrequencyEnum $frequency, string $from, string $to, array $writtenIds): void
    {
        $staleRecords = IntrastatImportTimeSeriesRecord::where('organisation_id', $organisation->id)
            ->where('frequency', $frequency->singleLetter())
            ->whereBetween('from', [$from, $to])
            ->whereNotIn('id', $writtenIds)
            ->get(['id', 'intrastat_import_time_series_id']);

        IntrastatImportTimeSeriesRecord::where('frequency', $frequency->singleLetter())->whereIn('id', $staleRecords->pluck('id'))->delete();

        $staleRecords->pluck('intrastat_import_time_series_id')->unique()
            ->each(fn (int $timeSeriesId) => IntrastatImportTimeSeriesHydrateNumberRecords::run($timeSeriesId));
    }

    /**
     * Called after the lines or costs of a delivery change, so its arrivals are worked out again.
     */
    public static function dispatchForStockDelivery(StockDelivery $stockDelivery): void
    {
        $arrivedAt = $stockDelivery->received_at ?? $stockDelivery->checked_at;

        if (!$arrivedAt || !in_array($stockDelivery->parent_type, ['OrgSupplier', 'OrgPartner'], true)) {
            return;
        }

        foreach (TimeSeriesFrequencyEnum::cases() as $frequency) {
            self::dispatch($stockDelivery->organisation_id, $frequency, $arrivedAt->toDateString(), $arrivedAt->toDateString())->delay(self::DEBOUNCE_SECONDS);
        }
    }
}
