<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 11 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CarrierInvoice;

/**
 * INI-737. Reads the text (smalot/pdfparser) of the "Soporte factura" PDF that GLS Spain sends with each invoice: one
 * line per expedition with its albarán, date, parcels, kg and amount, or, for a credit note, one line per claim naming
 * the expedition it pays for. A reading is only returned when its lines add up, to the cent, to the total GLS prints,
 * so a layout this does not know never becomes a cost.
 */
class ParseGlsEsInvoiceDetail
{
    public const string CARRIER = 'gls-es';

    private const string MONEY = '-?\d{1,3}(?:\.\d{3})*,\d{2}';

    /**
     * @return array{number: string, client_agency: string|null, kind: string, total: float, lines: list<array{position: int, agency: string|null, expedition: string, albaran: string|null, sent_on: string|null, parcels: int|null, kg: float|null, department: string|null, amount: float}>}|null
     */
    public static function parse(string $text): ?array
    {
        if (!str_contains($text, 'Soporte factura') || !str_contains($text, 'GENERAL LOGISTICS SYSTEMS SPAIN')) {
            return null;
        }
        if (!preg_match('/^Factura:\s*(\d+-\d+)\s*$/mu', $text, $number)) {
            return null;
        }
        $clientAgency = preg_match('/^Cliente:\s*(\d+)-/mu', $text, $client) ? $client[1] : null;

        $rows = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), fn (string $row) => $row !== ''));

        $reading = str_contains($text, 'Total Servicios') ? self::shipments($rows) : self::claims($rows);
        if (!$reading || !$reading['lines']) {
            return null;
        }

        $sum = round(array_sum(array_column($reading['lines'], 'amount')), 2);
        if (abs($sum - $reading['total']) > 0.004) {
            return null;
        }

        return [
            'number'        => $number[1],
            'client_agency' => $clientAgency,
            'kind'          => $reading['kind'],
            'total'         => $reading['total'],
            'lines'         => $reading['lines'],
        ];
    }

    /**
     * @param  list<string>  $rows
     * @return array{kind: string, total: float, lines: list<array<string, mixed>>}|null
     */
    private static function shipments(array $rows): ?array
    {
        $records = [];
        $current = null;
        $total   = null;

        foreach ($rows as $index => $row) {
            if (preg_match('/^(\d+)-(\d{10})\s+\d+-\d*(?:\s*\t(.+))?$/', $row, $start)) {
                $records[] = ['agency' => $start[1], 'expedition' => $start[2], 'rows' => isset($start[3]) ? [trim($start[3])] : []];
                $current   = array_key_last($records);
                continue;
            }

            if ($row === 'Total Servicios' || str_starts_with($row, "Total Servicios\t")) {
                $current = null;
                foreach (array_slice($rows, $index + 1, 6) as $next) {
                    if (preg_match('/^('.self::MONEY.')$/', $next, $money)) {
                        $total = self::money($money[1]);
                        break;
                    }
                }
                continue;
            }

            if (str_starts_with($row, 'De conformidad con lo establecido')) {
                $current = null;
            }

            if ($current !== null) {
                $records[$current]['rows'][] = $row;
            }
        }

        $lines = [];
        foreach ($records as $record) {
            $line = self::shipment($record);
            if (!$line) {
                return null;
            }
            $line['position'] = count($lines) + 1;
            $lines[]          = $line;
        }

        return $total === null ? null : ['kind' => 'shipments', 'total' => $total, 'lines' => $lines];
    }

    /**
     * The amount is the last money printed in the record. The department, when there is one, is printed just before
     * it: alone on its row, or as a single word in the field before it.
     *
     * @param  array{agency: string, expedition: string, rows: list<string>}  $record
     * @return array<string, mixed>|null
     */
    private static function shipment(array $record): ?array
    {
        $detail = null;
        foreach ($record['rows'] as $row) {
            if (preg_match('#^(\d+)\t(\d{2})/(\d{2})/(\d{4})\t(\d+)\t([\d.]+,\d)#', $row, $detail)) {
                break;
            }
        }

        $amountRow = null;
        foreach (array_reverse($record['rows']) as $row) {
            if (preg_match('/(?:^|\t)'.self::MONEY.'$/u', $row) && !preg_match('#^\d+\t\d{2}/\d{2}/\d{4}\t\d+\t[\d.]+,\d\s*$#', $row)) {
                $amountRow = $row;
                break;
            }
        }
        if (!$detail || $amountRow === null) {
            return null;
        }

        $fields     = array_map('trim', explode("\t", $amountRow));
        $amount     = array_pop($fields);
        $department = null;
        if (count($fields) === 1 && $fields[0] !== '' && !str_contains($amountRow, '/')) {
            $department = mb_substr($fields[0], 0, 40);
        } elseif (count($fields) > 1 && preg_match('/^[A-Z0-9][A-Za-z0-9-]{3,19}$/', (string) end($fields)) && count($fields) > (str_contains($amountRow, '/') ? 6 : 2)) {
            $department = end($fields);
        }

        return [
            'agency'     => $record['agency'],
            'expedition' => $record['expedition'],
            'albaran'    => $detail[1],
            'sent_on'    => $detail[4].'-'.$detail[3].'-'.$detail[2],
            'parcels'    => (int) $detail[5],
            'kg'         => (float) str_replace(['.', ','], ['', '.'], $detail[6]),
            'department' => $department,
            'amount'     => self::money($amount),
        ];
    }

    /**
     * @param  list<string>  $rows
     * @return array{kind: string, total: float, lines: list<array<string, mixed>>}|null
     */
    private static function claims(array $rows): ?array
    {
        $lines = [];
        $block = [];
        $total = null;

        foreach ($rows as $row) {
            if (preg_match('/^Total Manuales\t('.self::MONEY.')$/', $row, $money)) {
                $total = self::money($money[1]);
                break;
            }
            if (preg_match('/(?:^|\t)('.self::MONEY.')$/', $row, $money)) {
                if (preg_match_all('/(?<!\d)(\d{10})(?!\d)/', implode("\n", $block), $expeditions) && $expeditions[1]) {
                    $lines[] = [
                        'position'   => count($lines) + 1,
                        'agency'     => null,
                        'expedition' => end($expeditions[1]),
                        'albaran'    => null,
                        'sent_on'    => null,
                        'parcels'    => null,
                        'kg'         => null,
                        'department' => null,
                        'amount'     => self::money($money[1]),
                    ];
                } else {
                    return null;
                }
                $block = [];
                continue;
            }
            $block[] = $row;
        }

        return $total === null ? null : ['kind' => 'claims', 'total' => $total, 'lines' => $lines];
    }

    private static function money(string $amount): float
    {
        return (float) str_replace(['.', ','], ['', '.'], $amount);
    }
}
