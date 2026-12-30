<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 16 Apr 2026 14:00:43 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\WaitingCrmItem;

use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateWaitingItems;
use App\Actions\Dispatching\CrossDispatch\ResolveCrossDispatch;
use App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\Picking\StoreNotPickPicking;
use App\Actions\Ordering\Order\CalculateOrderDiscounts;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithOrdersOrDispatchingAuthorisation;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Enums\Ordering\Transaction\TransactionStatusEnum;
use App\Models\Catalogue\Product;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\SysAdmin\User;
use App\Notifications\Work\WorkNotifier;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class ReplaceWaitingCrmItemProduct extends OrgAction
{
    use WithOrdersOrDispatchingAuthorisation;
    /**
     * @throws \Throwable
     */
    public function handle(DeliveryNoteItem $deliveryNoteItem, User $user, array $modelData): void
    {
        /** @var \App\Models\Ordering\Order $order */
        $order = $deliveryNoteItem->deliveryNote->orders()->first();
        if (!$order) {
            abort(404);
        }


        DB::transaction(function () use ($deliveryNoteItem, $modelData, $order, $user) {
            $crmWaitingQuantity = $deliveryNoteItem->quantity_waiting_crm;

            /*
             * A stock packed in an outer can be replaced a fraction of a pack at a time: swapping
             * 2 of a 16-pack leaves 14/16 still waiting for CRM, to be replaced, not picked or sent
             * back to the warehouse in a later decision. Without a quantity the whole lot goes.
             */
            $replacedQuantity = $this->resolveQuantityInPacks(
                Arr::get($modelData, 'quantity'),
                Arr::get($modelData, 'units'),
                $deliveryNoteItem->orgStock?->packed_in
            );

            if ($replacedQuantity === null || $replacedQuantity <= 0 || $replacedQuantity > $crmWaitingQuantity) {
                $replacedQuantity = $crmWaitingQuantity;
            }

            $remainingQuantity = round($crmWaitingQuantity - $replacedQuantity, 6);

            $deliveryNoteItem->update([
                'quantity_waiting_crm' => $remainingQuantity,
            ]);
            DeliveryNoteHydrateWaitingItems::run($deliveryNoteItem->delivery_note_id);

            StoreNotPickPicking::make()->action(
                $deliveryNoteItem,
                $user,
                [
                    'quantity' => $replacedQuantity
                ]
            );


            foreach ($modelData['products'] as $productData) {
                $product = Product::find($productData['id']);
                if ($product) {
                    /*
                     * The replacement moves in cuts too: 4 of a 16-pack of the new product answers
                     * 4 of a 16-pack of the old one, so the line is ordered as a quarter of a pack.
                     */
                    $quantityOrdered = $this->resolveQuantityInPacks(
                        Arr::get($productData, 'quantity'),
                        Arr::get($productData, 'units'),
                        $product->units
                    );

                    if ($quantityOrdered === null || $quantityOrdered <= 0) {
                        continue;
                    }

                    /**
                     * Replacing a free gift must stay free: the gift's own line carries the quantity
                     * as a bonus and prices at zero, so a replacement stored as an ordered quantity
                     * charges for what was given away - on an order that is already paid, leaving it
                     * short by the replacement's price with nobody to collect it.
                     *
                     * A replacement delivery note re-sends goods the customer has already paid and
                     * been invoiced for, so a swap made on one is free for the same reason: the note
                     * reuses the original transactions and raises no invoice of its own.
                     */
                    $isFree = (bool)$deliveryNoteItem->transaction?->is_gift
                        || $deliveryNoteItem->deliveryNote->type == DeliveryNoteTypeEnum::REPLACEMENT;

                    $orgStocks = ResolveCrossDispatch::make()->orgStocksForDeliveryNote($deliveryNoteItem->deliveryNote, $product->orgStocks);

                    $transaction = StoreTransaction::make()->action(
                        order: $order,
                        historicAsset: $product->currentHistoricProduct,
                        modelData: [
                            'quantity_ordered' => $isFree ? 0 : $quantityOrdered,
                            'quantity_bonus'   => $isFree ? $quantityOrdered : 0,
                            'is_gift'          => $isFree,
                            'state'            => TransactionStateEnum::HANDLING_BLOCKED,
                            'status'           => TransactionStatusEnum::PROCESSING,
                            'submitted_at'     => now()
                        ]
                    );

                    foreach ($orgStocks as $orgStock) {
                        $quantity = DeliveryNoteItem::requiredQuantity((float) $orgStock->pivot->quantity, (float) $transaction->quantity_ordered + (float) $transaction->quantity_bonus);
                        if ($quantity > 0) {
                            $deliveryNoteItemData = [
                                'org_stock_id'               => $orgStock->id,
                                'transaction_id'             => $transaction->id,
                                'quantity_required'          => $quantity,
                                'original_quantity_required' => $quantity,
                            ];

                            $replacementDeliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNoteItem->deliveryNote, $deliveryNoteItemData);
                            $replacementDeliveryNoteItem->update([
                                'data' => array_merge($replacementDeliveryNoteItem->data ?? [], [
                                    DeliveryNoteItem::SUBSTITUTE_FOR => $deliveryNoteItem->substituteFor() ?? $deliveryNoteItem->id,
                                ]),
                            ]);
                            WorkNotifier::modified($deliveryNoteItem->deliveryNote, 'lines');

                            /*
                             * A picker still on the note (AWS38872) was handed the replacement as a
                             * line waiting for the warehouse, with nothing to do but undo the waiting
                             * before picking it. While the note is being picked the replacement is
                             * just one more line to pick; the waiting list is for notes nobody is on,
                             * where it is the only way the warehouse learns there is new work.
                             */
                            if ($deliveryNoteItem->deliveryNote->state == DeliveryNoteStateEnum::HANDLING) {
                                $replacementDeliveryNoteItem->update([
                                    'state' => DeliveryNoteItemStateEnum::HANDLING,
                                ]);
                            } else {
                                /*
                                 * Released by customer service like a line sent back to the
                                 * warehouse (HELP-4683): it goes first in the warehouse's list, and
                                 * the note stays ready to contact the customer about its other
                                 * missing items instead of vanishing from that list until it is picked.
                                 */
                                $replacementDeliveryNoteItem->update([
                                    'state'                         => DeliveryNoteItemStateEnum::HANDLING_BLOCKED,
                                    'quantity_waiting_warehouse'    => $quantity,
                                    'waiting_warehouse_released_at' => now(),
                                ]);
                                DeliveryNoteHydrateWaitingItems::run($replacementDeliveryNoteItem->delivery_note_id);
                            }
                            CalculateDeliveryNoteItemTotalPicked::run($replacementDeliveryNoteItem);
                        }
                    }
                }
            }
        });

        /**
         * The replacement line is stored at full price: StoreTransaction's totals pass skips the
         * discount recalculation for orders past submission. Run it explicitly so the new line gets
         * the discounts the customer is entitled to; CalculateOrderDiscounts prices post-submission
         * orders against the offers valid at submission time, so this cannot alter the other lines.
         */
        CalculateOrderDiscounts::run($order->refresh());
    }

    /**
     * Quantities are stored in packs. A cut is sent as a count of single items instead, leaving the
     * pack size to the server so a stale page cannot price a swap against the wrong outer.
     */
    private function resolveQuantityInPacks(float|int|null $quantity, float|int|null $units, float|int|null $packedIn): ?float
    {
        if ($units !== null) {
            $packedIn = (float)($packedIn ?: 1);

            return $packedIn > 0 ? round($units / $packedIn, 6) : null;
        }

        return $quantity === null ? null : (float)$quantity;
    }

    public function rules(): array
    {
        return [
            'quantity'            => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'units'               => ['sometimes', 'nullable', 'integer', 'gt:0'],
            'products'            => ['required', 'array', 'min:1'],
            'products.*.id'       => ['required', 'integer', 'exists:products,id'],
            'products.*.quantity' => ['required_without:products.*.units', 'numeric', 'min:0'],
            'products.*.units'    => ['required_without:products.*.quantity', 'integer', 'min:0'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function asController(DeliveryNoteItem $deliveryNoteItem, ActionRequest $request): void
    {
        $this->warehouse = $deliveryNoteItem->deliveryNote->warehouse;
        $this->initialisationFromShop($deliveryNoteItem->deliveryNote->shop, $request);

        $this->handle($deliveryNoteItem, $request->user(), $this->validatedData);
    }
}
