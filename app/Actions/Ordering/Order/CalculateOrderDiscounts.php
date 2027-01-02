<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 02 Oct 2025 16:13:22 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order;

use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Actions\Traits\WithGiftOptOut;
use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Enums\Discounts\Offer\OfferTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Discounts\OfferAllowance;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class CalculateOrderDiscounts implements ShouldBeUnique
{
    use AsAction;
    use WithGiftOptOut;

    public string $jobQueue = 'urgent';
    public int $jobUniqueFor = 120;

    private \Illuminate\Support\Collection $transactions;
    private \Illuminate\Support\Collection $transactionsQuantityBonus;

    private array $enabledOffers = [];
    private array $offerMeters = [];
    private float $amountOff = 0.0;
    public bool $recalculatedShippingAndCharges = false;
    private bool $isLastInvoicedSet = false;
    private bool $isGrAmnestyOfferIdSet = false;
    private int|null $daysSinceLastInvoiced = null;
    private int|null $grAmnestyOfferId = null;
    private \Illuminate\Support\Carbon|null $honorOffersAt = null;

    public function __construct()
    {
        $this->transactions              = collect(); // handle accessed before initialized
        $this->transactionsQuantityBonus = collect(); // handle accessed before initialized
    }

    public function getJobUniqueId(Order $order, bool $onlyIfInBasket = false): string
    {
        return $order->id.'_'.($onlyIfInBasket ? '1' : '0');
    }

    /**
     * @throws \Throwable
     */
    public function handle(Order $order, bool $onlyIfInBasket = false): Order
    {
        $this->recalculatedShippingAndCharges = false;

        /**
         * External shops are Faire, and Faire owns the pricing of its own orders: the amounts,
         * the discount and the tax all come from its payload. Such an order carries no Aiku
         * offers, so this would compute an amount_off of zero and overwrite what Faire sent.
         * An Orderchamp order in an ordinary shop is priced by Orderchamp the same way.
         */
        if ($order->shop->type == ShopTypeEnum::EXTERNAL || $order->isFromOrderchamp()) {
            return $order;
        }

        if (in_array($order->state, [
            OrderStateEnum::CANCELLED,
            OrderStateEnum::DISPATCHED,
            OrderStateEnum::FINALISED,
        ])) {
            return $order;
        }

        /**
         * Bulk callers list the baskets of a shop or customer and then queue one job each, with a
         * delay of up to two hours to spread the load. An order the customer submits inside that
         * window would otherwise have its discounts recalculated after the fact, against offers
         * that may since have changed. They pass true, so the order is rechecked at execution time;
         * callers acting on one known order keep the previous behaviour.
         */
        if ($onlyIfInBasket && $order->refresh()->state !== OrderStateEnum::CREATING) {
            return $order;
        }

        $this->transactions = collect();
        $this->amountOff    = 0.0;

        $this->honorOffersAt = $order->state == OrderStateEnum::CREATING ? null : $order->submitted_at;


        DB::transaction(function () use ($order) {
            DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();

            $this->workOutDiscounts($order);

            DB::table('transaction_has_offer_allowances')
                ->where('is_gift', false)
                ->where('order_id', $order->id)->delete();

            $offerAllowancePivots = [];
            $transactionUpdates   = [];

            foreach ($this->transactions as $transaction) {
                if (property_exists($transaction, 'with_offer')) {
                    [$transactionUpdates[$transaction->id], $offerAllowancePivots[]] = $this->buildTransactionDiscount(
                        $order,
                        $transaction,
                        $transaction->discounted_percentage,
                        $transaction->discounted_amount,
                        [
                            'v' => 1,
                            'o' => [
                                'oc'  => $transaction->offer_campaign_id,
                                'o'   => $transaction->offer_id,
                                'oa'  => $transaction->offer_allowance_id,
                                't'   => $transaction->allowance_type,
                                'p'   => percentage($transaction->discounted_percentage, 1),
                                'l'   => $transaction->offer_label,
                                'st'  => $transaction->sub_trigger,
                                'sto' => $transaction->sub_trigger_offer_id,
                                'f'   => $transaction->free_items_value ?? 0,
                                'nf'  => $transaction->number_of_free_items ?? 0
                            ]
                        ]
                    );
                }
            }

            foreach ($this->transactionsQuantityBonus as $transaction) {
                if (property_exists($transaction, 'with_offer')) {
                    [$transactionUpdates[$transaction->id], $offerAllowancePivots[]] = $this->buildTransactionDiscount(
                        $order,
                        $transaction,
                        $transaction->discounted_percentage,
                        $transaction->discounted_amount,
                        [
                            'v' => 1,
                            'o' => [
                                'oc'  => $transaction->offer_campaign_id,
                                'o'   => $transaction->offer_id,
                                'oa'  => $transaction->offer_allowance_id,
                                't'   => $transaction->allowance_type,
                                'p'   => percentage($transaction->discounted_percentage, 1),
                                'l'   => $transaction->offer_label,
                                'st'  => $transaction->sub_trigger,
                                'sto' => $transaction->sub_trigger_offer_id,
                                'f'   => $transaction->free_items_value ?? 0,
                                'nf'  => $transaction->number_of_free_items ?? 0
                            ]
                        ]
                    );
                }
            }

            DB::table('transactions')->where('order_id', $order->id)
                ->where('quantity_ordered', '>', 0)
                ->where('model_type', '!=', 'Charge')
                ->whereNotIn('id', array_keys($transactionUpdates))
                ->whereRaw("(net_amount is distinct from gross_amount or current_discount_factor is distinct from 1 or offers_data::text is distinct from '[]')")
                ->update([
                    'net_amount'              => DB::raw('gross_amount'),
                    'org_net_amount'          => DB::raw('gross_amount * org_exchange'),
                    'grp_net_amount'          => DB::raw('gross_amount * grp_exchange'),
                    'offers_data'             => [],
                    'current_discount_factor' => 1,
                ]);

            $this->bulkUpdateTransactionDiscounts($transactionUpdates);

            if ($offerAllowancePivots !== []) {
                DB::table('transaction_has_offer_allowances')->insert($offerAllowancePivots);
            }

            if ($order->state != OrderStateEnum::CREATING) {
                $this->regenerateSubmittedTransactionDiscounts($order);
            }
        });

        if ((float)$order->amount_off != $this->amountOff) {
            $order->update(['amount_off' => $this->amountOff]);
        }

        $recalculatedShippingAndCharges = CalculateOrderTotalAmounts::run(order: $order, calculateShipping: true, calculateDiscounts: false) === true;

        $this->recalculatedShippingAndCharges = $recalculatedShippingAndCharges && empty(Arr::get($order->shop->offers_data, 'discounted_shipping_scoped'));

        $this->getGiftsMeters($order);
        $this->getVoucherMeterNonPercentage($order);


        $order->update(
            [
                'offer_meters' => $this->offerMeters
            ]
        );


        return $order;
    }

    /**
     * Runs with the order locked, so of two requests recalculating the same order the last one to
     * write has also read the lines last. That covers the lines only: the totals, state and voucher
     * of the order are still the ones it had when the caller loaded it.
     */
    private function workOutDiscounts(Order $order): void
    {
        $this->transactions = DB::table('transactions as t')
            ->select([
                't.id',
                't.quantity_ordered',
                't.gross_amount',
                't.model_type',
                't.model_id',
                't.family_id',
                't.sub_department_id',
                't.department_id',
                't.tax_category_id',
                't.quantity_bonus',
                'p.is_golden_product'
            ])
            ->where('t.order_id', $order->id)
            ->where('t.quantity_ordered', '>', 0)
            ->where('t.model_type', 'Product')
            ->whereNull('t.agreed_unit_price')
            ->leftJoin('products as p', 't.model_id', 'p.id')
            ->whereNull('t.deleted_at')
            ->get()
            ->keyBy('id');

        $this->transactionsQuantityBonus = DB::table('transactions as t')
            ->select([
                't.id',
                't.quantity_ordered',
                't.gross_amount',
                't.model_type',
                't.model_id',
                't.family_id',
                't.sub_department_id',
                't.department_id',
                'p.is_golden_product'
            ])
            ->where('t.order_id', $order->id)
            ->where('quantity_bonus', '>', 0)
            ->where('t.model_type', 'Product')
            ->whereNull('t.agreed_unit_price')
            ->leftJoin('products as p', 't.model_id', 'p.id')
            ->whereNull('t.deleted_at')
            ->get()
            ->keyBy('id');

        $this->setEnabledOffers($order);

        if (!empty($this->enabledOffers) || !empty($order->discretionary_offers_data)) {
            $this->processAllowances();
        }
        $this->processDiscretionaryOffers($order);
        $this->roundPercentageDiscountsPerOffer();
    }

    /**
     * The price a submitted order was sold at is the price, in both directions. Restoring only
     * the lines that had lost discount let an improved tier through, so an order already paid in
     * full was invoiced for less and the customer left in credit for the difference - GB586186
     * was billed 12% off two lines it had bought at 5%.
     *
     * The one exception is the order's own voucher: attaching a voucher is a deliberate act, not
     * offer drift, so a line the voucher just discounted deeper than its submitted price keeps the
     * voucher. It only ever improves the price - a voucher below the submitted discount still
     * reverts - and GB586186 stays guarded because drifted tiers are never the attached voucher.
     * GB586798 had STOCKUP15 added by CS after submission and every 10% line stayed at 10%.
     *
     * Discretionary discounts are exempt entirely, in both directions: they are CS setting a
     * price per line on purpose, which is why the main pass forces them over whatever offer
     * won. Reverting them here undid that, so GB587181's hand-added 15% snapped back to 10%.
     */
    public function regenerateSubmittedTransactionDiscounts(Order $order): void
    {
        $offerAllowancePivots = [];
        $transactionUpdates   = [];

        /** @var Transaction $transactionWithSubmittedDiscount */
        foreach (
            $order->transactions()
                ->where('has_discount_when_submitted', true)
                ->whereNull('agreed_unit_price')
                ->whereRaw("submitted_offers_data <> '{}'::jsonb")
                ->whereRaw('submitted_discount_factor <> current_discount_factor')
                ->get() as $transactionWithSubmittedDiscount
        ) {
            if (array_key_exists((string)$transactionWithSubmittedDiscount->id, $order->discretionary_offers_data ?? [])) {
                continue;
            }

            if (
                $order->offer_voucher_id
                && Arr::get($transactionWithSubmittedDiscount->offers_data, 'o.o') == $order->offer_voucher_id
                && $transactionWithSubmittedDiscount->current_discount_factor < $transactionWithSubmittedDiscount->submitted_discount_factor
            ) {
                continue;
            }

            $percentageOff    = round(1 - $transactionWithSubmittedDiscount->submitted_discount_factor, 4);
            $discountedAmount = $this->submittedDiscountAmount($transactionWithSubmittedDiscount);

            [$transactionUpdates[$transactionWithSubmittedDiscount->id], $offerAllowancePivots[]] = $this->buildTransactionDiscount(
                $order,
                $transactionWithSubmittedDiscount,
                $percentageOff,
                $discountedAmount,
                $transactionWithSubmittedDiscount->submitted_offers_data
            );
        }

        if ($transactionUpdates === []) {
            return;
        }

        DB::transaction(function () use ($transactionUpdates, $offerAllowancePivots) {
            DB::table('transaction_has_offer_allowances')->where('is_gift', false)->whereIn('transaction_id', array_keys($transactionUpdates))->delete();

            $this->bulkUpdateTransactionDiscounts($transactionUpdates);

            DB::table('transaction_has_offer_allowances')->insert($offerAllowancePivots);
        });
    }


    /**
     * A line whose quantity has not moved since submission gets back the discount it was sold at,
     * which may carry its share of its offer group's rounding (HELP-4953); recomputing it alone
     * would move the order total a penny off what the customer paid.
     */
    private function submittedDiscountAmount(Transaction $transaction): float
    {
        if ($transaction->submitted_net_amount !== null
            && $transaction->submitted_gross_amount !== null
            && (float)$transaction->submitted_quantity_ordered === (float)$transaction->quantity_ordered
            && round((float)$transaction->submitted_gross_amount - (float)$transaction->gross_amount, 2) == 0) {
            return round((float)$transaction->gross_amount - (float)$transaction->submitted_net_amount, 2);
        }

        return discountAmountOffGross((float)$transaction->gross_amount, $transaction->submitted_discount_factor);
    }

    public function getGiftsMeters(Order $order): void
    {
        if ($this->isGiftOptedOut($order)) {
            return;
        }

        foreach (
            DB::table('offers')
                ->select(['id', 'trigger_data', 'allowance_signature', 'name', 'trigger_type', 'trigger_id'])
                ->where('shop_id', $order->shop_id)
                ->where('type', OfferTypeEnum::GIFT->value)
                ->whereNull('deleted_at')
                ->where('status', true)->get() as $giftOfferData
        ) {
            $triggerData = json_decode($giftOfferData->trigger_data, true);

            if ($giftOfferData->trigger_type == 'ProductCategory') {
                if (!in_array($giftOfferData->trigger_id, Arr::get($order->categories_data, 'family_ids', []))) {
                    continue;
                }
                $metadata = [
                    'current' => Arr::get($order->categories_data, "family.$giftOfferData->trigger_id.quantity", 0),
                    'target'  => Arr::get($triggerData, 'item_quantity', 0),
                ];
            } else {
                $metadata = [
                    'current' => $order->gross_amount,
                    'target'  => Arr::get($triggerData, 'min_order_amount', 0),
                ];
            }

            $this->offerMeters[$giftOfferData->allowance_signature] = [
                'offer_id' => $giftOfferData->id,
                'label'    => $giftOfferData->name,
                'is_gift'  => true,
                'metadata' => $metadata,
            ];
        }
    }

    public function getVoucherMeterNonPercentage(Order $order): void
    {
        if (!$order->offer_voucher_id) {
            return;
        }

        $voucherData = DB::table('offers')
            ->select(['id', 'trigger_data', 'allowance_signature', 'name', 'allowance_type'])
            ->where('shop_id', $order->shop_id)
            ->whereNull('deleted_at')
            ->where('status', true)
            ->whereIn('allowance_type', ['gift', 'discounted_shipping'])
            ->where('id', $order->offer_voucher_id)
            ->first();

        if (!$voucherData) {
            return;
        }

        $isGift = $voucherData->allowance_type === 'gift';

        if ($isGift && $this->isGiftOptedOut($order)) {
            return;
        }

        $triggerData = json_decode($voucherData->trigger_data, true);

        $this->offerMeters[$voucherData->allowance_signature] = [
            'offer_id' => $voucherData->id,
            'label'    => $voucherData->name,
            'is_gift'  => $isGift,
            'metadata' => [
                'current' => $order->gross_amount,
                'target'  => Arr::get($triggerData, 'item_amount', 0),
            ]
        ];
    }

    private function setEnabledOffers(Order $order): void
    {
        $enabledOffers = [];

        /**
         * An intercompany order is a transfer between two of our own companies, priced from the
         * seller's list price and discounted by the partner's own terms. The shop's promotions are
         * retail marketing aimed at customers, so none of them apply here: a partner buying for the
         * first time is not a new customer to acquire. Offers granted to the intercompany customer
         * itself, and discretionary discounts the office enters by hand, still apply.
         */
        $isIntercompany = $order->salesChannel?->code === 'intercompany';

        foreach (
            $this->scopeOffersValidity(
                DB::table('offers')
                    ->select(['id', 'type', 'trigger_data', 'allowance_signature', 'name'])
                    ->where('customer_id', $order->customer_id)
            )->get() as $customerExclusiveOfferData
        ) {
            if ($customerExclusiveOfferData->type == OfferTypeEnum::CUSTOMER_ANY_ORDER->value) {
                $enabledOffers[$customerExclusiveOfferData->allowance_signature] = [
                    'offer_id'    => $customerExclusiveOfferData->id,
                    'offer_label' => $customerExclusiveOfferData->name,
                ];
            } elseif ($customerExclusiveOfferData->type == OfferTypeEnum::CUSTOMER_AMOUNT_ORDERED->value) {
                $triggerData = json_decode($customerExclusiveOfferData->trigger_data, true);

                if ($order->gross_amount >= Arr::get($triggerData, 'min_order_amount', 0)) {
                    $enabledOffers[$customerExclusiveOfferData->allowance_signature] = [
                        'offer_id'    => $customerExclusiveOfferData->id,
                        'offer_label' => $customerExclusiveOfferData->name,
                    ];
                }
            }
        }


        if ($order->offer_voucher_id && !$isIntercompany) {
            $voucherData = $this->scopeOffersValidity(
                DB::table('offers')
                    ->select(['id', 'type', 'trigger_data', 'allowance_signature', 'name', 'trigger_type', 'trigger_id'])
                    ->where('shop_id', $order->shop_id)
                    ->whereIn('allowance_type', ['percentage_off', 'amount_off'])
                    ->where('id', $order->offer_voucher_id)
            )->first();

            if ($voucherData) {
                if ($voucherData->type == OfferTypeEnum::VOUCHER_ANY_ORDER->value) {
                    $enabledOffers[$voucherData->allowance_signature] = [
                        'offer_id'    => $voucherData->id,
                        'offer_label' => $voucherData->name,
                    ];
                } elseif ($voucherData->type == OfferTypeEnum::VOUCHER_AMOUNT_ORDERED->value) {
                    $triggerData = json_decode($voucherData->trigger_data, true);

                    if ($order->gross_amount >= Arr::get($triggerData, 'item_amount', 0)) {
                        $enabledOffers[$voucherData->allowance_signature] = [
                            'offer_id'    => $voucherData->id,
                            'offer_label' => $voucherData->name,
                        ];
                    }
                }
            }
        }


        $offersData = collect();
        if (!$isIntercompany) {
            $offersData = $this->scopeOffersValidity(
                DB::table('offers')
                    ->select(['id', 'type', 'trigger_data', 'allowance_signature', 'name', 'trigger_type', 'trigger_id'])
                    ->where('shop_id', $order->shop_id)
            )->whereIn('trigger_type', [
                'Customer',
                'Product',
                'ProductCategory',
                'ShopAiku'//todo: after migration, you can change to Shop , after all aurora type=Shop are terminated
            ])
            ->get();
        }
        foreach ($offersData as $offerData) {
            if ($offerData->type == 'Amount AND Order Number') {
                list($passAmount, $passOrderNumber, $metadata) = $this->checkAmountAndOrderNumber($order, $offerData);
                if ($passAmount && $passOrderNumber) {
                    $enabledOffers[$offerData->allowance_signature] = [
                        'offer_id'    => $offerData->id,
                        'offer_label' => $offerData->name,
                        'sub_trigger' => 'fob',
                    ];
                }
                if ($passOrderNumber) {
                    $this->offerMeters[$offerData->allowance_signature] = [
                        'offer_id' => $offerData->id,
                        'label'    => $offerData->name,
                        'is_gift'  => false,
                        'metadata' => $metadata,
                    ];
                }
            } elseif ($offerData->type == 'Shop Ordered') {
                $enabledOffers[$offerData->allowance_signature] = [
                    'offer_id'    => $offerData->id,
                    'offer_label' => $offerData->name,
                    'sub_trigger' => 'so',
                ];
            } elseif ($offerData->type == 'Department Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'department')) {
                    $enabledOffers[$offerData->allowance_signature] = [
                        'offer_id'    => $offerData->id,
                        'offer_label' => $offerData->name
                    ];
                }
            } elseif ($offerData->type == 'Subdepartment Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'sub_department')) {
                    $enabledOffers[$offerData->allowance_signature] = [
                        'offer_id'    => $offerData->id,
                        'offer_label' => $offerData->name
                    ];
                }
            } elseif ($offerData->type == 'Category Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'family')) {
                    $enabledOffers[$offerData->allowance_signature] = [
                        'offer_id'    => $offerData->id,
                        'offer_label' => $offerData->name
                    ];
                }
            } elseif ($offerData->type == 'Department Quantity Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'department')) {
                    $triggerData = json_decode($offerData->trigger_data, true);

                    if ($this->triggerCategoriesTotal($offerData, 'department', 'quantity_ordered') >= Arr::get($triggerData, 'item_quantity')) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                        ];
                    }
                }
            } elseif ($offerData->type == 'Subdepartment Quantity Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'sub_department')) {
                    $triggerData = json_decode($offerData->trigger_data, true);

                    if ($this->triggerCategoriesTotal($offerData, 'sub_department', 'quantity_ordered') >= Arr::get($triggerData, 'item_quantity')) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                        ];
                    }
                }
            } elseif ($offerData->type == 'Category Quantity Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'family')) {
                    $triggerData = json_decode($offerData->trigger_data, true);

                    if ($this->triggerCategoriesTotal($offerData, 'family', 'quantity_ordered') >= Arr::get($triggerData, 'item_quantity')) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                        ];
                    }
                }
            } elseif ($offerData->type == 'Shop Amount Ordered') {
                $triggerData = json_decode($offerData->trigger_data, true);

                if ($order->gross_amount >= Arr::get($triggerData, 'item_amount')) {
                    $enabledOffers[$offerData->allowance_signature] = [
                        'offer_id'    => $offerData->id,
                        'offer_label' => $offerData->name,
                    ];
                }
            } elseif ($offerData->type == 'Department Amount Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'department')) {
                    $triggerData = json_decode($offerData->trigger_data, true);

                    if ($this->triggerCategoriesTotal($offerData, 'department', 'gross_amount') >= Arr::get($triggerData, 'item_amount')) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                        ];
                    }
                }
            } elseif ($offerData->type == 'Subdepartment Amount Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'sub_department')) {
                    $triggerData = json_decode($offerData->trigger_data, true);

                    if ($this->triggerCategoriesTotal($offerData, 'sub_department', 'gross_amount') >= Arr::get($triggerData, 'item_amount')) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                        ];
                    }
                }
            } elseif ($offerData->type == 'Category Amount Ordered') {
                if ($this->isAnyTriggerCategoryOrdered($offerData, 'family')) {
                    $triggerData = json_decode($offerData->trigger_data, true);

                    if ($this->triggerCategoriesTotal($offerData, 'family', 'gross_amount') >= Arr::get($triggerData, 'item_amount')) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                        ];
                    }
                }
            } elseif (in_array($offerData->type, [
                OfferTypeEnum::PRODUCT_FOR_EVERY_QUANTITY_ORDERED->value,
                OfferTypeEnum::PRODUCT_QUANTITY_ORDERED->value,
                OfferTypeEnum::PRODUCT_AMOUNT_ORDERED->value,
            ])) {
                $enabledOffers[$offerData->allowance_signature] = [
                    'offer_id'    => $offerData->id,
                    'offer_label' => $offerData->name,
                ];
            } elseif ($offerData->type == OfferTypeEnum::CATEGORY_FOR_EVERY_QUANTITY_ORDERED->value) {
                if (in_array($offerData->trigger_id, Arr::get($order->categories_data, 'family_ids', []))) {
                    $triggerData     = json_decode($offerData->trigger_data, true);
                    $familyQuantity  = Arr::get($order->categories_data, "family.$offerData->trigger_id.quantity", 0);
                    $triggerQuantity = Arr::get($triggerData, 'item_quantity', 0);

                    if ($triggerQuantity > 0 && $familyQuantity >= $triggerQuantity) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                        ];
                    }

                    $this->offerMeters[$offerData->allowance_signature] = [
                        'offer_id' => $offerData->id,
                        'label'    => $offerData->name,
                        'is_gift'  => false,
                        'metadata' => [
                            'current' => $familyQuantity,
                            'target'  => $triggerQuantity,
                        ]
                    ];
                }
            } elseif ($offerData->type == 'Category Quantity Ordered Order Interval') {
                if (in_array($offerData->trigger_id, Arr::get($order->categories_data, 'family_ids', []))) {
                    $amnestyOfferId = $this->getGrAmnestyOfferId($order);
                    if ($amnestyOfferId) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'             => $offerData->id,
                            'offer_label'          => $offerData->name,
                            'sub_trigger'          => 'a',
                            'sub_trigger_offer_id' => $amnestyOfferId,
                        ];
                        continue;
                    }


                    $daysSinceLastInvoiced = $this->getDaysSinceLastInvoiced($order);
                    $triggerData           = json_decode($offerData->trigger_data, true);


                    if ($daysSinceLastInvoiced <= Arr::get($triggerData, 'interval')) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                            'sub_trigger' => 'i'
                        ];
                        continue;
                    }

                    if (
                        Arr::get($order->categories_data, "family.$offerData->trigger_id.quantity", 0) >= Arr::get($triggerData, 'item_quantity') ||
                        $this->transactions->contains(fn ($item) => ($item->family_id == $offerData->trigger_id) && $item->is_golden_product)
                    ) {
                        $enabledOffers[$offerData->allowance_signature] = [
                            'offer_id'    => $offerData->id,
                            'offer_label' => $offerData->name,
                            'sub_trigger' => 'q'
                        ];
                    }
                }
            }
        }


        $this->enabledOffers = $enabledOffers;
    }

    /**
     * Orders past the basket stage honor the promotions that were valid when the customer
     * submitted, even if those offers have since finished. Recalculations on such orders
     * select offers by their validity window at submission time instead of current status,
     * so a post-submission recalculation (adding a line, replacing an out-of-stock product)
     * cannot strip discounts the customer already paid for. Suspended offers stay excluded:
     * suspension is a deliberate kill switch, unlike an offer reaching its end date.
     */
    /**
     * @return array<int, int>
     */
    private function triggerCategoryIds(object $offerData): array
    {
        return Arr::get(json_decode($offerData->trigger_data, true) ?? [], 'category_ids') ?: [$offerData->trigger_id];
    }

    private function isAnyTriggerCategoryOrdered(object $offerData, string $categoryLevel): bool
    {
        $categoryIds = $this->triggerCategoryIds($offerData);

        return $this->transactions->contains(fn ($transaction) => in_array($transaction->{$categoryLevel.'_id'}, $categoryIds));
    }

    private function triggerCategoriesTotal(object $offerData, string $categoryLevel, string $field): float
    {
        $categoryIds = $this->triggerCategoryIds($offerData);

        return (float)$this->transactions
            ->filter(fn ($transaction) => in_array($transaction->{$categoryLevel.'_id'}, $categoryIds))
            ->sum($field);
    }

    private function scopeOffersValidity(\Illuminate\Database\Query\Builder $query): \Illuminate\Database\Query\Builder
    {
        $query->whereNull('deleted_at');

        if (!$this->honorOffersAt) {
            return $query->where('status', true);
        }

        return $query
            ->where(function ($subQuery) {
                $subQuery->where('status', true)->orWhere('state', OfferStateEnum::FINISHED->value);
            })
            ->where(function ($subQuery) {
                $subQuery->whereNull('start_at')->orWhere('start_at', '<=', $this->honorOffersAt);
            })
            ->where(function ($subQuery) {
                $subQuery->whereNull('end_at')->orWhere('end_at', '>=', $this->honorOffersAt);
            });
    }


    public function getGrAmnestyOfferId(Order $order): null|int
    {
        if ($this->isGrAmnestyOfferIdSet) {
            return $this->grAmnestyOfferId;
        }

        $isGrAmnestyOfferId          = Cache::remember("gr_amnesty_offer_id_$order->shop_id", now()->addHour(), function () use ($order) {
            return Arr::get($order->shop->offers_data, "gr.amnesty_offer_id");
        });
        $this->isGrAmnestyOfferIdSet = true;
        $this->grAmnestyOfferId      = $isGrAmnestyOfferId;

        return $isGrAmnestyOfferId;
    }

    public function getDaysSinceLastInvoiced(Order $order): int
    {
        $customer = $order->customer;
        if (!$customer) {
            return 10000;
        }

        if ($customer->hasActiveGrExtension()) {
            return 0;
        }

        if ($this->isLastInvoicedSet) {
            return $this->daysSinceLastInvoiced ?? 10000;
        }

        $lastInvoiced            = Cache::remember("customer_last_invoiced_at_$customer->id", now()->addDay(), function () use ($customer) {
            return $customer->last_invoiced_at;
        });
        $this->isLastInvoicedSet = true;
        // Explicitly cast to int to prevent PHP 8.4+ precision loss warnings
        $this->daysSinceLastInvoiced = $lastInvoiced ? (int)-now()->diffInDays($lastInvoiced) : null;

        return $this->daysSinceLastInvoiced ?? 10000;
    }

    public function checkAmountAndOrderNumber($order, $offerData): array
    {
        $passAmount      = false;
        $passOrderNumber = false;
        $metadata        = [];

        $triggerData = json_decode($offerData->trigger_data, true);
        $orderNumber = Arr::get($triggerData, 'order_number');

        if ($order->gross_amount >= Arr::get($triggerData, 'min_amount', 0)) {
            $passAmount = true;
        }

        $numberOrders = DB::table('orders')->where('customer_id', $order->customer_id)
            ->where('id', '!=', $order->id)
            ->whereNotIn('state', [
                OrderStateEnum::CANCELLED->value,
                OrderStateEnum::CREATING->value,
            ])->count();

        if ($orderNumber !== null && $numberOrders == ($orderNumber - 1)) {
            $passOrderNumber = true;

            $metadata = [
                'current' => $order->gross_amount,
                'target'  => Arr::get($triggerData, 'min_amount', 0),
            ];
        }

        return [
            $passAmount,
            $passOrderNumber,
            $metadata
        ];
    }

    public function processAllowances(): void
    {
        if (empty($this->enabledOffers)) {
            return;
        }

        $allowances = DB::table('offer_allowances')
            ->select(['target_type', 'type', 'data', 'offer_id', 'id', 'offer_campaign_id'])
            ->whereIn('offer_id', array_column($this->enabledOffers, 'offer_id'))
            ->orderBy('id')
            ->get()
            ->unique('offer_id')
            ->keyBy('offer_id');

        foreach ($this->enabledOffers as $offerData) {
            $allowanceData = $allowances->get($offerData['offer_id']);

            if (!$allowanceData) {
                continue;
            }

            $this->processAllowance($offerData, $allowanceData);
        }
    }

    public function processAllowance(array $offerData, object $allowanceData): void
    {
        if ($allowanceData->type == 'amount_off') {
            $this->processAllowanceAmountOff($allowanceData);

            return;
        }

        if ($allowanceData->target_type == 'all_products_in_order') {
            $this->processAllowanceAllProductsInOrder($offerData, $allowanceData);
        } elseif ($allowanceData->target_type == 'all_products_in_product_category') {
            $this->processAllowanceAllProductsInProductCategory($offerData, $allowanceData);
        } elseif ($allowanceData->target_type == 'all_products_in_department') {
            $this->processAllowanceAllProductsInDepartment($offerData, $allowanceData);
        } elseif ($allowanceData->target_type == 'all_products_in_sub_department') {
            $this->applyPercentageDiscount($offerData, $allowanceData, 'sub_department');
        } elseif ($allowanceData->target_type == 'all_products_in_collection') {
            $this->applyPercentageDiscount($offerData, $allowanceData, 'collection');
        } elseif ($allowanceData->target_type == 'cheapest_products_in_product_category') {
            $this->processAllowanceFreeItems($offerData, $allowanceData);
        } elseif ($allowanceData->target_type == 'product' && $allowanceData->type == 'free_items') {
            $this->processAllowanceFreeItems($offerData, $allowanceData);
        } elseif ($allowanceData->target_type == 'product' && $allowanceData->type == 'percentage_off') {
            $this->processAllowanceProductPercentage($offerData, $allowanceData);
        }
    }

    public function processAllowanceProductPercentage(array $offerData, object $allowanceData): void
    {
        $allowanceOpsData = json_decode($allowanceData->data, true) ?? [];
        $productId        = Arr::get($allowanceOpsData, 'product_id');

        if (!$productId) {
            return;
        }

        $productTransactions = $this->transactions
            ->filter(fn ($transaction) => $transaction->model_id == $productId && $transaction->quantity_ordered > 0);

        if ($productTransactions->isEmpty()) {
            return;
        }

        $isStepDiscount = false;

        if ($steps = Arr::get($allowanceOpsData, 'steps')) {
            $isStepDiscount = true;
            $totalQuantity  = (int)$productTransactions->sum('quantity_ordered');
            $percentageOff  = 0.0;
            foreach (collect($steps)->sortBy('min_quantity') as $step) {
                if ($totalQuantity >= (int)Arr::get($step, 'min_quantity', PHP_INT_MAX)) {
                    $percentageOff = (float)Arr::get($step, 'percentage_off', 0);
                }
            }
        } else {
            $percentageOff = (float)Arr::get($allowanceOpsData, 'percentage_off', 0);

            $itemQuantity = (int)Arr::get($allowanceOpsData, 'item_quantity', 0);
            $itemAmount   = (float)Arr::get($allowanceOpsData, 'item_amount', 0);
            if ($itemQuantity > 0 && $productTransactions->sum('quantity_ordered') < $itemQuantity) {
                return;
            }
            if ($itemAmount > 0 && $productTransactions->sum('gross_amount') < $itemAmount) {
                return;
            }
        }

        $percentageOff = max(0.0, min(1.0, $percentageOff));
        if ($percentageOff <= 0) {
            return;
        }

        foreach ($productTransactions as $transaction) {
            $current = property_exists($transaction, 'discounted_percentage') ? $transaction->discounted_percentage : null;
            if ($current === null || (is_numeric($current) && (float)$current < $percentageOff)) {
                $this->applyOfferToTransaction(
                    $transaction,
                    $percentageOff,
                    $offerData['offer_label'],
                    $allowanceData,
                    $isStepDiscount ? 'sd' : null
                );
            }
        }
    }

    public function processAllowanceFreeItems(array $offerData, object $allowanceData): void
    {
        $allowanceOpsData = json_decode($allowanceData->data, true) ?? [];
        $itemQuantity     = (int)Arr::get($allowanceOpsData, 'item_quantity', 0);
        $freeQuantity     = (int)Arr::get($allowanceOpsData, 'free_quantity', 0);
        $categoryId       = Arr::get($allowanceOpsData, 'category_id');
        $productId        = Arr::get($allowanceOpsData, 'product_id');

        if ($itemQuantity <= 0 || $freeQuantity <= 0 || (!$categoryId && !$productId)) {
            return;
        }

        $familyTransactions = $this->transactions
            ->filter(fn ($transaction) => ($productId ? $transaction->model_id == $productId : $transaction->family_id == $categoryId)
                && $transaction->quantity_ordered > 0 && $transaction->gross_amount > 0);

        $totalUnits = (int)$familyTransactions->sum('quantity_ordered');
        $freeUnits  = min(intdiv($totalUnits, $itemQuantity) * $freeQuantity, $totalUnits);

        if ($freeUnits <= 0) {
            return;
        }

        $sortedByUnitPrice = $familyTransactions->sortBy(fn ($transaction) => $transaction->gross_amount / $transaction->quantity_ordered)->values();

        foreach ($sortedByUnitPrice as $transaction) {
            if ($freeUnits <= 0) {
                break;
            }

            $takenUnits = (int)min($freeUnits, $transaction->quantity_ordered);
            $freeUnits  -= $takenUnits;

            $unitPrice        = $transaction->gross_amount / $transaction->quantity_ordered;
            $discountedAmount = round($unitPrice * $takenUnits, 2);
            $percentageOff    = $takenUnits / $transaction->quantity_ordered;

            $current = property_exists($transaction, 'discounted_percentage') ? (float)$transaction->discounted_percentage : null;
            if ($current !== null && $current >= $percentageOff) {
                continue;
            }

            $this->applyOfferToTransaction(
                $transaction,
                $percentageOff,
                $offerData['offer_label'],
                $allowanceData
            );

            $transaction->allowance_type       = 'free_items';
            $transaction->discounted_amount    = $discountedAmount;
            $transaction->net_amount           = (float)$transaction->gross_amount - $discountedAmount;
            $transaction->free_items_value     = $discountedAmount;
            $transaction->number_of_free_items = $takenUnits;
        }
    }

    public function processAllowanceAllProductsInProductCategory(array $offerData, $allowanceData): void
    {
        $this->applyPercentageDiscount($offerData, $allowanceData, 'family');
    }

    public function processAllowanceAllProductsInDepartment(array $offerData, $allowanceData): void
    {
        $this->applyPercentageDiscount($offerData, $allowanceData, 'department');
    }

    public function processAllowanceAllProductsInOrder(array $offerData, $allowanceData): void
    {
        $this->applyPercentageDiscount($offerData, $allowanceData);
    }

    private function applyPercentageDiscount(array $offerData, $allowanceData, ?string $filterBy = null): void
    {
        $allowanceOpsData = json_decode($allowanceData->data, true) ?? [];
        $percentageOff    = isset($allowanceOpsData['percentage_off']) ? (float)$allowanceOpsData['percentage_off'] : 0.0;

        // Clamp to [0,1]
        $percentageOff = max(0.0, min(1.0, $percentageOff));

        if ($percentageOff <= 0) {
            return;
        }

        $matchingTransactions = $this->getMatchingTransactions($allowanceOpsData, $filterBy);

        $itemAmount = (float)Arr::get($allowanceOpsData, 'item_amount', 0);
        if ($itemAmount > 0 && $matchingTransactions->sum('gross_amount') < $itemAmount) {
            return;
        }

        foreach ($matchingTransactions as $transaction) {
            $current = property_exists($transaction, 'discounted_percentage') ? $transaction->discounted_percentage : null;

            // Apply only if undefined or lower than the new percentage
            if ($current === null || (is_numeric($current) && (float)$current < $percentageOff)) {
                $this->applyOfferToTransaction(
                    $transaction,
                    $percentageOff,
                    $offerData['offer_label'],
                    $allowanceData,
                    Arr::get($offerData, 'sub_trigger'),
                    Arr::get($offerData, 'sub_trigger_offer_id')
                );
            }
        }
    }

    private function getMatchingTransactions(array $allowanceOpsData, ?string $filterBy): \Illuminate\Support\Collection
    {
        $collectionProductIds = [];
        if ($filterBy == 'collection') {
            $collectionProductIds = DB::table('collection_has_models')
                ->where('collection_id', Arr::get($allowanceOpsData, 'collection_id'))
                ->where('model_type', 'Product')
                ->pluck('model_id')
                ->flip()
                ->all();
            if ($collectionProductIds === []) {
                return collect();
            }
        }

        $categoryIds = Arr::get($allowanceOpsData, 'category_ids') ?: [Arr::get($allowanceOpsData, 'category_id')];

        return $this->transactions->filter(
            fn ($transaction) => match ($filterBy) {
                'family' => in_array($transaction->family_id, $categoryIds),
                'department' => in_array($transaction->department_id, $categoryIds),
                'sub_department' => in_array($transaction->sub_department_id, $categoryIds),
                'collection' => isset($collectionProductIds[$transaction->model_id]),
                'product' => Arr::get($allowanceOpsData, 'product_id') == $transaction->model_id,
                default => true,
            }
        );
    }

    public function processAllowanceAmountOff(object $allowanceData): void
    {
        $allowanceOpsData = json_decode($allowanceData->data, true) ?? [];
        $amountOff        = (float)Arr::get($allowanceOpsData, 'amount_off', 0);

        if ($amountOff <= 0) {
            return;
        }

        $filterBy = match ($allowanceData->target_type) {
            'all_products_in_product_category' => 'family',
            'all_products_in_department' => 'department',
            'all_products_in_sub_department' => 'sub_department',
            'all_products_in_collection' => 'collection',
            'product' => 'product',
            default => null,
        };

        $matchingTransactions = $this->getMatchingTransactions($allowanceOpsData, $filterBy);
        if ($matchingTransactions->isEmpty()) {
            return;
        }

        $matchingGross = (float)$matchingTransactions->sum('gross_amount');

        $itemAmount = (float)Arr::get($allowanceOpsData, 'item_amount', 0);
        if ($itemAmount > 0 && $matchingGross < $itemAmount) {
            return;
        }

        $this->amountOff = min($amountOff, $matchingGross);
    }

    /**
     * Lines discounted by the same offer at the same percentage are rounded once as a group, so
     * splitting a line (a substitute for part of it) never moves the discount by a penny (HELP-4953).
     */
    private function roundPercentageDiscountsPerOffer(): void
    {
        $groups = $this->transactions
            ->filter(fn ($transaction) => property_exists($transaction, 'with_offer') && $transaction->allowance_type === 'percentage' && (float)$transaction->quantity_bonus == 0)
            ->sortKeys()
            ->groupBy(fn ($transaction) => $transaction->offer_allowance_id.'|'.$transaction->discounted_percentage.'|'.$transaction->tax_category_id)
            ->filter(fn ($group) => $group->count() > 1);

        foreach ($groups as $group) {
            $discounts = discountAmountsOffGrossGroup(
                $group->mapWithKeys(fn ($transaction) => [$transaction->id => (float)$transaction->gross_amount])->all(),
                1 - $group->first()->discounted_percentage
            );

            foreach ($group as $transaction) {
                $transaction->discounted_amount = $discounts[$transaction->id];
                $transaction->net_amount        = (float)$transaction->gross_amount - $discounts[$transaction->id];
            }
        }
    }

    private function applyDiscretionaryOffer(object $transaction, float $percentageOff, string $label, OfferAllowance $allowance): void
    {
        $this->applyOfferToTransaction($transaction, $percentageOff, $label, $allowance);
    }

    private function applyOfferToTransaction(
        object $transaction,
        float $percentageOff,
        string $label,
        object $allowance,
        ?string $subTrigger = null,
        ?int $subTriggerOfferId = null
    ): void {
        $discountedAmount = discountAmountOffGross((float)$transaction->gross_amount, 1 - $percentageOff);

        $transaction->with_offer            = true;
        $transaction->discounted_percentage = $percentageOff;
        $transaction->net_amount            = (float)$transaction->gross_amount - $discountedAmount;
        $transaction->discounted_amount     = $discountedAmount;
        $transaction->offer_id              = $allowance->offer_id;
        $transaction->offer_campaign_id     = $allowance->offer_campaign_id;
        $transaction->offer_allowance_id    = $allowance->id;
        $transaction->offer_label           = $label;
        $transaction->allowance_type        = 'percentage';
        $transaction->sub_trigger           = $subTrigger;
        $transaction->sub_trigger_offer_id  = $subTriggerOfferId;
    }

    /**
     * Returns the transactions row values and the transaction_has_offer_allowances row, both written
     * in bulk by the caller: bulkUpdateTransactionDiscounts() for the first, one insert for the second.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function buildTransactionDiscount(Order $order, object $transaction, float $discountedPercentage, float $discountedAmount, array $offersData): array
    {
        $transactionValues = [
            'id'                      => $transaction->id,
            'gross_amount'            => $transaction->gross_amount,
            'net_amount'              => (float)$transaction->gross_amount - $discountedAmount,
            'current_discount_factor' => 1 - $discountedPercentage,
            'offers_data'             => json_encode($offersData),
        ];

        $offerAllowancePivot = [
            'order_id'              => $order->id,
            'transaction_id'        => $transaction->id,
            'model_type'            => $transaction->model_type,
            'model_id'              => $transaction->model_id,
            'offer_campaign_id'     => Arr::get($offersData, 'o.oc'),
            'offer_id'              => Arr::get($offersData, 'o.o'),
            'offer_allowance_id'    => Arr::get($offersData, 'o.oa'),
            'discounted_amount'     => $discountedAmount,
            'discounted_percentage' => $discountedPercentage,
            'free_items_value'      => Arr::get($offersData, 'o.f', 0),
            'number_of_free_items'  => Arr::get($offersData, 'o.nf', 0),
            'created_at'            => now(),
            'updated_at'            => now(),
            'data'                  => '{}',
        ];

        return [$transactionValues, $offerAllowancePivot];
    }

    /**
     * One statement for every discounted line instead of one update per line. Rows are keyed by
     * transaction id so a line present in both the ordered and the bonus pass keeps the last write,
     * as the per-line updates did; Postgres would otherwise pick one of the duplicates at random.
     *
     * The gross amount is only compared, never written. A line whose gross is no longer the one the
     * discount was worked out from was changed by another request in the meantime, and is left as it
     * is: whoever changed it recalculates the discounts. Writing the gross back charged 14 units to
     * a customer who had lowered the line to 9 (INI-821).
     *
     * @param  array<int, array<string, mixed>>  $transactionUpdates
     */
    private function bulkUpdateTransactionDiscounts(array $transactionUpdates): void
    {
        if ($transactionUpdates === []) {
            return;
        }

        foreach (array_chunk($transactionUpdates, 1000) as $chunk) {
            $valueRows = [];
            $bindings  = [];
            foreach ($chunk as $values) {
                $valueRows[] = '(?::bigint, ?::numeric, ?::numeric, ?::double precision, ?::json)';
                array_push($bindings, $values['id'], $values['gross_amount'], $values['net_amount'], $values['current_discount_factor'], $values['offers_data']);
            }

            DB::update(
                'UPDATE transactions SET net_amount = v.net_amount, current_discount_factor = v.current_discount_factor, offers_data = v.offers_data, '
                .'org_net_amount = v.net_amount * transactions.org_exchange, grp_net_amount = v.net_amount * transactions.grp_exchange '
                .'FROM (VALUES '.implode(', ', $valueRows).') AS v (id, gross_amount, net_amount, current_discount_factor, offers_data) '
                .'WHERE transactions.id = v.id '
                .'AND transactions.gross_amount = v.gross_amount '
                .'AND (transactions.net_amount, transactions.current_discount_factor, transactions.offers_data::text) '
                .'IS DISTINCT FROM (v.net_amount, v.current_discount_factor, v.offers_data::text)',
                $bindings
            );
        }
    }

    public function processDiscretionaryOffers(Order $order): void
    {
        if (count($order->discretionary_offers_data) == 0) {
            return;
        }

        $discretionaryOfferAllowance = OfferAllowance::where('shop_id', $order->shop_id)->where('is_discretionary', true)->first();

        if (!$discretionaryOfferAllowance) {
            return;
        }

        foreach ($order->discretionary_offers_data as $transactionId => $discretionaryOffer) {
            $percentageOff = max(0.0, min(1.0, $discretionaryOffer['percentage']));
            $label         = $discretionaryOffer['label'];


            $transaction = $this->transactions->get($transactionId) ?? $this->transactionsQuantityBonus->get($transactionId);


            if (!$transaction) {
                continue;
            }

            // Force discretionary offer nonetheless.
            $this->applyDiscretionaryOffer($transaction, $percentageOff, $label, $discretionaryOfferAllowance);
        }
    }

}
