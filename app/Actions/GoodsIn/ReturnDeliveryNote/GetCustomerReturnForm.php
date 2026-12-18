<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\GoodsIn\ReturnDeliveryNote;

use App\Actions\Ordering\Order\CheckClaimCompensation;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteTypeEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Ordering\Order;
use Illuminate\Support\Collection;

/**
 * HELP-5299: what a customer can send back from an order in their account. Lines are the products
 * as ordered, in their units, each spread over the stock lines the warehouse dispatched for it.
 */
class GetCustomerReturnForm
{
    public const array OPEN_STATES = [
        ReturnDeliveryNoteStateEnum::EXPECTED,
        ReturnDeliveryNoteStateEnum::RECEIVED,
        ReturnDeliveryNoteStateEnum::RETURNING,
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function forOrder(Order $order): ?array
    {
        if (!$order->shop->acceptsCustomerReturns() || !$order->dispatched_at) {
            return null;
        }

        $deliveryNotes = self::deliveryNotes($order);
        if ($deliveryNotes->isEmpty()) {
            return null;
        }

        $returns = ReturnDeliveryNote::whereIn('delivery_note_id', $deliveryNotes->pluck('id'))
            ->where('type', ReturnDeliveryNoteTypeEnum::RETURN)
            ->where('state', '!=', ReturnDeliveryNoteStateEnum::CANCELLED)
            ->with('warehouse.address')
            ->orderBy('id')
            ->get();

        $windowDays = (int) $order->shop->customerReturnSetting('window_days');
        $lastDay    = $order->dispatched_at->copy()->addDays($windowDays);
        $hasOpen    = $returns->contains(fn (ReturnDeliveryNote $return) => in_array($return->state, self::OPEN_STATES, true));
        $lines      = $deliveryNotes->every(fn (DeliveryNote $deliveryNote) => self::returnAddress($deliveryNote) !== '') ? self::lines($deliveryNotes) : [];

        if ($returns->isEmpty() && ($lines === [] || now()->gt($lastDay))) {
            return null;
        }

        return [
            'order_id'    => $order->id,
            'window_days' => $windowDays,
            'last_day'    => $lastDay->toIso8601String(),
            'can_return'  => !$hasOpen && $lines !== [] && now()->lte($lastDay),
            'lines'       => $lines,
            'returns'     => $returns->map(fn (ReturnDeliveryNote $return) => [
                'reference' => $return->reference,
                'state'     => $return->state->value,
                'label'     => $return->state === ReturnDeliveryNoteStateEnum::EXPECTED ? __('Waiting for your parcel') : __('Received by us'),
                'reason'    => $return->customer_notes,
                'created_at' => $return->created_at?->toIso8601String(),
                'address'   => self::returnAddress($return->deliveryNote),
            ])->values()->all(),
        ];
    }

    /**
     * @return Collection<int, DeliveryNote>
     */
    public static function deliveryNotes(Order $order): Collection
    {
        return $order->deliveryNotes()
            ->where('type', DeliveryNoteTypeEnum::ORDER)
            ->where('state', DeliveryNoteStateEnum::DISPATCHED)
            ->orderBy('delivery_notes.id')
            ->get();
    }

    /**
     * @param  Collection<int, DeliveryNote>  $deliveryNotes
     *
     * @return array<int, array{transaction_id: int, code: ?string, name: ?string, returnable: int, items: array<int, array{id: int, delivery_note_id: int, per_unit: float}>}>
     */
    public static function lines(Collection $deliveryNotes): array
    {
        return DeliveryNoteItem::query()
            ->whereIn('delivery_note_id', $deliveryNotes->pluck('id'))
            ->whereNotNull('transaction_id')
            ->with('transaction.asset')
            ->orderBy('id')
            ->get()
            ->groupBy('transaction_id')
            ->map(function (Collection $stockLines, $transactionId) {
                $transaction = $stockLines->first()->transaction;
                $units       = (float) $transaction?->quantity_dispatched;
                $sentLines   = $stockLines->map(fn (DeliveryNoteItem $item) => [
                    'item' => $item,
                    'sent' => CheckClaimCompensation::stockLineSent($item),
                ])->filter(fn (array $line) => $line['sent'] > 0);

                if ($units <= 0 || $sentLines->isEmpty()) {
                    return null;
                }

                $shareLeft = $sentLines->min(fn (array $line) => max(0, $line['sent'] - (float) $line['item']->quantity_returned) / $line['sent']);

                $piecesLeft = $units * $shareLeft;
                $nearest    = round($piecesLeft);

                return [
                    'transaction_id' => (int) $transactionId,
                    'code'           => $transaction->asset?->code,
                    'name'           => $transaction->asset?->name,
                    'returnable'     => (int) (abs($piecesLeft - $nearest) < 0.05 ? $nearest : floor($piecesLeft)),
                    'items'          => $sentLines->map(fn (array $line) => [
                        'id'               => $line['item']->id,
                        'delivery_note_id' => $line['item']->delivery_note_id,
                        'per_unit'         => $line['sent'] / $units,
                    ])->values()->all(),
                ];
            })
            ->filter(fn (?array $line) => $line !== null && $line['returnable'] >= 1)
            ->values()
            ->all();
    }

    public static function returnAddress(DeliveryNote $deliveryNote): string
    {
        return (string) $deliveryNote->warehouse->address?->formatted_address;
    }
}
