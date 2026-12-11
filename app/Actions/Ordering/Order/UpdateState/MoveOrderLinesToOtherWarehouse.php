<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UpdateState;

use App\Actions\CRM\Customer\Hydrators\CustomerHydrateBasket;
use App\Actions\Dropshipping\CustomerClient\Hydrators\CustomerClientHydrateBasket;
use App\Actions\Ordering\Order\UpdateOrderIsShippingTBC;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Actions\Dispatching\CrossDispatch\RaiseCrossDispatchDeliveryNote;
use App\Actions\Dispatching\CrossDispatch\ResolveCrossDispatch;
use App\Actions\Dispatching\DeliveryNoteItem\DeleteDeliveryNoteItem;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\UpdateOrderPaymentsStatus;
use App\Actions\Ordering\Order\UpdateOrderShippingEngineAsManual;
use App\Actions\Ordering\PreOrder\MoveOrderExcessPaymentToPreOrder;
use App\Actions\Ordering\PreOrder\SplitOrderPreOrders;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingEditAuthorisation;
use App\Enums\Dispatching\CrossDispatch\CrossDispatchRefusalEnum;
use App\Enums\Ordering\Order\OrderChargesEngineEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class MoveOrderLinesToOtherWarehouse extends OrgAction
{
    use WithOrderingEditAuthorisation;

    /**
     * HELP-5173. Staff send some lines of an order, the ones the home warehouse is out of, to a sister company's
     * warehouse. The lines move whole, at the price they were sold at, to a new order of the same customer linked to
     * this one, and that order goes to the other warehouse with the engine that moves whole orders. The customer pays
     * shipping once: this order keeps its shipping and charges, the new one has none, and what was paid for the
     * moved lines goes to it through the customer's balance. It is sent no confirmation of its own. What staff
     * corrected on the home note (address, contact, notes) goes onto the new note, and the customs rule is checked
     * on that address. A line on a To Produce list stays home: it is being made for this order.
     * Only an order already in its home warehouse, untouched there: an order still waiting for payment or the office
     * would otherwise have part of it shipped before it is released. One transaction: a refusal anywhere, the pair's shipping limit included, leaves the order as it was.
     *
     * @param  array<int, int>  $transactionIds
     *
     * @throws \Throwable
     */
    public function handle(Order $order, Organisation $dispatcher, array $transactionIds): Order
    {
        $mover     = MoveOrderToWarehouse::make();
        $liveNotes = $mover->liveNotes($order);
        $locks     = [];

        try {
            foreach ($liveNotes as $liveNote) {
                $lock = StoreShipment::lockFor($liveNote);
                if (!$lock->get()) {
                    throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::SHIPMENT_EXISTS->value]]);
                }
                $locks[] = $lock;
            }

            return DB::transaction(function () use ($order, $dispatcher, $transactionIds, $mover, $liveNotes) {
                DeliveryNote::whereIn('id', $liveNotes->pluck('id'))->orderBy('id')->lockForUpdate()->get();
                DeliveryNoteItem::whereIn('delivery_note_id', $liveNotes->pluck('id'))->orderBy('id')->lockForUpdate()->get();
                $order = Order::lockForUpdate()->findOrFail($order->id);

                $notes   = $mover->liveNotes($order);
                $refusal = match (true) {
                    $notes->isEmpty(), $notes->pluck('id')->all() !== $liveNotes->pluck('id')->all() => CrossDispatchRefusalEnum::ORDER_STATE,
                    $notes->contains(fn (DeliveryNote $note) => $note->isCrossDispatch()) => CrossDispatchRefusalEnum::SAME_ORGANISATION,
                    default => self::orderRefusal($order) ?? $mover->refusal($order, $notes),
                };
                if ($refusal) {
                    throw ResolveCrossDispatch::refusal([['reason' => $refusal->value]]);
                }

                $productLines = $order->transactions()->where('model_type', 'Product')->get();
                $lines        = $productLines->whereIn('id', $transactionIds);
                if ($lines->isEmpty() || $lines->count() !== count(array_unique($transactionIds))) {
                    throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::NOTHING_TO_DISPATCH->value]]);
                }
                if ($lines->contains('is_gift', true)) {
                    throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::GIFT->value]]);
                }
                $toPick = fn ($line) => !$line->is_gift && (float) $line->quantity_ordered + (float) $line->quantity_bonus > 0;
                if ($productLines->filter($toPick)->diff($lines)->isEmpty()) {
                    throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::ALL_LINES->value]]);
                }
                if (DB::table('partner_shopping_list_items')->whereIn('transaction_id', $lines->pluck('id'))->whereNull('deleted_at')->exists()) {
                    throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::TO_PRODUCE->value]]);
                }

                $homeNote   = $notes->sole();
                $splitOrder = $this->moveLines($order, $lines->all(), $homeNote);

                $order      = UpdateOrderPaymentsStatus::run($order->refresh());
                $splitOrder = UpdateOrderPaymentsStatus::run($splitOrder);
                MoveOrderExcessPaymentToPreOrder::run($order, $splitOrder, __('Paid with order :reference, part sent from another warehouse as :split', ['reference' => $order->reference, 'split' => $splitOrder->reference]));

                $crossNote = RaiseCrossDispatchDeliveryNote::run($splitOrder->refresh(), $dispatcher, true);
                $mover->carryOver($homeNote->refresh(), $crossNote);

                self::noteOnBoth($order, $splitOrder, $dispatcher);
                $order->customer_client_id
                    ? CustomerClientHydrateBasket::run($order->customer_client_id)
                    : CustomerHydrateBasket::run($order->customer_id);

                return $splitOrder->refresh();
            });
        } finally {
            foreach ($locks as $lock) {
                $lock->release();
            }
        }
    }

    /**
     * What keeps an order's lines from being sent apart, before its notes are looked at: only a wholesale order typed
     * here, not one from a channel or marketplace that must be told of each parcel, nor one whose shipping is still to
     * be agreed, nor one paid by a provider that settles on the invoice, who would be invoiced only for what stays.
     */
    public static function orderRefusal(Order $order): ?CrossDispatchRefusalEnum
    {
        return match (true) {
            $order->shop->type !== ShopTypeEnum::B2B => CrossDispatchRefusalEnum::SHOP_TYPE,
            $order->platform_order_id || ($order->platform && $order->platform->type !== PlatformTypeEnum::MANUAL)
            || $order->isFromOrderchamp() || $order->isFromAnkorstore() || $order->isFromZentrada() => CrossDispatchRefusalEnum::CHANNEL_ORDER,
            UpdateOrderIsShippingTBC::make()->isAwaitingShippingAmount($order) => CrossDispatchRefusalEnum::SHIPPING_TBC,
            $order->payments()->where('payments.status', PaymentStatusEnum::SUCCESS)
                ->whereHas('paymentAccount', fn ($query) => $query->whereIn('type', PaymentAccountTypeEnum::SETTLED_AT_INVOICING))
                ->exists() => CrossDispatchRefusalEnum::PAID_ON_INVOICE,
            default => null,
        };
    }

    /**
     * The orders this one was split with, for the order page: on the original, each part shipped from a sister
     * company with its warehouse and line count; on a part, the original it came from.
     *
     * @return list<array{kind: string, reference: string, warehouse: string|null, lines: int, route: array{name: string, parameters: array<int, string>}}>
     */
    public static function splitParts(Order $order): array
    {
        $ids = array_filter([...Arr::get($order->data ?? [], 'split_order_ids', []), Arr::get($order->data ?? [], 'split_from_order_id')]);
        if (!$ids) {
            return [];
        }

        $originalId = Arr::get($order->data ?? [], 'split_from_order_id');

        return Order::whereIn('id', $ids)->with(['organisation', 'shop'])->orderBy('id')->get()->map(function (Order $part) use ($originalId) {
            $crossNote = MoveOrderToWarehouse::make()->liveNotes($part)->first(fn (DeliveryNote $note) => $note->isCrossDispatch());

            return [
                'kind'      => $part->id === $originalId ? 'original' : 'part',
                'reference' => $part->reference,
                'warehouse' => $crossNote?->organisation->name,
                'lines'     => $part->transactions()->where('model_type', 'Product')->count(),
                'route'     => [
                    'name'       => 'grp.org.shops.show.ordering.orders.show',
                    'parameters' => [$part->organisation->slug, $part->shop->slug, $part->slug],
                ],
            ];
        })->all();
    }

    /**
     * The order a note shipped by a sister company belongs to, for the warehouse page: whose customer it is and,
     * when the note carries lines split off another order, that order's reference.
     *
     * @return array{company: string, part_of: string|null}|null
     */
    public static function crossDispatchFor(DeliveryNote $deliveryNote): ?array
    {
        if (!$deliveryNote->isCrossDispatch()) {
            return null;
        }

        $order      = $deliveryNote->orders()->orderBy('orders.id')->first();
        $originalId = Arr::get($order?->data ?? [], 'split_from_order_id');

        return [
            'company' => $deliveryNote->shop->organisation->name,
            'part_of' => $originalId ? Order::whereKey($originalId)->value('reference') : null,
        ];
    }

    /**
     * Staff on either order see where the other part went.
     */
    public static function noteOnBoth(Order $order, Order $splitOrder, Organisation $dispatcher): void
    {
        $append = fn (Order $target, string $note) => $target->update(['internal_notes' => trim(($target->internal_notes ? $target->internal_notes."\n" : '').$note)]);

        $append($order, __('Some lines sent from :warehouse on order :reference', ['warehouse' => $dispatcher->name, 'reference' => $splitOrder->reference]));
        $append($splitOrder, __('Lines of order :reference, sent from :warehouse', ['reference' => $order->reference, 'warehouse' => $dispatcher->name]));
    }

    /**
     * @param  array<int, Transaction>  $lines
     *
     * @throws \Throwable
     */
    private function moveLines(Order $order, array $lines, DeliveryNote $homeNote): Order
    {
        $splitOrder = SplitOrderPreOrders::make()->storeSiblingOrder($order);
        $splitOrder->update(['tax_category_id' => $order->tax_category_id]);

        $splitOrder->update(['charges_engine' => OrderChargesEngineEnum::MANUAL]);
        UpdateOrderShippingEngineAsManual::run($splitOrder, ['shipping_amount' => 0]);
        $order->update(['charges_engine' => OrderChargesEngineEnum::MANUAL]);
        UpdateOrderShippingEngineAsManual::run($order, ['shipping_amount' => $order->shipping_amount]);

        foreach ($lines as $line) {
            foreach ($line->deliveryNoteItems()->where('delivery_note_id', $homeNote->id)->get() as $deliveryNoteItem) {
                DeleteDeliveryNoteItem::run($deliveryNoteItem);
            }

            $line->update([
                'order_id'        => $splitOrder->id,
                'state'           => TransactionStateEnum::SUBMITTED,
                'in_warehouse_at' => null,
            ]);
            DB::table('transaction_has_offer_allowances')->where('transaction_id', $line->id)->update(['order_id' => $splitOrder->id]);
        }

        $splitOrder->update([
            'state'        => OrderStateEnum::SUBMITTED,
            'status'       => OrderStatusEnum::PROCESSING,
            'submitted_at' => $order->submitted_at,
            'data'         => array_merge($splitOrder->data ?? [], ['split_from_order_id' => $order->id]),
        ]);
        $order->update([
            'data' => array_merge($order->data ?? [], ['split_order_ids' => array_merge(Arr::get($order->data, 'split_order_ids', []), [$splitOrder->id])]),
        ]);

        CalculateOrderTotalAmounts::run($order->refresh(), calculateDiscounts: false);
        CalculateOrderTotalAmounts::run($splitOrder->refresh(), calculateDiscounts: false);

        return $splitOrder->refresh();
    }

    public function rules(): array
    {
        return [
            'transaction_ids'   => ['required', 'array', 'min:1'],
            'transaction_ids.*' => ['integer'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function asController(Order $order, Organisation $organisation, ActionRequest $request): Order
    {
        $this->initialisationFromShop($order->shop, $request);

        try {
            return $this->handle($order, $organisation, $this->validatedData['transaction_ids']);
        } catch (ValidationException $exception) {
            $refusal = json_decode(Arr::first($exception->errors()['refusals'] ?? []) ?? '', true);

            throw ValidationException::withMessages(['cross_dispatch' => MoveOrderToWarehouse::make()->plainReason(Arr::get($refusal, 'reason'))]);
        }
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
