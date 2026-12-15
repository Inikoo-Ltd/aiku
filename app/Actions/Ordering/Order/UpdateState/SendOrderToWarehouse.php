<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:11 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UpdateState;

use App\Actions\Production\JobOrder\FillToOrder;
use App\Actions\Production\PartnerShippingList\AssignToProduceLinesAutomatically;
use App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder;
use App\Enums\Ordering\PreOrder\PreOrderStateEnum;
use App\Actions\Comms\Email\SendNewOrderEmailToCustomer;
use App\Actions\Comms\Email\SendNewOrderEmailToSubscribers;
use App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateDeliveryNoteItemsSalesType;
use App\Actions\Dispatching\DeliveryNote\ReusePicksFromCancelledDeliveryNote;
use App\Actions\Dispatching\CrossDispatch\ChooseWarehouseForOrder;
use App\Actions\Dispatching\CrossDispatch\RaiseCrossDispatchDeliveryNote;
use App\Actions\Dispatching\CrossDispatch\ResolveCrossDispatch;
use App\Actions\Dispatching\CrossDispatch\RouteOrderToOtherWarehouse;
use App\Actions\Dispatching\CrossDispatch\RouteWholesaleOrderToOtherWarehouse;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\SyncDeliveryNotePackagingItem;
use App\Actions\Dispatching\FulfilmentGate\GetGateCoverage;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Ordering\Order\AssignDefaultPackagingToOrderWithoutPackaging;
use App\Actions\Ordering\Order\HasOrderHydrators;
use App\Actions\Ordering\Order\UpdateOrder;
use App\Actions\Ordering\Order\UpdateOrderIsShippingTBC;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderToBePaidByEnum;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\SalesChannel\SalesChannelTypeEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Enums\Ordering\Transaction\TransactionStatusEnum;
use App\Models\Catalogue\Product;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use App\Models\Catalogue\Shop;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use Throwable;

class SendOrderToWarehouse extends OrgAction
{
    use WithActionUpdate;
    use HasOrderHydrators;
    use WithOrderingEditAuthorisation;


    private Order $order;

    /** Fixed and never translated, so the notes are found and removed whatever language wrote them */
    public const string HELD_MARKER = '⚠️ Order held:';

    public const string SENT_WITHOUT_AN_ADDRESS_MARKER = 'Sent without an address on purpose';

    public const string SENT_DESPITE_HOLD_MARKER = 'Sent to the warehouse despite the hold';

    public const string TO_FILL_MARKER = 'Bottles still being filled by production:';

    /** INI-485. Where in the order data a hold for another warehouse keeps its reason */
    public const string OTHER_WAREHOUSE_HOLD = 'other_warehouse_hold';

    /** Set from the "Send anyway" button of the held bar: staff take responsibility for the missing bottles or SKOs (HELP-4969) */
    private bool $despiteHold = false;

    private bool $releaseFromGate = false;

    /** Staff pressed a send to warehouse button: that is the office approval of a held export order (HELP-4961) */
    private bool $officeRelease = false;

    /** Set from the "send it anyway" button: the customer could not be reached for an address */
    private bool $withoutAnAddress = false;

    /** INI-484. The company whose warehouse gets the note when it is not the one the order was placed in; only RaiseCrossDispatchDeliveryNote sets it */
    private ?Organisation $dispatcher = null;

    /** INI-484. Staff moved an order that already had a note: it goes where they said and its customer is not told twice; only MoveOrderToWarehouse sets it */
    private bool $moved = false;


    /**
     * A customer can pay and submit before anyone notices the address is empty, and the payment must never
     * be refused at that point (HELP-3102). The order is held in submitted instead, so nothing is picked and
     * no invoice prints a "0" street, until CS gets the address from the customer.
     */
    private function missingAddress(Order $order): bool
    {
        /** A decision to send it without an address survives the fulfilment gate and any later retry */
        if ($this->withoutAnAddress || str_contains((string)$order->private_warehouse_note, self::SENT_WITHOUT_AN_ADDRESS_MARKER)) {
            return false;
        }

        if (!$order->isMissingARequiredAddress()) {
            return false;
        }

        /** Replaces any earlier held warning instead of stacking a second one */
        $note = collect([
            self::withoutHeldNote($order->private_warehouse_note),
            self::HELD_MARKER.' '.__('the :address is missing, ask the customer for it before picking', ['address' => $order->missingRequiredAddress()]),
        ])->filter()->implode(' — ');

        if ($note !== $order->private_warehouse_note) {
            $this->update($order, ['private_warehouse_note' => $note]);
        }

        return true;
    }

    /**
     * A product sold before its SKOs were set gives the picker a delivery note with no lines, and the order
     * is dispatched without moving stock (HELP-4418). Held in submitted until the composition is fixed.
     */
    private function missingComposition(Order $order): bool
    {
        if ($this->sentDespiteHold($order)) {
            return false;
        }

        $productCodes = $this->productCodesWithoutSkos($order);

        if ($productCodes->isEmpty()) {
            return false;
        }

        $note = collect([
            self::withoutHeldNote($order->private_warehouse_note),
            self::HELD_MARKER.' '.__(':products have no SKOs, fix the product composition before sending it to the warehouse', ['products' => $productCodes->implode(', ')]),
        ])->filter()->implode(' — ');

        if ($note !== $order->private_warehouse_note) {
            $this->update($order, ['private_warehouse_note' => $note]);
        }

        return true;
    }

    /**
     * HELP-5224. An order to a zone whose shipping is to be confirmed was paid without its shipping and went straight to the
     * warehouse: it was picked and packed before customer services quoted the shipping, and customers who never paid it
     * left a packed order behind. In shops that switch it on, it waits in submitted until the agreed shipping is entered and paid; the payment
     * sends it (PayOrder). Staff pressing a send button take the payment part on themselves (payment terms, unpaid release).
     */
    private function awaitingShipping(Order $order): bool
    {
        if ($this->dispatcher || $this->moved || $this->sentDespiteHold($order)) {
            return false;
        }

        $reason = $this->shippingHoldReason($order, ignorePayment: $this->officeRelease);
        if (!$reason) {
            return false;
        }

        $note = collect([
            self::withoutHeldNote($order->private_warehouse_note),
            self::HELD_MARKER.' '.$reason,
        ])->filter()->implode(' — ');

        if ($note !== $order->private_warehouse_note) {
            $this->update($order, ['private_warehouse_note' => $note]);
        }

        return true;
    }

    /** Why a to be confirmed shipping keeps the order from the warehouse, null when it does not */
    public function shippingHoldReason(Order $order, bool $ignorePayment = false): ?string
    {
        if (!self::holdsUntilShippingPaid($order->shop) || !UpdateOrderIsShippingTBC::make()->getIsShippingTBC($order)) {
            return null;
        }

        if ($order->shipping_tbc_amount === null) {
            return __('shipping to be confirmed, quote it to the customer and enter it before picking');
        }

        if ($ignorePayment || $order->to_be_paid_by == OrderToBePaidByEnum::CASH_ON_DELIVERY || $order->pay_status == OrderPayStatusEnum::PAID) {
            return null;
        }

        return __('waiting for the customer to pay the shipping');
    }

    /** Bottles filled to order hold the whole order until the artisan has filled them; FillToOrder::release sends it (HELP-4556) */
    private function waitingForFilling(Order $order): bool
    {
        if ($this->sentDespiteHold($order)) {
            return false;
        }

        if (StoreToProduceItemsFromOrder::make()->handle($order, fillsOnly: true)) {
            DB::afterCommit(fn () => rescue(fn () => AssignToProduceLinesAutomatically::run($order)));
        }

        $lines = FillToOrder::make()->pendingLines($order);
        if ($lines->isEmpty() || self::sendsBeforeFilled($order->shop)) {
            $toFill = $lines->isEmpty() ? null : self::TO_FILL_MARKER.' '.$lines->map(fn ($line) => $line->transaction->model->code)->unique()->implode(', ');
            $note   = collect(explode(' — ', (string)self::withoutHeldNote($order->private_warehouse_note)))
                ->reject(fn (string $part) => str_starts_with($part, self::TO_FILL_MARKER))
                ->push($toFill)->filter()->implode(' — ');
            if (($note ?: null) !== $order->private_warehouse_note && ($lines->isNotEmpty() || str_contains((string)$order->private_warehouse_note, self::TO_FILL_MARKER))) {
                $this->update($order, ['private_warehouse_note' => $note ?: null]);
            }

            return false;
        }

        $note = collect([
            self::withoutHeldNote($order->private_warehouse_note),
            self::HELD_MARKER.' '.__('waiting for filling: :products', ['products' => $lines->map(fn ($line) => $line->transaction->model->code)->unique()->implode(', ')]),
        ])->filter()->implode(' — ');

        if ($note !== $order->private_warehouse_note) {
            $this->update($order, ['private_warehouse_note' => $note]);
        }

        return true;
    }

    /**
     * HELP-4961. Export orders from new customers that fail the office checks used to be picked and then cancelled.
     * A first order of a customer to the countries in the organisation settings, or any order staff marked
     * "Do not pick", waits in submitted; the office releases it with "Send to warehouse".
     */
    private function awaitingOfficeApproval(Order $order): bool
    {
        $reason = $this->officeHoldReason($order);
        if (!$reason) {
            return false;
        }

        $note = collect([
            self::withoutHeldNote($order->private_warehouse_note),
            self::HELD_MARKER.' '.$reason,
        ])->filter()->implode(' — ');

        if ($note !== $order->private_warehouse_note) {
            $this->update($order, ['private_warehouse_note' => $note]);
        }

        return true;
    }

    /** Why the order waits for the office before the warehouse, also read live by the order page; null when it does not */
    public function officeHoldReason(Order $order): ?string
    {
        if (!$this->dispatcher && Arr::get($order->data, 'do_not_pick')) {
            return __('do not pick, the office must check it and send it to the warehouse');
        }

        $countryCode = $this->officeApprovalCountry($order);
        if (!$countryCode || Arr::get($order->data, 'office_released_country') === $countryCode) {
            return null;
        }

        return Arr::get($order->organisation->settings, 'order_release.new_customers_only', true)
            ? __('new customer, export to :country, the office must check it and send it to the warehouse', ['country' => $countryCode])
            : __('export to :country, the office must check it and send it to the warehouse', ['country' => $countryCode]);
    }

    /** The delivery country when the organisation makes new customers' orders to it wait for the office, otherwise null */
    private function officeApprovalCountry(Order $order): ?string
    {
        if ($this->dispatcher || $this->releaseFromGate || $order->collection_address_id) {
            return null;
        }

        if ($order->shop->type === ShopTypeEnum::DROPSHIPPING && Arr::get($order->organisation->settings, 'order_release.exclude_dropshipping', false)) {
            return null;
        }

        $countryCodes = Arr::get($order->organisation->settings, 'order_release.hold_countries') ?: [];
        $countryCode  = $order->deliveryAddress?->country_code;
        if (!$countryCodes || !$countryCode || in_array($countryCode, $countryCodes, true) === (bool)Arr::get($order->organisation->settings, 'order_release.except_countries', false)) {
            return null;
        }

        $newCustomersOnly = (bool)Arr::get($order->organisation->settings, 'order_release.new_customers_only', true);

        return !$newCustomersOnly || $this->isNewCustomer($order) ? $countryCode : null;
    }

    /** No earlier order of the customer was invoiced or dispatched: regular customers and partners go straight to the warehouse */
    private function isNewCustomer(Order $order): bool
    {
        return $order->customer->invoices()->where('type', InvoiceTypeEnum::INVOICE)->whereNull('deleted_at')->doesntExist()
            && $order->customer->orders()
                ->whereKeyNot($order->id)
                ->whereIn('state', [OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED])
                ->doesntExist();
    }

    /** Recorded before any other hold, so an order the office released is not held for it again once filling or an address clears; a new delivery country needs a new release */
    private function recordOfficeRelease(Order $order): void
    {
        if ($this->officeRelease && Arr::get($order->data, 'do_not_pick')) {
            $this->update($order, ['data' => array_merge($order->data ?? [], ['do_not_pick' => false])]);
        }

        $countryCode = $this->officeApprovalCountry($order);
        if (!$this->officeRelease || !$countryCode || Arr::get($order->data, 'office_released_country') === $countryCode) {
            return;
        }

        $this->update($order, ['data' => array_merge($order->data ?? [], [
            'office_released_country' => $countryCode,
            'office_released_at'      => now()->toIso8601String(),
        ])]);
    }

    /** HELP-5224: off by default, so shops that quote the shipping on the packed weight keep picking first; a shop switches it on to quote and be paid before picking */
    public static function holdsUntilShippingPaid(Shop $shop): bool
    {
        return (bool)Arr::get($shop->settings, 'orders.hold_until_shipping_paid', false);
    }

    /** HELP-4985: on by default, so an order goes to the warehouse while production fills its bottles; a shop can switch it off to hold the order until filled */
    public static function sendsBeforeFilled(Shop $shop): bool
    {
        return (bool)Arr::get($shop->settings, 'orders.send_before_filled', true);
    }

    /**
     * INI-486. Keeps on the order the warehouse the shop's rules choose and, in automatic mode, raises the note there.
     * Whatever goes wrong, the order goes on as today and never breaks the payment that sent it here. False: it goes on;
     * null: another send took the order meanwhile.
     */
    private function routeByWarehouseRules(Order $order): DeliveryNote|null|false
    {
        rescue(fn () => DB::transaction(fn () => ChooseWarehouseForOrder::forget($order)));

        if ($order->shop->warehouseRouterMode() === Shop::WAREHOUSE_ROUTER_OFF) {
            return false;
        }

        $choice = rescue(fn () => DB::transaction(function () use ($order) {
            $choice = ChooseWarehouseForOrder::run($order);
            if ($choice) {
                ChooseWarehouseForOrder::record($order, $choice);
            }

            return $choice;
        }));

        if (!$choice || $choice['mode'] !== Shop::WAREHOUSE_ROUTER_AUTOMATIC || $choice['chosen'] === $choice['home']) {
            return false;
        }

        try {
            $deliveryNote = RaiseCrossDispatchDeliveryNote::run($order, Organisation::findOrFail($choice['chosen']));
            $order->refresh();

            return $deliveryNote;
        } catch (Throwable $exception) {
            if (!$exception instanceof ValidationException) {
                report($exception);
            }
        }

        $order->refresh();
        if ($order->state !== OrderStateEnum::SUBMITTED || $order->deliveryNotes()->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)->exists()) {
            return null;
        }

        rescue(fn () => DB::transaction(fn () => ChooseWarehouseForOrder::record($order, $choice + ['failed' => true])));

        return false;
    }

    /**
     * INI-485 D1/D4. Raises the note in the other warehouse that can ship the order whole, or holds the order for staff
     * with the reason. A refusal, or anything else going wrong, holds the order instead of reaching the payment that
     * sent it here. False: the order goes home as today.
     */
    private function routeToOtherWarehouse(Order $order): DeliveryNote|null|false
    {
        $route = rescue(fn () => DB::transaction(fn () => RouteOrderToOtherWarehouse::run($order)));
        if (!$route) {
            return false;
        }

        if (isset($route['dispatcher'])) {
            try {
                return RaiseCrossDispatchDeliveryNote::run($order, $route['dispatcher']);
            } catch (Throwable $exception) {
                if (!$exception instanceof ValidationException) {
                    report($exception);
                }
                $route = ['hold' => __(':warehouse could not take it, send it there or home: :reason', [
                    'warehouse' => $route['dispatcher']->name,
                    'reason'    => $exception instanceof ValidationException ? Arr::first(Arr::flatten($exception->errors())) : __('an error, the team has been notified'),
                ])];
            }
        }

        $order->refresh();
        if ($order->state !== OrderStateEnum::SUBMITTED || $order->deliveryNotes()->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)->exists()) {
            return null;
        }

        $note = collect([self::withoutHeldNote($order->private_warehouse_note), self::HELD_MARKER.' '.$route['hold']])->filter()->implode(' — ');
        $this->update($order, ['private_warehouse_note' => $note, 'data' => [self::OTHER_WAREHOUSE_HOLD => $route['hold']]], $order->data === null ? [] : ['data']);

        return null;
    }

    /** Takes the hold for another warehouse off the order, leaving the rest of its data as it is now in the database */
    public static function forgetOtherWarehouseHold(Order $order): void
    {
        if (!Arr::has($order->data ?? [], self::OTHER_WAREHOUSE_HOLD)) {
            return;
        }

        Order::whereKey($order->id)->update(['data' => DB::raw("coalesce(data, '{}'::jsonb) - '".self::OTHER_WAREHOUSE_HOLD."'")]);
        $order->setRawAttributes(array_merge($order->getAttributes(), ['data' => DB::table('orders')->where('id', $order->id)->value('data')]), true);
    }

    private function sentDespiteHold(Order $order): bool
    {
        return $this->despiteHold || str_contains((string)$order->private_warehouse_note, self::SENT_DESPITE_HOLD_MARKER);
    }

    /** @return Collection<int, string> */
    private function productCodesWithoutSkos(Order $order): Collection
    {
        return Product::whereIn('id', $order->transactions()->where('model_type', 'Product')->select('model_id'))
            ->whereDoesntHave('orgStocks')
            ->pluck('code');
    }

    /** Read live for the order page, in the reader's language: the holds only the bottles being filled, a fixed product composition or another warehouse can clear */
    public function blockedReason(Order $order): ?string
    {
        if ($order->state != OrderStateEnum::SUBMITTED || $this->sentDespiteHold($order)) {
            return null;
        }

        $productCodes = $this->productCodesWithoutSkos($order);
        if ($productCodes->isNotEmpty()) {
            return __(':products have no SKOs, fix the product composition before sending it to the warehouse', ['products' => $productCodes->implode(', ')]);
        }

        if ($shippingHold = $this->shippingHoldReason($order)) {
            return $shippingHold;
        }

        $lines = FillToOrder::make()->pendingLines($order);
        if ($lines->isNotEmpty() && !self::sendsBeforeFilled($order->shop)) {
            return __('waiting for filling: :products', ['products' => $lines->map(fn ($line) => $line->transaction->model->code)->unique()->implode(', ')]);
        }

        if (!Arr::has($order->data ?? [], self::OTHER_WAREHOUSE_HOLD)) {
            return null;
        }

        return Arr::get(RouteOrderToOtherWarehouse::run($order), 'hold') ?? Arr::get($order->data, self::OTHER_WAREHOUSE_HOLD);
    }

    /** Why the order is held, read from its warehouse note: "waiting for filling: FOKG-160-10ml" */
    public static function heldReason(?string $note): ?string
    {
        if (!preg_match('/'.preg_quote(self::HELD_MARKER, '/').'\s*(.*?)(?=\s—\s|\R|$)/u', (string)$note, $match)) {
            return null;
        }

        return trim($match[1]) ?: null;
    }

    /** The note without the held warning, keeping whatever staff wrote around it */
    public static function withoutHeldNote(?string $note): ?string
    {
        $cleaned = preg_replace('/'.preg_quote(self::HELD_MARKER, '/').'.*?(?=\s—\s|\R|$)/u', '', (string)$note);
        $cleaned = preg_replace('/(\s*—\s*){2,}/u', ' — ', $cleaned);
        $cleaned = trim(preg_replace('/^[\s—]+|[\s—]+$/u', '', $cleaned));

        return $cleaned === '' ? null : $cleaned;
    }

    /**
     * @throws \Throwable
     */
    public function handle(Order $order, array $modelData): ?DeliveryNote
    {
        /** A pre-order waits for its goods and its balance; ReleasePreOrder sends it (HELP-3432) */
        if ($order->preOrder && in_array($order->preOrder->state, PreOrderStateEnum::open())) {
            if (!$this->asAction) {
                throw ValidationException::withMessages([
                    'order' => __('This pre-order is waiting for its goods or its balance. Release it from the pre-order panel.'),
                ]);
            }

            return null;
        }

        data_set($modelData, 'state', OrderStateEnum::IN_WAREHOUSE);

        if ($this->releaseFromGate && $order->at_gate_at) {
            $this->update($order, ['at_gate_at' => null]);
        }
        $date = now();


        $warehouseId = Arr::pull($modelData, 'warehouse_id');
        data_forget($modelData, 'warehouse_id');

        if ($order->state == OrderStateEnum::SUBMITTED || $order->in_warehouse_at == null) {
            data_set($modelData, 'in_warehouse_at', $date);
        }

        if (!$order->transactions()->where('model_type', 'Product')->exists()
            && $order->transactions()->where('model_type', 'Service')->exists()) {
            if ($order->customer) {
                $modelData['email']        = $order->customer->email;
                $modelData['phone']        = $order->customer->phone;
                $modelData['contact_name'] = $order->customer->contact_name;
                $modelData['company_name'] = $order->customer->company_name;
            }
            UpdateOrder::make()->action($order, $modelData);

            FinaliseOrder::make()->action($order, true);
            DispatchOrder::make()->action($order, null);

            if (in_array($order->salesChannel?->type, [
                SalesChannelTypeEnum::PHONE,
                SalesChannelTypeEnum::SHOWROOM,
                SalesChannelTypeEnum::EMAIL,
                SalesChannelTypeEnum::OTHER
            ])) {
                SendNewOrderEmailToSubscribers::dispatch($order->id);
                SendNewOrderEmailToCustomer::dispatch($order->id);
                SendCustomerNotificationWhatsapp::dispatch($order->customer, OutboxCodeEnum::ORDER_CONFIRMATION, $order);
            }

            return null;
        }


        $this->recordOfficeRelease($order);

        if ($this->missingAddress($order) || $this->missingComposition($order) || $this->awaitingShipping($order) || $this->waitingForFilling($order) || $this->awaitingOfficeApproval($order)) {
            return null;
        }

        if (!$this->dispatcher && !$this->moved && !$this->releaseFromGate && !$this->sentDespiteHold($order)) {
            $routed = $this->routeByWarehouseRules($order);
            if ($routed !== false) {
                return $routed;
            }
        }

        if (!$this->dispatcher && !$this->moved && !$this->releaseFromGate && !$this->sentDespiteHold($order)
            && (Arr::get($order->shop->settings, 'stock_from_other_warehouses') || Arr::has($order->data ?? [], self::OTHER_WAREHOUSE_HOLD))) {
            $routed = $this->routeToOtherWarehouse($order);
            if ($routed !== false) {
                return $routed;
            }
        }

        $wholesaleRoute = !$this->dispatcher && !$this->moved && !$this->sentDespiteHold($order) ? $this->routeWholesaleOrder($order) : null;
        if ($wholesaleRoute instanceof DeliveryNote || $wholesaleRoute === false) {
            return $wholesaleRoute ?: null;
        }

        /** Released: the warning goes, so it is not copied onto the delivery note the picker reads */
        if (str_contains((string)$order->private_warehouse_note, self::HELD_MARKER)) {
            $this->update($order, ['private_warehouse_note' => self::withoutHeldNote($order->private_warehouse_note)]);
        }
        self::forgetOtherWarehouseHold($order);

        if (!$this->dispatcher
            && !$this->releaseFromGate
            && $order->organisation->hasFulfilmentGate()
            && !GetGateCoverage::make()->isFullyCoverable($order)
        ) {
            if (!$order->at_gate_at) {
                $this->update($order, ['at_gate_at' => $date]);
            }

            return null;
        }

        $deliveryNoteData = [
            'delivery_address'          => $order->deliveryAddress,
            'date'                      => $date,
            'reference'                 => $this->deliveryNoteReference($order),
            'state'                     => DeliveryNoteStateEnum::UNASSIGNED,
            'submitted_at'              => now(),
            'warehouse_id'              => $warehouseId,
            'customer_client_id'        => $order->customer_client_id,
            'customer_sales_channel_id' => $order->customer_sales_channel_id,
            'platform_id'               => $order->platform_id,
            'email'                     => $this->getEmail($order),
            'phone'                     => $this->getPhone($order),
            'company_name'              => $this->getCompanyName($order),
            'contact_name'              => $this->getContactName($order),
            'shipping_zone_schema_id'   => $order->shipping_zone_schema_id,
            'shipping_zone_id'          => $order->shipping_zone_id,
            'is_shipping_by_external'   => $order->is_shipping_by_external,
            'private_warehouse_note'    => $order->private_warehouse_note

        ];

        $deliveryNote = DB::transaction(function () use ($order, $deliveryNoteData, $date) {
            if ($this->alreadyInOtherWarehouse($order)) {
                return null;
            }

            /** @var Transaction $transactions */
            $transactions = $order->transactions()->whereIn('state', [TransactionStateEnum::CREATING, TransactionStateEnum::SUBMITTED])->get();
            foreach ($transactions as $transaction) {
                $transactionData = [
                    'state'           => TransactionStateEnum::IN_WAREHOUSE,
                    'status'          => TransactionStatusEnum::PROCESSING,
                    'in_warehouse_at' => now()
                ];
                if ($transaction->in_warehouse_at == null) {
                    data_set($transactionData, 'in_warehouse_at', $date);
                }
                $transaction->update($transactionData);
            }

            $deliveryNote = StoreDeliveryNote::make()->action($order, $deliveryNoteData, dispatcher: $this->dispatcher);

            $transactions = $order->transactions()->where('model_type', 'Product')->get();


            /** @var Transaction $transaction */
            foreach ($transactions as $transaction) {
                $product = Product::find($transaction->model_id);


                foreach (ResolveCrossDispatch::make()->orgStocksForDeliveryNote($deliveryNote, $product->orgStocks) as $orgStock) {
                    $quantity             = DeliveryNoteItem::requiredQuantity((float) $orgStock->pivot->quantity, (float) $transaction->quantity_ordered + (float) $transaction->quantity_bonus);
                    $deliveryNoteItemData = [
                        'org_stock_id'               => $orgStock->id,
                        'transaction_id'             => $transaction->id,
                        'quantity_required'          => $quantity,
                        'original_quantity_required' => $quantity,
                    ];

                    StoreDeliveryNoteItem::make()->action($deliveryNote, $deliveryNoteItemData);
                }
            }

            SyncDeliveryNotePackagingItem::run($deliveryNote);

            return $deliveryNote;
        });

        if (!$deliveryNote) {
            return null;
        }

        DeliveryNoteHydrateDeliveryNoteItemsSalesType::run($deliveryNote);

        ReusePicksFromCancelledDeliveryNote::make()->action($order, $deliveryNote);

        /** Orderchamp and Zentrada orders are billed to the marketplace and delivered to the buyer named on the order */
        if ($order->customer && !$order->isFromOrderchamp() && !$order->isFromZentrada()) {
            $modelData['email']        = $order->customer->email;
            $modelData['phone']        = $order->customer->phone;
            $modelData['contact_name'] = $order->customer->contact_name;
            $modelData['company_name'] = $order->customer->company_name;
        }
        UpdateOrder::make()->action($order, $modelData);

        if (AssignDefaultPackagingToOrderWithoutPackaging::run($order)) {
            $deliveryNote->refresh();
        }

        if (!$this->moved && in_array($order->salesChannel?->type, [
            SalesChannelTypeEnum::PHONE,
            SalesChannelTypeEnum::SHOWROOM,
            SalesChannelTypeEnum::EMAIL,
            SalesChannelTypeEnum::OTHER
        ])) {
            $sendConfirmations = function () use ($order) {
                SendNewOrderEmailToSubscribers::dispatch($order->id);
                SendNewOrderEmailToCustomer::dispatch($order->id);
                SendCustomerNotificationWhatsapp::dispatch($order->customer, OutboxCodeEnum::ORDER_CONFIRMATION, $order);
            };
            /** INI-484. A cross dispatch is raised inside a transaction that can still refuse it, so nothing is sent before it commits */
            $this->dispatcher ? DB::afterCommit($sendConfirmations) : $sendConfirmations();
        }

        if ($wholesaleRoute) {
            RouteWholesaleOrderToOtherWarehouse::make()->sendShortLines($order, $wholesaleRoute);
        }

        return $deliveryNote;
    }

    /**
     * HELP-5173. A wholesale order goes whole to a sister company's warehouse when that is the one parcel that ships it,
     * or comes back with the lines to send from there once its home note is raised. Anything going wrong leaves it to
     * home as today and never reaches the payment that sent it here. A note: sent there; false: another send took the
     * order meanwhile; an array: the lines to send on; null: home as today.
     *
     * @return DeliveryNote|false|array{lines: array<int, int>, from: Organisation}|null
     */
    private function routeWholesaleOrder(Order $order): DeliveryNote|false|array|null
    {
        $route = rescue(fn () => DB::transaction(fn () => RouteWholesaleOrderToOtherWarehouse::run($order)));
        if ($route && array_key_exists('shadow', $route)) {
            rescue(fn () => DB::transaction(fn () => RouteWholesaleOrderToOtherWarehouse::make()->recordShadow($order, $route)));

            return null;
        }
        if (!isset($route['whole'])) {
            return $route;
        }

        try {
            $deliveryNote = RaiseCrossDispatchDeliveryNote::run($order, $route['whole']);
            if ($order->refresh()->at_gate_at) {
                $this->update($order, ['at_gate_at' => null]);
            }

            return $deliveryNote;
        } catch (Throwable $exception) {
            if (!$exception instanceof ValidationException) {
                report($exception);
            }
        }

        $order->refresh();

        return $order->state !== OrderStateEnum::SUBMITTED || $order->deliveryNotes()->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)->exists() ? false : null;
    }

    /**
     * A delivery note takes its order's reference, which is unique only in its shop, while delivery note references are
     * unique in the company. Two shops of one company numbering orders alike (UA and BG both count 000001 up) then clash:
     * UA 000081 was paid and could not reach the warehouse because BG already had a note 000081. When another shop holds
     * the reference, the note carries the shop code in front (UA-000081) and the picker still reads the order number.
     */
    private function deliveryNoteReference(Order $order): string
    {
        $clashes = DeliveryNote::where('organisation_id', ($this->dispatcher ?? $order->organisation)->id)
            ->where('shop_id', '!=', $order->shop_id)
            ->whereRaw('lower(reference) = lower(?)', [$order->reference])
            ->exists();

        return $clashes ? Str::upper($order->shop->code).'-'.$order->reference : $order->reference;
    }

    /**
     * INI-484. A home send that raced a send to another company's warehouse would raise a second note, since references
     * are only unique per company. Under the order's lock it sees the other note and leaves the order there.
     */
    private function alreadyInOtherWarehouse(Order $order): bool
    {
        if ($this->dispatcher || !ResolveCrossDispatch::shopTypeTakesPart($order->shop->type)) {
            return false;
        }

        Order::whereKey($order->id)->lockForUpdate()->value('id');

        return $order->deliveryNotes()
            ->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)
            ->where('delivery_notes.type', DeliveryNoteTypeEnum::ORDER)
            ->where('delivery_notes.organisation_id', '!=', $order->organisation_id)
            ->exists();
    }

    public function getEmail(Order $order): ?string
    {
        $email = '';
        if ($order->shop->type == ShopTypeEnum::DROPSHIPPING) {
            if ($order->customerClient) {
                $email = $order->customerClient->email;
            }
        } else {
            $email = $order->customer->email;
        }

        return $email;
    }

    public function getPhone(Order $order): ?string
    {
        $phone = '';
        if ($order->shop->type == ShopTypeEnum::DROPSHIPPING) {
            if ($order->customerClient) {
                $phone = $order->customerClient->phone;
            }
        } else {
            $phone = ($order->isFromOrderchamp() || $order->isFromZentrada()) && $order->phone ? $order->phone : $order->customer->phone;
        }

        return $phone;
    }

    public function getCompanyName(Order $order): ?string
    {
        $companyName = '';
        if ($order->shop->type == ShopTypeEnum::DROPSHIPPING) {
            if ($order->customerClient) {
                $companyName = $order->customerClient->company_name;
            }
        } else {
            $companyName = $order->company_name ?? $order->customer->company_name;
        }

        return $companyName;
    }

    public function getContactName(Order $order): ?string
    {
        $contactName = '';
        if ($order->shop->type == ShopTypeEnum::DROPSHIPPING) {
            if ($order->customerClient) {
                $contactName = $order->customerClient->contact_name;
            }
        } else {
            $contactName = $order->contact_name ?? $order->customer->contact_name;
        }

        return Str::substr($contactName, 0, 40);
    }


    public function rules(): array
    {
        return [
            'warehouse_id' => [
                'required',
                Rule::exists('warehouses', 'id')
                    ->where('organisation_id', ($this->dispatcher ?? $this->organisation)->id),
            ],
            'without_an_address' => ['sometimes', 'boolean'],
            'despite_hold'       => ['sometimes', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        if (!$this->has('warehouse_id')) {
            /** @var Warehouse $warehouse */
            $warehouse = ($this->dispatcher ?? $this->shop->organisation)->warehouses()->first();
            if ($warehouse) {
                $this->set('warehouse_id', $warehouse->id);
            }
        }
    }

    public function afterValidator(Validator $validator): void
    {
        if ($this->order->state == OrderStateEnum::CREATING) {
            $validator->errors()->add('state', __('Only submitted orders can be send to warehouse'));
        } elseif ($this->order->state == OrderStateEnum::SUBMITTED && !$this->order->transactions->count()) {
            $validator->errors()->add('state', __('Order dont have any transactions to be send to warehouse'));
        } elseif ($this->order->state == OrderStateEnum::IN_WAREHOUSE || $this->order->state == OrderStateEnum::HANDLING || $this->order->state == OrderStateEnum::PACKED) {
            $validator->errors()->add('state', __('Order already in warehouse'));
        } elseif ($this->order->state == OrderStateEnum::FINALISED) {
            $validator->errors()->add('state', __('Order is already finalised'));
        } elseif ($this->order->state == OrderStateEnum::DISPATCHED) {
            $validator->errors()->add('state', __('Order is already dispatched'));
        } elseif ($this->order->state == OrderStateEnum::CANCELLED) {
            $validator->errors()->add('state', __('Order has been cancelled'));
        }
    }

    /**
     * @throws \Throwable
     */
    public function action(Order $order, array $modelData, bool $releaseFromGate = false, bool $withoutAnAddress = false, ?Organisation $dispatcher = null, bool $officeRelease = false, bool $moved = false): ?DeliveryNote
    {
        $this->dispatcher       = $dispatcher?->id === $order->organisation_id ? null : $dispatcher;
        if ($this->dispatcher) {
            ResolveCrossDispatch::ensureDirectionEnabled($order->organisation_id, $this->dispatcher->id);
        }
        $this->asAction         = true;
        $this->releaseFromGate  = $releaseFromGate;
        $this->withoutAnAddress = $withoutAnAddress;
        $this->officeRelease    = $officeRelease;
        $this->moved            = $moved;
        $this->order            = $order;
        $this->initialisationFromShop($order->shop, $modelData);

        return $this->handle($order, $this->validatedData);
    }

    /**
     * @throws \Throwable
     */
    public function asController(Order $order, ActionRequest $request): ?DeliveryNote
    {
        $this->order         = $order;
        $this->officeRelease = true;
        $this->initialisationFromShop($order->shop, $request);

        if (Arr::has($order->data ?? [], self::OTHER_WAREHOUSE_HOLD)) {
            return DB::transaction(function () use ($order, $request) {
                $lockedOrder = RouteOrderToOtherWarehouse::lockStillHeld($order);

                return $lockedOrder ? $this->sendFromController($lockedOrder, $request) : null;
            });
        }

        return $this->sendFromController($order, $request);
    }

    /**
     * @throws \Throwable
     */
    private function sendFromController(Order $order, ActionRequest $request): ?DeliveryNote
    {
        $this->withoutAnAddress = (bool)Arr::pull($this->validatedData, 'without_an_address', false);
        $despiteHold            = (bool)Arr::pull($this->validatedData, 'despite_hold', false);

        if ($despiteHold && $blockedReason = $this->blockedReason($order)) {
            $this->update($order, [
                'private_warehouse_note' => collect([
                    self::withoutHeldNote($order->private_warehouse_note),
                    self::SENT_DESPITE_HOLD_MARKER.' ('.$blockedReason.') '.__('by :user', ['user' => $request->user()->contact_name ?: $request->user()->username]),
                ])->filter()->implode(' — ')
            ]);
        }
        $this->despiteHold = $despiteHold;

        /** Otherwise the ordinary button quietly does nothing and the order sits there (HELP-3102) */
        if (!$this->withoutAnAddress && $order->isMissingARequiredAddress()) {
            $request->session()->flash('notification', [
                'status'      => 'error',
                'title'       => __('This order has no :address', ['address' => $order->missingRequiredAddress()]),
                'description' => __('Add an address to the order or to the customer, or use "Send anyway, no address".'),
            ]);

            return null;
        }

        if ($this->withoutAnAddress && !str_contains((string)$order->private_warehouse_note, self::SENT_WITHOUT_AN_ADDRESS_MARKER)) {
            $this->update($order, [
                'private_warehouse_note' => collect([
                    self::withoutHeldNote($order->private_warehouse_note),
                    self::SENT_WITHOUT_AN_ADDRESS_MARKER.', '.__('the customer could not be reached'),
                ])->filter()->implode(' — ')
            ]);
        }

        return $this->handle($order, $this->validatedData);
    }

    /** Inertia needs a page back, otherwise the flashed message is never rendered */
    public function htmlResponse(?DeliveryNote $deliveryNote, ActionRequest $request): RedirectResponse
    {
        return Redirect::back();
    }

    public function getCommandSignature(): string
    {
        return 'order:send-to-warehouse {order}';
    }

    public function getCommandDescription(): string
    {
        return 'Send order to warehouse';
    }

    /**
     * @throws \Throwable
     */
    public function asCommand(Command $command): int
    {
        $order               = Order::where('slug', $command->argument('order'))->firstOrFail();
        $this->officeRelease = true;

        $this->handle($order, [
            'warehouse_id' => $order->organisation->warehouses()->first()->id
        ]);

        return 0;
    }
}
