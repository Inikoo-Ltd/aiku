<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\CourierInvoice;

use App\Enums\Fulfilment\CourierInvoiceLine\CourierInvoiceLineStateEnum;
use App\Models\Fulfilment\CourierInvoice;
use App\Models\Fulfilment\Fulfilment;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Keeps a courier invoice that ParseCourierLogisticsInvoice read and that is not already kept. The fuel printed once
 * for the invoice is shared over its lines by their cost, rounded cumulatively in invoice order so the shares add up
 * to the printed amount, and each line is recharged at cost plus fuel plus MARKUP.
 */
class StoreCourierInvoice
{
    use AsAction;

    public const float MARKUP = 0.10;

    /**
     * @param  array{courier: string, number: string, date: string, fuel_rate: float|null, fuel_amount: float, goods_amount: float, lines: list<array{kind: string, consignment: string|null, description: string|null, sent_on: string|null, your_ref: string|null, references_consignment: string|null, cost: float}>}  $reading
     */
    public function handle(Fulfilment $fulfilment, array $reading, ?int $userId = null): ?CourierInvoice
    {
        $existing = CourierInvoice::where('fulfilment_id', $fulfilment->id)
            ->where('courier', $reading['courier'])
            ->where('number', $reading['number'])
            ->exists();

        if ($existing) {
            return null;
        }

        $courierInvoice = DB::transaction(function () use ($fulfilment, $reading, $userId) {
            /** @var CourierInvoice $courierInvoice */
            $courierInvoice = CourierInvoice::create([
                'group_id'        => $fulfilment->group_id,
                'organisation_id' => $fulfilment->organisation_id,
                'fulfilment_id'   => $fulfilment->id,
                'courier'         => $reading['courier'],
                'number'          => $reading['number'],
                'date'            => $reading['date'],
                'fuel_rate'       => $reading['fuel_rate'],
                'fuel_amount'     => $reading['fuel_amount'],
                'goods_amount'    => $reading['goods_amount'],
                'user_id'         => $userId,
            ]);

            foreach (self::shareFuel(array_column($reading['lines'], 'cost'), $reading['fuel_amount']) as $position => $fuel) {
                $line = $reading['lines'][$position];

                $courierInvoice->lines()->create([
                    'fulfilment_id'          => $fulfilment->id,
                    'position'               => $position,
                    'kind'                   => $line['kind'],
                    'consignment'            => $line['consignment'],
                    'description'            => $line['description'],
                    'sent_on'                => $line['sent_on'],
                    'your_ref'               => $line['your_ref'],
                    'references_consignment' => $line['references_consignment'],
                    'cost'                   => $line['cost'],
                    'fuel'                   => $fuel,
                    'recharge_amount'        => self::recharge($line['cost'], $fuel),
                    'state'                  => CourierInvoiceLineStateEnum::UNMATCHED,
                ]);
            }

            return $courierInvoice;
        });

        foreach ($courierInvoice->lines()->get() as $line) {
            MatchCourierInvoiceLine::run($line);
        }

        return $courierInvoice;
    }

    /**
     * @param  list<float>  $costs
     * @return list<float>
     */
    public static function shareFuel(array $costs, float $fuel): array
    {
        $total = array_sum($costs);
        if ($total <= 0 || $fuel == 0.0) {
            return array_fill(0, count($costs), 0.0);
        }

        $shares     = [];
        $cumulative = 0.0;
        $allocated  = 0;
        foreach ($costs as $cost) {
            $cumulative += $cost;
            $upTo       = (int) round($fuel * $cumulative / $total * 100);
            $shares[]   = ($upTo - $allocated) / 100;
            $allocated  = $upTo;
        }

        return $shares;
    }

    public static function recharge(float $cost, float $fuel): float
    {
        return round(($cost + $fuel) * (1 + self::MARKUP), 2);
    }
}
