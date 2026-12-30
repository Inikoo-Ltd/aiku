<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 28 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Reports\Intrastat;

use App\Enums\Accounting\Intrastat\IntrastatDeliveryTermsEnum;
use App\Enums\Accounting\Intrastat\IntrastatNatureOfTransactionEnum;
use App\Enums\Accounting\Intrastat\IntrastatTransportModeEnum;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * HELP-5393. The AEAT file of the goods that arrived in one month. A line with a problem is listed and left out,
 * no missing value is ever filled in, and the partner VAT field stays empty: it is only declared on dispatches.
 */
class ExportIntrastatArrivalsAeat extends ExportIntrastatAeat
{
    protected string $filePrefix = 'intrastat_aeat_arrivals_';

    private const array COMPUTED_UNITS = ['-', 'p/st', 'pa', 'g'];

    public function handle(Organisation $organisation, array $filters, ?array $fallback = null): array
    {
        $dates = $filters['between']['from'] ?? '';

        if (!is_string($dates) || !preg_match('/^(\d{6})\d{2}-\1\d{2}$/', $dates)) {
            $reason = __('choose dates inside one month, AEAT takes one declaration per month');

            return ['lines' => [], 'log' => [], 'errors' => [$reason], 'summary' => [$reason => 1]];
        }

        $period = explode('-', $dates);
        $from   = Carbon::createFromFormat('Ymd', $period[0])->startOfDay()->toDateTimeString();
        $to     = Carbon::createFromFormat('Ymd', $period[1])->endOfDay()->toDateTimeString();

        return $this->buildArrivals(
            GetIntrastatArrivals::run($organisation, $from, $to),
            GetIntrastatArrivals::make()->uncheckedLines($organisation, $from, $to)
        );
    }

    /**
     * @param  Collection<string, int>|null  $uncheckedLines  by delivery reference
     * @return array{lines: list<string>, log: list<string>, errors: list<string>, summary: array<string, int>}
     */
    public function buildArrivals(Collection $arrivals, ?Collection $uncheckedLines = null): array
    {
        $log     = [implode("\t", ['delivery', 'arrived', 'invoice', 'item', 'units', 'net kg', 'value', 'tariff code', 'from', 'origin', 'result'])];
        $errors  = [];
        $summary = [];
        $rows    = [];

        foreach ($arrivals as $arrival) {
            $commodity = $this->commodityCode($arrival->tariff_code);
            $origin    = (string) $arrival->origin_country_code;
            $weightKg  = $arrival->quantity * (float) $arrival->net_weight / 1000;
            $problems  = $this->arrivalProblems($arrival, $commodity, $origin);

            foreach ($problems as $reason => $problem) {
                $errors[]         = "$arrival->delivery_reference $arrival->org_stock_code: $problem";
                $summary[$reason] = ($summary[$reason] ?? 0) + 1;
            }

            $log[] = implode("\t", [
                $arrival->delivery_reference, Carbon::parse($arrival->arrived_at)->toDateString(), $arrival->invoice_reference, $arrival->org_stock_code,
                $this->decimal($arrival->quantity, 3), $this->decimal($weightKg, 3), $this->amount($arrival->value), $commodity, $arrival->country_code, $origin,
                $problems === [] ? __('in the file') : __('left out: :problems', ['problems' => implode(', ', $problems)]),
            ]);

            if ($problems === []) {
                $key          = "$arrival->country_code|$commodity|$origin";
                $rows[$key] ??= ['country' => $arrival->country_code, 'commodity' => $commodity, 'origin' => $origin, 'weight' => 0, 'quantity' => 0, 'value' => 0];
                $rows[$key]['weight']   += $weightKg;
                $rows[$key]['quantity'] += $arrival->quantity;
                $rows[$key]['value']    += $arrival->value;
            }
        }

        foreach ($uncheckedLines ?? [] as $reference => $count) {
            $problem           = __('received but not checked yet');
            $errors[]          = "$reference: ".__(':count items received but not checked yet', ['count' => $count]);
            $summary[$problem] = ($summary[$problem] ?? 0) + $count;
            $log[]             = implode("\t", [$reference, '', '', __(':count items', ['count' => $count]), '', '', '', '', '', '', __('left out: :problems', ['problems' => $problem])]);
        }

        arsort($summary);
        ksort($rows);

        return ['lines' => array_map($this->arrivalLine(...), array_values($rows)), 'log' => $log, 'errors' => $errors, 'summary' => $summary];
    }

    protected function checkedRows(array $result): int
    {
        return max(0, count($result['log']) - 1);
    }

    /**
     * @param  array{country: string, commodity: string, origin: string, weight: float, quantity: float, value: float}  $row
     */
    private function arrivalLine(array $row): string
    {
        return implode(self::SEPARATOR, [
            $row['country'],
            self::PROVINCE,
            IntrastatDeliveryTermsEnum::DAP->value,
            IntrastatNatureOfTransactionEnum::OUTRIGHT_PURCHASE->value,
            IntrastatTransportModeEnum::ROAD->value,
            '',
            $row['commodity'],
            $row['origin'],
            self::STATISTICAL_PROCEDURE,
            $this->decimal($row['weight'], 3),
            $this->supplementaryUnits($this->supplementaryUnit($row['commodity']), $row['quantity'], $row['weight'] * 1000),
            $this->amount($row['value']),
            $this->amount($row['value']),
            '',
        ]);
    }

    /**
     * @return array<string, string> as validateRow
     */
    private function arrivalProblems(object $arrival, string $commodity, string $origin): array
    {
        $unit     = $this->supplementaryUnit($commodity);
        $grams    = fn (mixed $weight): string => $this->decimal((float) $weight, 1);
        $problems = [];

        if (!preg_match('/^\d{8}$/', $commodity)) {
            $problems += $this->problem("commodity code ':code' is not eight digits", ['code' => $commodity]);
        } elseif ($unit === null) {
            $problems += $this->problem("commodity code ':code' is not in the 2026 Combined Nomenclature", ['code' => $commodity]);
        } elseif (!in_array($unit, self::COMPUTED_UNITS, true)) {
            $problems += $this->problem("commodity code ':code' also needs the quantity in ':unit', which aiku does not know", ['code' => $commodity, 'unit' => $unit]);
        }
        if (!preg_match('/^[A-Z]{2}$/', $origin)) {
            $problems += $this->problem('country of origin missing on the item');
        }
        if ((float) $arrival->net_weight <= 0) {
            $problems += $this->problem('net weight missing on the item');
        } elseif ((float) $arrival->net_weight < (float) $arrival->content_weight / 2) {
            $problems += $this->problem("net weight ':net g' is less than half of the weight printed on the item ':printed g'", ['net' => $grams($arrival->net_weight), 'printed' => $grams($arrival->content_weight)]);
        } elseif ((float) $arrival->net_weight > 1.001 * max((float) $arrival->gross_weight, (float) $arrival->content_weight)) {
            $problems += $this->problem("net weight ':net g' is more than the gross weight of the item ':gross g'", ['net' => $grams($arrival->net_weight), 'gross' => $grams($arrival->gross_weight)]);
        }
        if (round($arrival->value, 2) <= 0) {
            $problems += $this->problem('no cost on the delivery and no partner invoice for it');
        }

        return $problems;
    }
}
