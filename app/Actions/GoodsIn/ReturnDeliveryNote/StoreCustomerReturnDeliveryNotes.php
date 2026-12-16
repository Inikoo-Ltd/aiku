<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\GoodsIn\ReturnDeliveryNote;

use App\Actions\GoodsIn\ReturnDeliveryNote\Traits\WithHydrateReturnDeliveryNotes;
use App\Actions\GoodsIn\ReturnDeliveryNoteItem\StoreReturnDeliveryNoteItems;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5299: the customer announces a return from their account, one per delivery note it touches.
 * It waits as expected until the warehouse receives the parcel; the delivery note is not marked
 * returned before that.
 */
class StoreCustomerReturnDeliveryNotes
{
    use AsAction;
    use WithHydrateReturnDeliveryNotes;

    /**
     * @param  array<int, int>  $quantities  units to send back, by transaction id
     *
     * @return Collection<int, ReturnDeliveryNote>
     * @throws \Throwable
     */
    public function handle(Order $order, array $quantities, string $reason): Collection
    {
        $returns = DB::transaction(function () use ($order, $quantities, $reason) {
            Order::whereKey($order->id)->lockForUpdate()->first();

            $form = GetCustomerReturnForm::forOrder($order);
            if (!$form || !$form['can_return']) {
                throw ValidationException::withMessages(['quantities' => __('This order cannot be returned.')]);
            }

            $lines         = collect($form['lines'])->keyBy('transaction_id');
            $itemsByNote   = [];
            $quantities    = array_filter(array_map('intval', $quantities), fn (int $quantity) => $quantity > 0);

            if ($quantities === []) {
                throw ValidationException::withMessages(['quantities' => __('Choose at least one product to return.')]);
            }

            foreach ($quantities as $transactionId => $quantity) {
                $line = $lines->get($transactionId);
                if (!$line || $quantity > $line['returnable']) {
                    throw ValidationException::withMessages(['quantities' => __('You can return up to :quantity of :product.', ['quantity' => $line['returnable'] ?? 0, 'product' => $line['code'] ?? ''])]);
                }

                foreach ($line['items'] as $item) {
                    $itemsByNote[$item['delivery_note_id']][$item['id']] = round($item['per_unit'] * $quantity, 3);
                }
            }

            return collect($itemsByNote)->map(function (array $items, int $deliveryNoteId) use ($reason) {
                $deliveryNote = DeliveryNote::find($deliveryNoteId);

                $returnDeliveryNote = StoreReturnDeliveryNote::make()->action($deliveryNote, [
                    'state'          => ReturnDeliveryNoteStateEnum::EXPECTED,
                    'expected_at'    => now(),
                    'customer_notes' => $reason,
                ]);

                foreach ($items as $deliveryNoteItemId => $quantity) {
                    StoreReturnDeliveryNoteItems::make()->action($returnDeliveryNote, [
                        'delivery_note_items_id' => $deliveryNoteItemId,
                        'total_expected_qty'     => $quantity,
                    ]);
                }

                return $returnDeliveryNote->refresh();
            })->values();
        });

        $returns->each(fn (ReturnDeliveryNote $returnDeliveryNote) => $this->hydrateReturnDeliveryNotes($returnDeliveryNote));

        return $returns;
    }

    /**
     * @param  array{quantities: array<int, int>, reason: string}  $modelData
     */
    public function action(Order $order, array $modelData): Collection
    {
        return $this->handle($order, Arr::get($modelData, 'quantities', []), Arr::get($modelData, 'reason', ''));
    }
}
