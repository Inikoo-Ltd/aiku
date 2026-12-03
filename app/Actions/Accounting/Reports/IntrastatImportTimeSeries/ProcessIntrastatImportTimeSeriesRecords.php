<?php

/*
 * Author: Steven Wicca <stewicalf@gmail.com>
 * Created: Thu, 13 Feb 2026 16:24:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Accounting\Reports\IntrastatImportTimeSeries;

use App\Actions\Accounting\Reports\IntrastatImportTimeSeries\Hydrators\IntrastatImportTimeSeriesHydrateNumberRecords;
use App\Enums\Accounting\Intrastat\IntrastatDeliveryTermsEnum;
use App\Enums\Accounting\Intrastat\IntrastatNatureOfTransactionEnum;
use App\Enums\Accounting\Intrastat\IntrastatTransportModeEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Helpers\TimeSeriesPeriodCalculator;
use App\Models\Accounting\IntrastatImportTimeSeries;
use App\Models\Helpers\Country;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Support\Facades\DB;
use App\Actions\Traits\AsUniqueUntilProcessingAction;

class ProcessIntrastatImportTimeSeriesRecords implements ShouldBeUniqueUntilProcessing
{
    use AsUniqueUntilProcessingAction;

    /**
     * Dispatches of a period collapse into one run while it waits, so two runs of the same
     * window rarely overlap now that a dispatch during a run queues the next one.
     */
    public const int DEBOUNCE_SECONDS = 300;

    public string $jobQueue = 'sales_slave';
    public function getJobUniqueId(int $organisationId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): string
    {
        return "$organisationId:$frequency->value:$from:$to";
    }

    public function handle(int $organisationId, TimeSeriesFrequencyEnum $frequency, string $from, string $to): void
    {
        [$from, $to] = TimeSeriesPeriodCalculator::expandWindowToFullPeriods($frequency, $from, $to);

        $organisation = Organisation::find($organisationId);

        if (!$organisation) {
            return;
        }

        $euCountryCodes = Country::getCountryCodesInEU();
        $euCountryIds   = Country::whereIn('code', $euCountryCodes)->where('id', '!=', $organisation->country_id)->pluck('id')->toArray();

        if (empty($euCountryIds)) {
            return;
        }

        $this->processTimeSeries($organisation, $euCountryIds, $frequency, $from, $to);
    }

    protected function processTimeSeries(Organisation $organisation, array $euCountryIds, TimeSeriesFrequencyEnum $frequency, string $from, string $to): void
    {
        $supplierMetrics = DB::connection('aiku_no_sticky')->table('stock_delivery_items as sdi')
            ->join('stock_deliveries as sd', 'sd.id', '=', 'sdi.stock_delivery_id')
            ->joinSub(
                DB::connection('aiku_no_sticky')->table('product_has_org_stocks as phos')
                    ->join('products as p', 'p.id', '=', 'phos.product_id')
                    ->select(
                        'phos.org_stock_id',
                        DB::raw('MIN(p.id) as product_id'),
                        DB::raw('MIN(p.tariff_code) as tariff_code'),
                        DB::raw('MIN(COALESCE(p.gross_weight, 0)) as product_weight')
                    )
                    ->whereNotNull('p.tariff_code')
                    ->where('p.tariff_code', '!=', '')
                    ->groupBy('phos.org_stock_id'),
                'stock_products',
                'stock_products.org_stock_id',
                '=',
                'sdi.org_stock_id'
            )
            ->join('org_suppliers as osup', 'osup.id', '=', 'sd.parent_id')
            ->join('suppliers as sup', 'sup.id', '=', 'osup.supplier_id')
            ->leftJoin('addresses as addr', 'addr.id', '=', 'sup.address_id')
            ->where('sd.organisation_id', $organisation->id)
            ->where('sd.state', StockDeliveryStateEnum::CHECKED)
            ->where('sd.parent_type', 'OrgSupplier')
            ->whereIn('addr.country_id', $euCountryIds)
            ->whereNotNull('sd.checked_at')
            ->whereBetween('sd.checked_at', [$from, $to])
            ->where('sdi.unit_quantity', '>', 0)
            ->select(
                'sd.id as stock_delivery_id',
                'sd.checked_at',
                'stock_products.tariff_code',
                'addr.country_id',
                'sdi.unit_quantity',
                'sdi.org_net_amount',
                'stock_products.product_id',
                'stock_products.product_weight'
            );

        $partnerMetrics = DB::connection('aiku_no_sticky')->table('stock_delivery_items as sdi')
            ->join('stock_deliveries as sd', 'sd.id', '=', 'sdi.stock_delivery_id')
            ->joinSub(
                DB::connection('aiku_no_sticky')->table('product_has_org_stocks as phos')
                    ->join('products as p', 'p.id', '=', 'phos.product_id')
                    ->select(
                        'phos.org_stock_id',
                        DB::raw('MIN(p.id) as product_id'),
                        DB::raw('MIN(p.tariff_code) as tariff_code'),
                        DB::raw('MIN(COALESCE(p.gross_weight, 0)) as product_weight')
                    )
                    ->whereNotNull('p.tariff_code')
                    ->where('p.tariff_code', '!=', '')
                    ->groupBy('phos.org_stock_id'),
                'stock_products',
                'stock_products.org_stock_id',
                '=',
                'sdi.org_stock_id'
            )
            ->join('org_partners as opar', 'opar.id', '=', 'sd.parent_id')
            ->join('organisations as partner_org', 'partner_org.id', '=', 'opar.partner_id')
            ->where('sd.organisation_id', $organisation->id)
            ->where('sd.state', StockDeliveryStateEnum::CHECKED)
            ->where('sd.parent_type', 'OrgPartner')
            ->whereIn('partner_org.country_id', $euCountryIds)
            ->whereNotNull('sd.checked_at')
            ->whereBetween('sd.checked_at', [$from, $to])
            ->where('sdi.unit_quantity', '>', 0)
            ->select(
                'sd.id as stock_delivery_id',
                'sd.checked_at',
                'stock_products.tariff_code',
                'partner_org.country_id as country_id',
                'sdi.unit_quantity',
                'sdi.org_net_amount',
                'stock_products.product_id',
                'stock_products.product_weight'
            );

        $rawMetrics = $supplierMetrics->union($partnerMetrics)->get();
        $aggregated = [];

        foreach ($rawMetrics as $item) {
            $tariffCodes = array_map('trim', explode(',', $item->tariff_code));

            foreach ($tariffCodes as $tariffCode) {
                $tariffCode = str_replace(' ', '', trim($tariffCode));

                if (empty($tariffCode)) {
                    continue;
                }

                ['period' => $period, 'periodFrom' => $periodFrom, 'periodTo' => $periodTo] = TimeSeriesPeriodCalculator::resolvePeriodFromDate(Carbon::parse($item->checked_at), $frequency);

                $key = $period . '|' . $tariffCode . '|' . $item->country_id . '|null';

                if (!isset($aggregated[$key])) {
                    $aggregated[$key] = [
                        'period'           => $period,
                        'period_from'      => $periodFrom,
                        'period_to'        => $periodTo,
                        'tariff_code'      => $tariffCode,
                        'country_id'       => $item->country_id,
                        'tax_category_id'  => null,
                        'quantity'         => 0,
                        'value'            => 0,
                        'weight'           => 0,
                        'stock_deliveries' => [],
                        'parts'            => [],
                    ];
                }

                $aggregated[$key]['quantity']                                  += $item->unit_quantity ?? 0;
                $aggregated[$key]['value']                                     += $item->org_net_amount ?? 0;
                $aggregated[$key]['weight']                                    += ($item->unit_quantity ?? 0) * ($item->product_weight ?? 0);
                $aggregated[$key]['stock_deliveries'][$item->stock_delivery_id] = true;
                $aggregated[$key]['parts'][$item->product_id]                   = true;
            }
        }

        foreach ($aggregated as $data) {
            $timeSeries = IntrastatImportTimeSeries::firstOrCreate(
                [
                    'organisation_id' => $organisation->id,
                    'tariff_code'     => $data['tariff_code'],
                    'country_id'      => $data['country_id'],
                    'tax_category_id' => $data['tax_category_id'],
                    'frequency'       => $frequency,
                ],
                [
                    'from' => null,
                    'to'   => null,
                ]
            );

            $timeSeries->records()->updateOrCreate(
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
                    'invoices_count'            => 0,
                    'supplier_tax_numbers'      => null,
                    'valid_tax_numbers_count'   => 0,
                    'invalid_tax_numbers_count' => 0,
                    'mode_of_transport'         => IntrastatTransportModeEnum::ROAD,
                    'delivery_terms'            => IntrastatDeliveryTermsEnum::DAP,
                    'nature_of_transaction'     => IntrastatNatureOfTransactionEnum::OUTRIGHT_PURCHASE,
                ]
            );

            IntrastatImportTimeSeriesHydrateNumberRecords::run($timeSeries->id);
        }
    }
}
