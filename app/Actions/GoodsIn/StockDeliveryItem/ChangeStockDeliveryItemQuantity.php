<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-19 10:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\GoodsIn\StockDeliveryItem;

use App\Actions\GoodsIn\StockDelivery\AddPurchaseOrderItemsToStockDelivery;
use App\Actions\GoodsIn\StockDelivery\AddPurchaseOrdersToStockDelivery;
use App\Actions\GoodsIn\StockDelivery\Hydrators\StockDeliveriesHydrateItems;
use App\Actions\GoodsIn\StockDelivery\RemovePurchaseOrderFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\GoodsIn\StockDelivery\Traits\HasStockDeliveryHydrators;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateDeliveryState;
use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateTransactions;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Sets how many units of a line go in a container in process. Fewer units go back to awaiting delivery on the
 * purchase order, the line keeping its unit price. More units are taken from what its purchase order line still has
 * awaiting delivery, through AddPurchaseOrderItemsToStockDelivery so the same caps apply. Units beyond that (the agent
 * loaded more than was ordered, HELP-5104) need a buyer to confirm once per container that they are physically in it;
 * they are added at the line's unit price and the purchase order is left as it is. The agent's users never confirm:
 * they ask the buyer to change the quantity ordered (AskPurchaseOrderTransactionQuantityChange) or add units from their
 * warehouse. Taking every unit off is
 * RemoveStockDeliveryItemsFromStockDelivery.
 */
class ChangeStockDeliveryItemQuantity extends OrgAction
{
    use HasStockDeliveryHydrators;

    private StockDeliveryItem $stockDeliveryItem;

    public static function canBeChanged(StockDeliveryItem $stockDeliveryItem): bool
    {
        return $stockDeliveryItem->stockDelivery
            && RemovePurchaseOrderFromStockDelivery::acceptsRemovals($stockDeliveryItem->stockDelivery)
            && !in_array($stockDeliveryItem->state, [StockDeliveryItemStateEnum::CANCELLED, StockDeliveryItemStateEnum::NOT_RECEIVED], true)
            && (float) $stockDeliveryItem->unit_quantity > 0;
    }

    /**
     * Units each line of the container can still take from its purchase order line, keyed by stock delivery item id.
     *
     * @return array<int, float>
     */
    public static function addableUnitQuantities(StockDelivery $stockDelivery): array
    {
        if (!RemovePurchaseOrderFromStockDelivery::acceptsRemovals($stockDelivery)) {
            return [];
        }

        $awaitingByTransaction = AddPurchaseOrderItemsToStockDelivery::addableItems($stockDelivery)->get()
            ->mapWithKeys(fn (PurchaseOrderTransaction $transaction) => [$transaction->id => max(0, (float) $transaction->quantity_awaiting_delivery)]);

        return $stockDelivery->items()
            ->whereNotIn('state', [StockDeliveryItemStateEnum::CANCELLED, StockDeliveryItemStateEnum::NOT_RECEIVED])
            ->get(['id', 'data'])
            ->mapWithKeys(fn (StockDeliveryItem $item) => [$item->id => (float) ($awaitingByTransaction[(int) data_get($item->data, 'purchase_order_transaction_id')] ?? 0)])
            ->filter(fn (float $units) => $units > 0)
            ->all();
    }

    public static function addableUnitQuantity(StockDeliveryItem $stockDeliveryItem): float
    {
        return self::addableUnitQuantities($stockDeliveryItem->stockDelivery)[$stockDeliveryItem->id] ?? 0;
    }

    public static function overPurchaseOrderConfirmed(StockDelivery $stockDelivery): bool
    {
        return filled(data_get($stockDelivery->data, 'over_purchase_order_confirmed_at'));
    }

    public static function canConfirmOverPurchaseOrder(StockDelivery $stockDelivery, ?User $user): bool
    {
        return $user !== null && $user->authTo("procurement.$stockDelivery->organisation_id.edit");
    }

    /**
     * The confirmation only covers units beyond what was ordered: units ordered but not yet received at the agent
     * warehouse still have to be received there first (HELP-4292).
     */
    public static function awaitsAgentReceipt(StockDeliveryItem $stockDeliveryItem): bool
    {
        $transactionId = data_get($stockDeliveryItem->data, 'purchase_order_transaction_id');
        if (!$transactionId || !AddPurchaseOrdersToStockDelivery::shipsFromAgentWarehouse($stockDeliveryItem->stockDelivery)) {
            return false;
        }

        $received = StoreStockDeliveryFromPurchaseOrder::quantityReceivedAtAgentWarehouse();

        return (bool) PurchaseOrderTransaction::whereKey($transactionId)
            ->selectRaw('(('.$received->toSql().') < purchase_order_transactions.quantity_ordered - 0.0001) as awaits_receipt', $received->getBindings())
            ->value('awaits_receipt');
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return AddPurchaseOrdersToStockDelivery::userCanAdd($this->stockDeliveryItem->stockDelivery, $request->user());
    }

    public function rules(): array
    {
        return [
            'unit_quantity'               => ['required', 'numeric', 'gt:0'],
            'confirm_over_purchase_order' => ['sometimes', 'boolean'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'unit_quantity.gt' => __('To take every unit out of the container, remove the item'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!self::canBeChanged($this->stockDeliveryItem)) {
            $validator->errors()->add('unit_quantity', __('Quantities can only be changed in a container in process'));

            return;
        }

        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $unitQuantity = (float) $validator->getData()['unit_quantity'];
        $current      = (float) $this->stockDeliveryItem->unit_quantity;
        $addable      = self::addableUnitQuantity($this->stockDeliveryItem);

        if ($unitQuantity == $current) {
            $validator->errors()->add('unit_quantity', __('The container already has :units units of this item', ['units' => $current]));
        } elseif ($unitQuantity - $current > $addable + 0.0001) {
            if (self::awaitsAgentReceipt($this->stockDeliveryItem)) {
                $validator->errors()->add('unit_quantity', __('At most :units units can go in the container, the rest of the purchase order line is not received at the agent warehouse yet', [
                    'units' => $current + $addable,
                ]));
            } elseif (!$this->asAction && !self::canConfirmOverPurchaseOrder($this->stockDeliveryItem->stockDelivery, request()->user())) {
                $validator->errors()->add('unit_quantity', __('At most :units units can go in the container: ask the buyer to change the quantity ordered on the purchase order line, or add the units from your warehouse', [
                    'units' => $current + $addable,
                ]));
            } elseif (!self::overPurchaseOrderConfirmed($this->stockDeliveryItem->stockDelivery) && !($validator->getData()['confirm_over_purchase_order'] ?? false)) {
                $validator->errors()->add('unit_quantity', __('More than :units units is more than the purchase order has awaiting delivery: confirm the units are physically in the container', [
                    'units' => $current + $addable,
                ]));
            }
        }
    }

    public function handle(StockDeliveryItem $stockDeliveryItem, float $unitQuantity, bool $confirmOverPurchaseOrder = false, ?int $confirmedByUserId = null): StockDeliveryItem
    {
        $stockDelivery = $stockDeliveryItem->stockDelivery;
        $current       = (float) $stockDeliveryItem->unit_quantity;
        $transaction   = PurchaseOrderTransaction::find(data_get($stockDeliveryItem->data, 'purchase_order_transaction_id'));

        if ($unitQuantity > $current) {
            DB::transaction(function () use ($stockDelivery, $stockDeliveryItem, $unitQuantity, $current, $transaction, $confirmOverPurchaseOrder, $confirmedByUserId) {
                $fromPurchaseOrder = min($unitQuantity - $current, self::addableUnitQuantity($stockDeliveryItem));
                $overPurchaseOrder = $unitQuantity - $current - $fromPurchaseOrder > 0.0001;

                if ($overPurchaseOrder && (self::awaitsAgentReceipt($stockDeliveryItem) || (!$confirmOverPurchaseOrder && !self::overPurchaseOrderConfirmed($stockDelivery->fresh())))) {
                    throw ValidationException::withMessages(['unit_quantity' => __('The purchase order line changed meanwhile, try again')]);
                }

                if ($fromPurchaseOrder > 0) {
                    AddPurchaseOrderItemsToStockDelivery::make()->action($stockDelivery, [
                        'items' => [[
                            'purchase_order_transaction_id' => $transaction?->id,
                            'unit_quantity'                 => $fromPurchaseOrder,
                        ]],
                    ]);
                }

                if ($overPurchaseOrder) {
                    $this->setUnitQuantity($stockDelivery, $stockDeliveryItem, $unitQuantity, recordConfirmation: $confirmOverPurchaseOrder, confirmedByUserId: $confirmedByUserId);
                }
            });

            StockDeliveriesHydrateItems::run($stockDelivery);
        } else {
            $this->setUnitQuantity($stockDelivery, $stockDeliveryItem, $unitQuantity);

            if ($transaction?->purchaseOrder) {
                PurchaseOrderHydrateTransactions::dispatch($transaction->purchaseOrder);
                PurchaseOrderHydrateDeliveryState::run($transaction->purchaseOrder);
            }

            StockDeliveriesHydrateItems::run($stockDelivery);
        }

        $this->runStockDeliveryHydrators($stockDelivery);

        return $stockDeliveryItem->refresh();
    }

    private function setUnitQuantity(StockDelivery $stockDelivery, StockDeliveryItem $stockDeliveryItem, float $unitQuantity, bool $recordConfirmation = false, ?int $confirmedByUserId = null): void
    {
        DB::transaction(function () use ($stockDelivery, $stockDeliveryItem, $unitQuantity, $recordConfirmation, $confirmedByUserId) {
            $stockDelivery     = StockDelivery::whereKey($stockDelivery->id)->lockForUpdate()->first();
            $stockDeliveryItem = StockDeliveryItem::lockForUpdate()->findOrFail($stockDeliveryItem->id);
            $netAmount         = (float) $stockDeliveryItem->net_amount * $unitQuantity / (float) $stockDeliveryItem->unit_quantity;

            $stockDeliveryItem->update([
                'unit_quantity'  => $unitQuantity,
                'net_amount'     => $netAmount,
                'org_net_amount' => $netAmount * (float) ($stockDeliveryItem->org_exchange ?? 1),
                'grp_net_amount' => $netAmount * (float) ($stockDeliveryItem->grp_exchange ?? 1),
            ]);

            if ($recordConfirmation && !self::overPurchaseOrderConfirmed($stockDelivery)) {
                $stockDelivery->update(['data' => array_merge($stockDelivery->data ?? [], [
                    'over_purchase_order_confirmed_at'    => now()->toIso8601String(),
                    'over_purchase_order_confirmed_by_id' => $confirmedByUserId,
                ])]);
            }
        });
    }

    public function asController(StockDeliveryItem $stockDeliveryItem, ActionRequest $request): StockDeliveryItem
    {
        $this->stockDeliveryItem = $stockDeliveryItem;
        $this->initialisation($stockDeliveryItem->organisation, $request);

        return $this->handle($stockDeliveryItem, (float) $this->validatedData['unit_quantity'], (bool) ($this->validatedData['confirm_over_purchase_order'] ?? false), $request->user()->id);
    }

    public function action(StockDeliveryItem $stockDeliveryItem, float $unitQuantity, bool $confirmOverPurchaseOrder = false, ?int $confirmedByUserId = null): StockDeliveryItem
    {
        $this->asAction          = true;
        $this->stockDeliveryItem = $stockDeliveryItem;
        $this->initialisation($stockDeliveryItem->organisation, ['unit_quantity' => $unitQuantity, 'confirm_over_purchase_order' => $confirmOverPurchaseOrder]);

        return $this->handle($stockDeliveryItem, (float) $this->validatedData['unit_quantity'], $confirmOverPurchaseOrder, $confirmedByUserId);
    }

    public function htmlResponse(): RedirectResponse
    {
        return redirect()->back();
    }
}
