<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\CourierInvoice;

/**
 * Reads the text of a Courier Logistics (Pallet-Track) invoice: one line per consignment, one per extra charge printed
 * under it ("@1Redelivery Charge"), and the sundry layout that bills a single fee against an earlier job. The fuel
 * surcharge is printed once for the invoice. A reading is only returned when its lines add up, to the penny, to the
 * goods total less the fuel, so a layout this does not know never becomes a charge.
 */
class ParseCourierLogisticsInvoice
{
    public const string COURIER = 'courier_logistics';

    private const string CONSIGNMENT = '(?:ANC\d+|\d{7})';

    private const string MONEY = '£?([\d,]+\.\d{2})';

    /**
     * @return array{courier: string, number: string, date: string, fuel_rate: float|null, fuel_amount: float, goods_amount: float, lines: list<array{kind: string, consignment: string|null, description: string|null, sent_on: string|null, your_ref: string|null, references_consignment: string|null, cost: float}>}|null
     */
    public static function parse(string $text): ?array
    {
        if (!str_contains($text, 'Courier Logistics')) {
            return null;
        }

        $rows  = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), fn (string $row) => $row !== ''));
        $lines = [];

        $number = null;
        $date   = null;
        foreach ($rows as $index => $row) {
            if (preg_match('/^0?(\d{6})$/', $row, $match) && preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $rows[$index + 1] ?? '', $dateMatch)) {
                $number = $match[1];
                $date   = "$dateMatch[3]-$dateMatch[2]-$dateMatch[1]";
                break;
            }
        }

        $fuelRate   = null;
        $fuelAmount = 0.0;
        $goods      = null;

        foreach ($rows as $index => $row) {
            if (preg_match('/^('.self::CONSIGNMENT.')\t.*?(\d{2})\/(\d{2})\/(\d{4}).*\t'.self::MONEY.'$/u', $row, $match)) {
                $lines[] = [
                    'kind'                   => 'consignment',
                    'consignment'            => $match[1],
                    'description'            => null,
                    'sent_on'                => "$match[4]-$match[3]-$match[2]",
                    'your_ref'               => self::yourRef($rows[$index + 1] ?? ''),
                    'references_consignment' => null,
                    'cost'                   => self::money($match[5]),
                ];
            } elseif (preg_match('/^@\d+(.+?)\t'.self::MONEY.'/u', $row, $match) && $lines) {
                $parent  = end($lines);
                $lines[] = [
                    'kind'                   => 'extra',
                    'consignment'            => $parent['consignment'],
                    'description'            => trim($match[1]),
                    'sent_on'                => $parent['sent_on'],
                    'your_ref'               => $parent['your_ref'],
                    'references_consignment' => null,
                    'cost'                   => self::money($match[2]),
                ];
            } elseif (preg_match('/^'.self::MONEY.'INV(.+?)(\d{2})\/(\d{2})\/(\d{4})$/u', $row, $match)) {
                $job       = preg_match('/^Job:\s*('.self::CONSIGNMENT.')\s*\/\s*(.+)$/u', $rows[$index + 1] ?? '', $jobMatch) ? $jobMatch : null;
                $reference = trim((string) preg_replace('/\s*Dated:.*$/u', '', $rows[$index + 2] ?? ''));
                $lines[]   = [
                    'kind'                   => 'sundry',
                    'consignment'            => $job[1] ?? null,
                    'description'            => trim($match[2]),
                    'sent_on'                => "$match[5]-$match[4]-$match[3]",
                    'your_ref'               => $job ? trim($job[2].' '.$reference) : null,
                    'references_consignment' => $job[1] ?? null,
                    'cost'                   => self::money($match[1]),
                ];
            } elseif (preg_match('/^([\d.]+)%\s+Fuel Surcharge\s+'.self::MONEY.'$/u', $row, $match)) {
                $fuelRate   = (float) $match[1];
                $fuelAmount = self::money($match[2]);
            } elseif ($goods === null && preg_match('/^(?:£[\d,]+\.\d{2})?\d+ Goods -\s+'.self::MONEY.'/u', $row, $match)) {
                $goods = self::money($match[1]);
            }
        }

        if (!$number || !$lines || $goods === null || self::cents(array_sum(array_column($lines, 'cost'))) !== self::cents($goods - $fuelAmount)) {
            return null;
        }

        foreach ($lines as &$line) {
            if ($line['kind'] === 'consignment' && $line['your_ref'] && preg_match('/(?:^|\s)('.self::CONSIGNMENT.')(?:\s|$)/u', $line['your_ref'], $match)) {
                $line['references_consignment'] = $match[1];
            }
        }

        return [
            'courier'      => self::COURIER,
            'number'       => $number,
            'date'         => $date,
            'fuel_rate'    => $fuelRate,
            'fuel_amount'  => $fuelAmount,
            'goods_amount' => $goods,
            'lines'        => $lines,
        ];
    }

    /**
     * "Your Ref: CHIPPERFIELD\tCollection by 000 - Service:Economy10727SMITH" is CHIPPERFIELD 10727SMITH; a line that
     * is not a Your Ref means the consignment has none.
     */
    private static function yourRef(string $row): ?string
    {
        if (!str_starts_with($row, 'Your Ref:')) {
            return null;
        }

        $parts = array_map(
            fn (string $part) => trim((string) preg_replace('/^Collection by \d+ - Service:(?:Next Day|Economy)/u', '', trim($part))),
            explode("\t", trim(substr($row, strlen('Your Ref:'))))
        );

        $parts = array_values(array_unique(array_filter($parts, fn (string $part) => $part !== '')));

        return $parts ? (string) preg_replace('/\s+/u', ' ', implode(' ', $parts)) : null;
    }

    private static function money(string $amount): float
    {
        return (float) str_replace(',', '', $amount);
    }

    private static function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
