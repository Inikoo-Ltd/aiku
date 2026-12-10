<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:11 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UpdateState;

use App\Actions\Comms\Email\SendNewOrderEmailToCustomer;
use App\Actions\Comms\Email\SendNewOrderEmailToSubscribers;
use App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateBasket;
use App\Actions\Ordering\Order\GetOrderInsertsWithoutArtwork;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateTrafficSource;
use App\Actions\CRM\Customer\PayOrderWithCustomerBalance;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\Dropshipping\CustomerClient\Hydrators\CustomerClientHydrateBasket;
use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydrateOrders;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\HasOrderHydrators;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateCategoriesData;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateTransactions;
use App\Actions\Ordering\Order\ProcessOrderTrafficSource;
use App\Actions\Ordering\Order\SendOrderPurchaseToGoogleAnalytics;
use App\Actions\Ordering\Order\StampOrderGoogleAdsClick;
use App\Actions\Web\WebsiteConversionEvent\ProcessOrderPurchaseConversionEvent;
use App\Actions\Ordering\Order\SendNewOrderAlert;
use App\Actions\Ordering\Order\UpdateOrderPaymentsStatus;
use App\Actions\Ordering\PreOrder\MoveOrderExcessPaymentToPreOrder;
use App\Actions\Ordering\PreOrder\SplitOrderPreOrders;
use App\Actions\Ordering\Transaction\DeleteTransaction;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Ordering\UpcomingTransaction\UpdateUpcomingTransaction;
use App\Actions\OrgAction;
use App\Actions\Procurement\PartnerShoppingListItem\EnsurePartnerOrderPackedInMatches;
use App\Actions\Production\PartnerShippingList\AssignToProduceLinesAutomatically;
use App\Actions\Production\PartnerShippingList\NotifyProductionShortfall;
use App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithGiftOptOut;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Events\RetinaOrderSubmittedEvent;
use App\Enums\Discounts\Offer\OfferTypeEnum;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Enums\Ordering\Order\OrderToBePaidByEnum;
use App\Enums\Ordering\SalesChannel\SalesChannelTypeEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Enums\Ordering\Transaction\TransactionStatusEnum;
use App\Enums\Ordering\Transaction\UpcomingTransactionStateEnum;
use App\Enums\Ordering\Transaction\UpcomingTransactionTypeEnum;
use App\Actions\Catalogue\Product\Json\GetDiscontinuingProductsInFamily;
use App\Actions\Discounts\Offer\FinishOffer;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Discounts\Offer;
use App\Models\Discounts\OfferAllowance;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\Ordering\UpcomingTransaction;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use Sentry;

class SubmitOrder extends OrgAction
{
    use WithActionUpdate;
    use HasOrderHydrators;
    use WithOrderingEditAuthorisation;
    use WithGiftOptOut;


    private Order $order;

    /**
     * @throws \Throwable
     */
    public function handle(Order $order): Order
    {
        $oldState = $order->state;


        $insertsWithoutArtwork = GetOrderInsertsWithoutArtwork::run($order);

        if ($insertsWithoutArtwork) {
            throw ValidationException::withMessages([
                'inserts' => __('Upload the artwork for :inserts before placing the order.', [
                    'inserts' => implode(', ', $insertsWithoutArtwork),
                ]),
            ]);
        }

        if ($order->isGiftMessageMissing()) {
            throw ValidationException::withMessages([
                'gift_message' => __('Write a gift message or upload a PDF before placing the order.'),
            ]);
        }

        EnsurePartnerOrderPackedInMatches::run($order);

        $modelData = [
            'state'          => OrderStateEnum::SUBMITTED,
            'status'         => OrderStatusEnum::PROCESSING,
            'private_warehouse_note' => collect([$order->private_warehouse_note, $order->customer->warehouse_internal_notes, $order->customer->warehouse_temporary_notes])
                ->filter()
                ->unique()
                ->implode(' — ') ?: null,
            'shipping_notes' => $order->shipping_notes ?: $order->customer->shipping_notes,
        ];

        $date = now();

        if ($order->state == OrderStateEnum::CREATING || $order->submitted_at == null) {
            data_set($modelData, 'submitted_at', $date);
        } else {
            throw ValidationException::withMessages(
                [
                    'order' => [
                        'favourite' => 'Order has been submitted and cannot be submitted again',
                    ]
                ]
            );
        }

        /** A pre-order split off a basket at its submit: gifts and upcoming lines stay with the in-stock order */
        $isSplitPreOrder = (bool)$order->preOrder?->parent_order_id;

        if (!$isSplitPreOrder) {
            $this->processGrGift($order);
            $this->removeGiftsFromOffersNoLongerLive($order);
            $this->processGiftOffers($order);
            $this->processVoucherGiftOffers($order);
            $this->processUpComingTransactions($order);
            $this->recalculateTotalsKeepingPrices($order);
        }

        /**
         * Aiku gives a free unit only on a gift line. A bonus on any other line is an Aurora deal
         * carried over with the basket when it was fetched, with no offer behind it here, and would
         * ship free (HELP-3991).
         */
        $order->transactions()
            ->where('state', TransactionStateEnum::CREATING)
            ->where('model_type', 'Product')
            ->where('is_gift', false)
            ->where('quantity_bonus', '>', 0)
            ->update(['quantity_bonus' => 0]);

        /**
         * A product line at zero quantity with no bonus is nothing to pick: it was zeroed while out
         * of stock, or the customer typed 0. It leaves with the basket rather than reaching the
         * warehouse as an empty pick line.
         */
        $order->transactions()
            ->where('state', TransactionStateEnum::CREATING)
            ->where('model_type', 'Product')
            ->where('quantity_ordered', '<=', 0)
            ->where('quantity_bonus', '<=', 0)
            ->get()
            ->each(fn (Transaction $emptyLine) => DeleteTransaction::make()->action($emptyLine));

        /** The split, the money moved to the pre-order and its submit stand or fall together: a failure must not leave a pre-order basket to be paid again */
        $order = DB::transaction(function () use ($order, $modelData, $date) {
            $splitPreOrder = SplitOrderPreOrders::run($order);
            $order->load('preOrder');

            /**
             * The submitted_* columns freeze each line at the price it was sold at, copied column to
             * column so the stored value is exact by construction. Transaction has no observers or
             * auditing, so the per-line model save added nothing but a query per line. A line with no
             * offer carries offers_data as an empty json array, which the model save never wrote
             * (an empty array is equivalent to the {} default under the array cast), so the snapshot
             * keeps {} for anything that is not a json object, as RepairAuroraSubmittedTransactionSnapshots does.
             */
            $order->transactions()->where('state', TransactionStateEnum::CREATING)->update([
                'state'                       => TransactionStateEnum::SUBMITTED,
                'submitted_at'                => $date,
                'status'                      => TransactionStatusEnum::PROCESSING,
                'submitted_quantity_ordered'  => DB::raw('quantity_ordered'),
                'submitted_gross_amount'      => DB::raw('gross_amount'),
                'submitted_net_amount'        => DB::raw('net_amount'),
                'submitted_discount_factor'   => DB::raw('current_discount_factor'),
                'submitted_offers_data'       => DB::raw("CASE WHEN jsonb_typeof(offers_data::jsonb) = 'object' THEN offers_data::jsonb ELSE '{}'::jsonb END"),
                'has_discount_when_submitted' => DB::raw('current_discount_factor < 1'),
            ]);

            $this->update($order, $modelData);

            /**
             * An order that never reached a payment attempt - no balance to settle and no working saved
             * card - keeps the null pay_status it was created with, and then belongs to neither the
             * submitted paid nor the submitted unpaid queue, so nobody ever chases it (HELP-3116).
             */
            if ($order->pay_status === null) {
                $order = UpdateOrderPaymentsStatus::run($order);
            }

            if ($splitPreOrder?->parent_order_id) {
                MoveOrderExcessPaymentToPreOrder::run($order, $splitPreOrder->order);
                $order = UpdateOrderPaymentsStatus::run($order);
                SubmitOrder::run($splitPreOrder->order->refresh());

                /** Dropshipping pays pre-orders in full upfront, second delivery and pallet estimate included (HELP-3432) */
                if (!$splitPreOrder->is_trade) {
                    PayOrderWithCustomerBalance::make()->handle($splitPreOrder->order->refresh());
                }
            }

            return $order;
        });

        if ($order->customer->warehouse_temporary_notes) {
            UpdateCustomer::make()->action($order->customer, [
                'warehouse_temporary_notes' => null
            ]);
        }

        if ($order->shop->masterShop) {
            $order->shop->masterShop->orderingStats->update(
                [
                    'last_order_submitted_at' => now()
                ]
            );
        }


        if ($order->customer_client_id) {
            CustomerClientHydrateBasket::run($order->customer_client_id);
        } else {
            CustomerHydrateBasket::run($order->customer_id);
        }

        $toProduce            = StoreToProduceItemsFromOrder::make();
        $toProduceLineIds     = collect($toProduce->handle($order))->pluck('id')->all();
        $boughtBulkShortfalls = $toProduce->boughtBulkShortfalls;
        DB::afterCommit(function () use ($order, $toProduceLineIds, $boughtBulkShortfalls) {
            rescue(fn () => AssignToProduceLinesAutomatically::run($order));
            if ($toProduceLineIds || $boughtBulkShortfalls) {
                rescue(fn () => NotifyProductionShortfall::dispatch($order, $toProduceLineIds, $boughtBulkShortfalls));
            }
        });

        $this->orderHydrators($order);
        $this->orderHandlingHydrators($order, $oldState);
        $this->orderHandlingHydrators($order, OrderStateEnum::SUBMITTED);

        if (!in_array($order->salesChannel?->type, [
            SalesChannelTypeEnum::PHONE,
            SalesChannelTypeEnum::SHOWROOM,
            SalesChannelTypeEnum::EMAIL,
            SalesChannelTypeEnum::OTHER
        ])) {
            SendNewOrderEmailToSubscribers::dispatch($order->id);

            /** A channel order we could not charge gets the on-hold notice from payAndSubmitOrder
             * instead: 142 customers were sent a confirmation for an order that then never moved,
             * and a confirmation says the opposite of what they needed to hear (HELP-3116). */
            if ($order->pay_status == OrderPayStatusEnum::PAID || !$order->isPlacedOnAChannel()) {
                SendNewOrderEmailToCustomer::dispatch($order->id);
                SendCustomerNotificationWhatsapp::dispatch($order->customer, OutboxCodeEnum::ORDER_CONFIRMATION, $order);
            }
        }

        if ($order->pay_status == OrderPayStatusEnum::PAID || $order->to_be_paid_by == OrderToBePaidByEnum::CASH_ON_DELIVERY) {
            SendOrderToWarehouse::make()->action($order, []);
        }

        SendNewOrderAlert::run($order->refresh());

        $customerSalesChannel = $order->customerSalesChannel;
        if ($customerSalesChannel) {
            CustomerSalesChannelsHydrateOrders::dispatch($customerSalesChannel);
        }

        CustomerHydrateTrafficSource::dispatch($order->customer_id);
        ProcessOrderTrafficSource::dispatch($order)->delay($this->hydratorsDelay);
        StampOrderGoogleAdsClick::run($order);

        if ($order->ga_client_id) {
            SendOrderPurchaseToGoogleAnalytics::dispatch($order->id)->afterCommit();
        }

        $isWebsiteRequest = request()->hasSession() && request()->input('website');

        ProcessOrderPurchaseConversionEvent::dispatch(
            $order->id,
            $isWebsiteRequest ? request()->session()->getId() : null,
            $isWebsiteRequest ? (request()->header('referer') ?? request()->fullUrl()) : null
        )->afterCommit();

        /** Tells any other browser tab still showing this order's checkout to redirect away,
         * so a stale card widget cannot take a second payment */
        broadcast(new RetinaOrderSubmittedEvent($order->customer_id, $order->id))->toOthers();

        return $order;
    }

    /**
     * The order is priced as the customer saw it at checkout, and a card payment has often been taken
     * for that total already. The free lines added and removed above must not rework the discounts or
     * the shipping: an offer that started seconds before the payment landed took 75.96 off an order
     * already paid in full (HELP-5189). Only the sums are brought up to date.
     */
    public function recalculateTotalsKeepingPrices(Order $order): void
    {
        $order->refresh();
        OrderHydrateCategoriesData::run($order);
        CalculateOrderTotalAmounts::run($order, calculateShipping: false, calculateDiscounts: false);
        OrderHydrateTransactions::dispatch($order);
        $order->refresh();
    }

    public function processUpComingTransactions(Order $order): void
    {
        $upComingTransactions = UpcomingTransaction::where('customer_id', $order->customer_id)
            ->where('state', UpcomingTransactionStateEnum::READY)
            ->with('product.currentHistoricProduct')
            ->get();

        /** @var UpcomingTransaction $upComingTransaction */
        foreach ($upComingTransactions as $upComingTransaction) {
            try {
                /** @var Product $upComingTransactionProduct */
                $upComingTransactionProduct = $upComingTransaction->product;
                $historicAsset              = $upComingTransactionProduct?->currentHistoricProduct;

                if (!$historicAsset || !$this->isUpcomingProductAvailable($upComingTransactionProduct)) {
                    continue;
                }

                $isFollowOn = $upComingTransaction->type === UpcomingTransactionTypeEnum::FOLLOW_ON;

                $transaction = StoreTransaction::make()->action(
                    order: $order,
                    historicAsset: $historicAsset,
                    modelData: [
                        'quantity_ordered' => 0,
                        'quantity_bonus'   => $upComingTransaction->quantity,
                        'is_gift'          => true,
                        'is_follow_on'     => $isFollowOn
                    ],
                    strict: false
                );

                UpdateUpcomingTransaction::run($upComingTransaction, [
                    'order_id'       => $order->id,
                    'transaction_id' => $transaction->id,
                    'state'          => UpcomingTransactionStateEnum::APPLIED
                ]);
            } catch (Exception $e) {
                Sentry::captureException($e);
            }
        }
    }

    /**
     * An exclusive product is stored as not-for-sale to keep it off the public site, yet the
     * customer it belongs to still gets it while there is stock.
     */
    private function isUpcomingProductAvailable(Product $product): bool
    {
        if ($product->status == ProductStatusEnum::NOT_FOR_SALE && $product->isSellableThroughSalesChannels()) {
            return $product->is_on_demand || $product->available_quantity > 0;
        }

        return !in_array($product->status, [ProductStatusEnum::OUT_OF_STOCK, ProductStatusEnum::NOT_FOR_SALE]);
    }

    /**
     * A gift line materialises at submit, but an order sent back to the basket keeps it.
     * If its offer has since ended or been deleted, re-submitting would ship the gift again (HELP-2926).
     */
    public function removeGiftsFromOffersNoLongerLive(Order $order): void
    {
        $deadOfferIds = DB::table('transaction_has_offer_allowances as pivot')
            ->join('offers', 'offers.id', '=', 'pivot.offer_id')
            ->join('transactions', 'transactions.id', '=', 'pivot.transaction_id')
            ->where('transactions.order_id', $order->id)
            ->leftJoin('offer_allowances', 'offer_allowances.id', '=', 'pivot.offer_allowance_id')
            ->where('pivot.is_gift', true)
            ->whereNull('transactions.deleted_at')
            ->whereNull(DB::raw("offer_allowances.data->>'discontinuing_in_family_id'"))
            ->where(function ($query) {
                $query->where('offers.status', false)->orWhereNotNull('offers.deleted_at');
            })
            ->pluck('pivot.transaction_id');

        foreach (Transaction::whereIn('id', $deadOfferIds)->where('is_gift', true)->get() as $transaction) {
            DeleteTransaction::make()->action($transaction, strict: false);
        }
    }

    /**
     * An order sent back to the basket keeps the gift line it got at its first submit;
     * re-submitting must not add a second one.
     */
    public function orderHasGiftFromOffer(Order $order, ?int $offerId): bool
    {
        return DB::table('transaction_has_offer_allowances as pivot')
            ->join('transactions', 'transactions.id', '=', 'pivot.transaction_id')
            ->where('pivot.order_id', $order->id)
            ->where('pivot.offer_id', $offerId)
            ->where('pivot.is_gift', true)
            ->where('transactions.is_gift', true)
            ->whereNull('transactions.deleted_at')
            ->exists();
    }

    public function processGiftOffers(Order $order): Order
    {
        $this->removeSameProductGiftLines($order, strict: false);

        if ($this->isGiftOptedOut($order)) {
            return $order;
        }

        foreach (
            DB::table('offers')
                ->select(['id', 'type', 'trigger_data', 'allowance_signature', 'name', 'trigger_type', 'trigger_id', 'offer_campaign_id'])
                ->where('shop_id', $order->shop_id)
                ->where('type', OfferTypeEnum::GIFT->value)
                ->whereNull('deleted_at')
                ->where('status', true)->get() as $giftOfferData
        ) {
            $triggerData = json_decode($giftOfferData->trigger_data, true);

            if ($giftOfferData->trigger_type == 'Product') {
                $itemQuantity    = (int)Arr::get($triggerData, 'item_quantity', 0);
                $orderedQuantity = DB::table('transactions')
                    ->where('order_id', $order->id)
                    ->where('model_type', 'Product')
                    ->where('model_id', $giftOfferData->trigger_id)
                    ->whereNull('deleted_at')
                    ->sum('quantity_ordered');
                $eligible        = $itemQuantity > 0 && $orderedQuantity >= $itemQuantity;
            } elseif ($giftOfferData->trigger_type == 'ProductCategory') {
                $itemQuantity    = (int)Arr::get($triggerData, 'item_quantity', 0);
                $orderedQuantity = DB::table('transactions')
                    ->join('products', 'products.id', '=', 'transactions.model_id')
                    ->where('transactions.order_id', $order->id)
                    ->where('transactions.model_type', 'Product')
                    ->where('products.family_id', $giftOfferData->trigger_id)
                    ->whereNull('transactions.deleted_at')
                    ->sum('transactions.quantity_ordered');
                $eligible        = $itemQuantity > 0 && $orderedQuantity >= $itemQuantity;
            } else {
                $eligible = $order->gross_amount >= Arr::get($triggerData, 'min_order_amount', 0);
            }

            if (!$eligible || $this->orderHasGiftFromOffer($order, $giftOfferData->id)) {
                continue;
            }

            $allowanceData = DB::table('offer_allowances')->select('data', 'id')->where('status', true)->where('offer_id', $giftOfferData->id)->first();
            if (!$allowanceData) {
                continue;
            }

            $allowanceGiftData = json_decode($allowanceData->data, true);
            $quantity          = (int)Arr::get($allowanceGiftData, 'quantity', 0);
            if ($quantity <= 0) {
                continue;
            }

            $isStockExhausted = false;
            if (Arr::get($allowanceGiftData, 'same_product') && $giftOfferData->trigger_type == 'ProductCategory') {
                $giftLines = $this->getSameProductGiftLines($order, (int)$giftOfferData->trigger_id, (int)Arr::get($triggerData, 'item_quantity', 0), $quantity);
            } elseif ($clearanceFamilyId = Arr::get($allowanceGiftData, 'discontinuing_in_family_id')) {
                [$giftLines, $isStockExhausted] = GetDiscontinuingProductsInFamily::make()->getGiftLines(ProductCategory::find($clearanceFamilyId), Arr::get($allowanceGiftData, 'product_id'), $quantity);
            } else {
                $gift      = Product::where('shop_id', $order->shop_id)->where('id', Arr::get($allowanceGiftData, 'product_id'))->first();
                $giftLines = $gift ? [[$gift, $quantity]] : [];
            }

            foreach ($giftLines as [$gift, $giftQuantity]) {
                $this->storeGiftTransaction($order, $giftOfferData, $allowanceData->id, $gift, $giftQuantity);
            }

            if ($isStockExhausted && $offer = Offer::find($giftOfferData->id)) {
                FinishOffer::dispatch($offer)->afterCommit();
            }
        }

        return $order;
    }

    /**
     * BOGOF free lines follow the paid lines, so they are dropped when an order goes back to the basket
     * and worked out again at every submit, never kept from an earlier one.
     */
    public function removeSameProductGiftLines(Order $order, bool $strict = true): void
    {
        $transactionIds = DB::table('transaction_has_offer_allowances as pivot')
            ->join('offer_allowances', 'offer_allowances.id', '=', 'pivot.offer_allowance_id')
            ->join('transactions', 'transactions.id', '=', 'pivot.transaction_id')
            ->where('pivot.order_id', $order->id)
            ->where('pivot.is_gift', true)
            ->where('transactions.is_gift', true)
            ->whereNull('transactions.deleted_at')
            ->where(DB::raw("offer_allowances.data->>'same_product'"), 'true')
            ->pluck('pivot.transaction_id');

        foreach (Transaction::whereIn('id', $transactionIds)->get() as $transaction) {
            DeleteTransaction::make()->action($transaction, strict: $strict);
        }
    }

    /**
     * BOGOF: every product of the family in the order gets free units of itself, item_quantity bought for free_quantity free,
     * never more than the stock left after the paid units.
     *
     * @return array<int, array{0: Product, 1: int}>
     */
    public function getSameProductGiftLines(Order $order, int $familyId, int $itemQuantity, int $freeQuantity): array
    {
        if ($itemQuantity <= 0 || $freeQuantity <= 0) {
            return [];
        }

        $orderedQuantities = DB::table('transactions')
            ->join('products', 'products.id', '=', 'transactions.model_id')
            ->where('transactions.order_id', $order->id)
            ->where('transactions.model_type', 'Product')
            ->where('transactions.is_gift', false)
            ->where('products.family_id', $familyId)
            ->whereNull('transactions.deleted_at')
            ->groupBy('transactions.model_id')
            ->selectRaw('transactions.model_id, sum(transactions.quantity_ordered) as quantity')
            ->pluck('quantity', 'model_id');

        $products = Product::where('shop_id', $order->shop_id)->whereIn('id', $orderedQuantities->keys())->get()->keyBy('id');

        $giftLines = [];
        foreach ($orderedQuantities as $productId => $orderedQuantity) {
            $product = $products->get($productId);
            if (!$product) {
                continue;
            }

            $giftQuantity = intdiv((int)floor((float)$orderedQuantity), $itemQuantity) * $freeQuantity;
            if (!$product->is_on_demand) {
                $giftQuantity = min($giftQuantity, max(0, (int)floor((float)$product->available_quantity - (float)$orderedQuantity)));
            }

            if ($giftQuantity > 0) {
                $giftLines[] = [$product, $giftQuantity];
            }
        }

        return $giftLines;
    }

    private function storeGiftTransaction(Order $order, object $giftOfferData, int $offerAllowanceId, Product $gift, int $quantity): void
    {
        $giftTransaction = StoreTransaction::make()->action(
            $order,
            $gift->currentHistoricProduct,
            [
                'quantity_ordered' => 0,
                'quantity_bonus'   => $quantity,
                'is_gift'          => true,
            ],
            strict: false
        );

        $giftTransaction->update([
            'offers_data' => [
                'v' => 1,
                'o' => [
                    'oc' => $giftOfferData->offer_campaign_id,
                    'o'  => $giftOfferData->id,
                    'oa' => $offerAllowanceId,
                    't'  => 'gift',
                    'p'  => 0,
                    'l'  => $giftOfferData->name,
                ]
            ]
        ]);

        DB::table('transaction_has_offer_allowances')->insert([
            'order_id'              => $order->id,
            'transaction_id'        => $giftTransaction->id,
            'model_type'            => $giftTransaction->model_type,
            'model_id'              => $giftTransaction->model_id,
            'offer_campaign_id'     => $giftOfferData->offer_campaign_id,
            'offer_id'              => $giftOfferData->id,
            'offer_allowance_id'    => $offerAllowanceId,
            'discounted_amount'     => 0,
            'discounted_percentage' => 0,
            'is_gift'               => true,
            'free_items_value'      => $gift->price * $quantity,
            'number_of_free_items'  => $quantity,
            'created_at'            => now(),
            'updated_at'            => now(),
            'data'                  => '{}'
        ]);
    }

    public function processVoucherGiftOffers(Order $order): Order
    {
        if (!$order->offer_voucher_id || $this->isGiftOptedOut($order)) {
            return $order;
        }

        $discountVoucherData = Arr::get($order->shop->offers_data, 'gift_from_vouchers', []);
        if (!empty($discountVoucherData) && key_exists($order->offer_voucher_id, $discountVoucherData)) {
            $voucherOfferData = $discountVoucherData[$order->offer_voucher_id];
            $minAmount        = Arr::get($voucherOfferData, 'min_amount', 0);
            if ($minAmount <= $order->gross_amount && !$this->orderHasGiftFromOffer($order, Arr::get($voucherOfferData, 'id'))) {
                $allowances = DB::table('offer_allowances')->select('data', 'id')->where('status', true)->where('offer_id', Arr::get($voucherOfferData, 'id'))->orderBy('id')->get();
                foreach ($allowances as $allowanceData) {
                    $allowanceGiftData = json_decode($allowanceData->data, true);
                    /** @var Product $gift */
                    $gift     = Product::where('shop_id', $order->shop_id)->where('id', Arr::get($allowanceGiftData, 'product_id'))->first();
                    $quantity = Arr::get($allowanceGiftData, 'quantity', 0);
                    if ($quantity > 0 && $gift) {
                        $giftTransaction = StoreTransaction::make()->action(
                            $order,
                            $gift->currentHistoricProduct,
                            [
                                'quantity_ordered' => 0,
                                'quantity_bonus'   => $quantity,
                                'is_gift'          => true,
                            ],
                            strict: false
                        );

                        $giftTransaction->update([
                            'offers_data' => [
                                'v' => 1,
                                'o' => [
                                    'oc' => Arr::get($voucherOfferData, 'offer_campaign_id'),
                                    'o'  => Arr::get($voucherOfferData, 'id'),
                                    'oa' => $allowanceData->id,
                                    't'  => 'gift',
                                    'p'  => 0,
                                    'l'  => Arr::get($voucherOfferData, 'name'),
                                ]
                            ]
                        ]);

                        DB::table('transaction_has_offer_allowances')->insert([
                            'order_id'              => $order->id,
                            'transaction_id'        => $giftTransaction->id,
                            'model_type'            => $giftTransaction->model_type,
                            'model_id'              => $giftTransaction->model_id,
                            'offer_campaign_id'     => Arr::get($voucherOfferData, 'offer_campaign_id'),
                            'offer_id'              => Arr::get($voucherOfferData, 'id'),
                            'offer_allowance_id'    => $allowanceData->id,
                            'discounted_amount'     => 0,
                            'discounted_percentage' => 0,
                            'is_gift'               => true,
                            'free_items_value'      => $gift->price * $quantity,
                            'number_of_free_items'  => 1,
                            'created_at'            => now(),
                            'updated_at'            => now(),
                            'data'                  => '{}'

                        ]);
                    }
                }
            }
        }

        return $order;
    }

    public function processGrGift(Order $order): Order
    {
        $offersData = $order->shop->offers_data;

        $grGiftOffer   = null;
        $grGiftOfferId = Arr::get($offersData, 'gr.gifts_offer_id');
        if ($grGiftOfferId) {
            $grGiftOffer = Offer::find($grGiftOfferId);
        }

        $eligible       = false;
        $isGiftOptedOut = true;

        if ($grGiftOffer) {
            $minAmount = Arr::get($grGiftOffer->trigger_data, 'min_amount', 100000);

            $lastInvoiced = Cache::remember("customer_last_invoiced_at_$order->customer_id", now()->addDay(), function () use ($order) {
                return $order->customer->last_invoiced_at;
            });


            $daysSinceLastInvoiced = $lastInvoiced ? (int)-now()->diffInDays($lastInvoiced) : null;


            if ($order->gross_amount >= $minAmount && (($daysSinceLastInvoiced !== null && $daysSinceLastInvoiced <= Arr::get($offersData, 'gr.interval', 30)) || $order->customer->hasActiveGrExtension())) {
                $eligible = true;
            }
            $isGiftOptedOut = $this->isGiftOptedOut($order);
        }


        if ($grGiftOffer && $eligible && !$isGiftOptedOut) {
            $selectedGrGift = Arr::get($order->data, 'gr.selected_gift');
            if ($selectedGrGift === null) {
                $grGiftsData = Arr::get($offersData, 'gr.gifts_products');
                if ($grGiftsData) {
                    foreach ($grGiftsData as $gift) {
                        if (Arr::get($gift, 'default', false)) {
                            $selectedGrGift = $gift['id'];
                            break;
                        }
                    }
                }
            }


            if ($selectedGrGift !== null) {
                /** @var OfferAllowance $giftAllowance */
                $giftAllowance = $grGiftOffer->offerAllowances()->first();
                if ($giftAllowance) {
                    $selectedGrGiftProduct = Product::where('shop_id', $order->shop_id)->where('id', $selectedGrGift)->first();
                    if ($selectedGrGiftProduct && !$this->orderHasGiftFromOffer($order, $grGiftOffer->id)) {
                        $grGiftTransaction = StoreTransaction::make()->action(
                            $order,
                            $selectedGrGiftProduct->currentHistoricProduct,
                            [
                                'quantity_ordered' => 0,
                                'quantity_bonus'   => 1,
                                'is_gift'          => true,
                            ],
                            strict: false
                        );

                        $grGiftTransaction->update([
                            'offers_data' => [
                                'v' => 1,
                                'o' => [
                                    'oc' => $grGiftOffer->offer_campaign_id,
                                    'o'  => $grGiftOffer->id,
                                    'oa' => $giftAllowance->id,
                                    't'  => 'gift',
                                    'p'  => 0,
                                    'l'  => $grGiftOffer->name,
                                ]
                            ]
                        ]);

                        DB::table('transaction_has_offer_allowances')->insert([
                            'order_id'              => $order->id,
                            'transaction_id'        => $grGiftTransaction->id,
                            'model_type'            => $grGiftTransaction->model_type,
                            'model_id'              => $grGiftTransaction->model_id,
                            'offer_campaign_id'     => $grGiftOffer->offer_campaign_id,
                            'offer_id'              => $grGiftOffer->id,
                            'offer_allowance_id'    => $giftAllowance->id,
                            'discounted_amount'     => 0,
                            'discounted_percentage' => 0,
                            'is_gift'               => true,
                            'free_items_value'      => $selectedGrGiftProduct->price,
                            'number_of_free_items'  => 1,
                            'created_at'            => now(),
                            'updated_at'            => now(),
                            'data'                  => '{}'

                        ]);
                    }
                }
            }
        }

        return $order;
    }

    public function afterValidator(Validator $validator): void
    {
        if ($this->order->state == OrderStateEnum::CREATING && !$this->order->transactions->count() && !$this->asAction) {
            $validator->errors()->add('state', __('Can not submit an order without any transactions'));
        } elseif (!$this->asAction && !$this->order->billingAddress?->hasAnyLine()) {
            /** Staff only: a customer paying in retina, the API or a channel submits through run() and must
             * never be refused here, the payment is already taken (HELP-3102) */
            $validator->errors()->add('billing_address', __('Can not submit an order without a billing address'));
        } elseif ($this->order->state == OrderStateEnum::SUBMITTED) {
            $validator->errors()->add('state', __('Order is already submitted'));
        } elseif ($this->order->state == OrderStateEnum::PACKED || $this->order->state == OrderStateEnum::HANDLING) {
            $validator->errors()->add('state', __('Order is already been picked'));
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
    public function action(Order $order): Order
    {
        $this->asAction = true;
        $this->order    = $order;
        $this->initialisationFromShop($order->shop, []);

        return $this->handle($order);
    }

    /**
     * @throws \Throwable
     */
    public function asController(Order $order, ActionRequest $request): Order
    {
        $this->order = $order;
        $this->initialisationFromShop($order->shop, $request);

        return $this->handle($order);
    }
}
