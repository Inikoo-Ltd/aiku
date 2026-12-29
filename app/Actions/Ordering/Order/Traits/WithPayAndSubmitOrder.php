<?php

/*
 * Author Louis Perez
 * Created on 01-07-2026-11h-50m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Ordering\Order\Traits;

use App\Actions\Accounting\Payment\CheckoutCom\ProcessCheckoutComPaymentGatewayLog;
use App\Actions\DevOps\SendDeveloperAlert;
use App\Actions\Comms\Email\SendChannelOrderOnHoldEmail;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Ordering\Order\WithOrderForbiddenCountryCheck;
use App\Actions\Retina\Dropshipping\Orders\PayOrderAsync;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Models\Ordering\Order;
use Exception;
use Sentry;
use Throwable;

trait WithPayAndSubmitOrder
{
    use WithOrderForbiddenCountryCheck;

    public function payAndSubmitOrder(Order $order)
    {
        /** A channel order whose line items all failed to resolve must stay in basket state,
         * visible and unpaid, instead of submitting empty. Packaging and inserts are applied by
         * StoreOrder before the line items arrive, so they are not evidence that any resolved:
         * counting them would submit and charge for a parcel with nothing in it. */
        if ($order->transactions()->whereNotIn('model_type', ['Packaging', 'Leaflet'])->count() === 0) {
            Sentry::captureMessage('Channel order '.$order->reference.' ('.$order->id.') has no transactions after import, submit skipped');

            return $order;
        }

        /** The import recalculates the totals through other copies of the order, so this one can still
         * hold a small order charge that has since gone: the balance was asked for that amount, part
         * paid or over-charged by it (HELP-4176). */
        $order->refresh();

        $isForbidden = $this->isForbidden($order);

        if ($isForbidden) {
            $this->recordBannedDelivery($order);
        }

        /** Forbidden and shipped-by-the-platform orders are never charged, so they stay submitted and never
         * reach the warehouse. TikTok orders shipped by TikTok are always cancelled by CS (HELP-4568, PRE-106). */
        if (!$isForbidden && !$order->is_shipping_by_external) {
            try {
                PayOrderAsync::run($order);
            } catch (Exception $e) {
                Sentry::captureException($e);
            }

            $order->refresh();
        }

        try {
            $order = SubmitOrder::make()->action($order);
        } catch (Throwable $e) {
            $this->alertPaidOrderNotSubmitted($order, $e);

            throw $e;
        }

        /** The webhook of an unanswered charge can record the payment while the order is being submitted, too late for the submit and too early to send it itself */
        if (data_get($order->data, 'unanswered_card_charge_at')) {
            ProcessCheckoutComPaymentGatewayLog::make()->sendLatePaidOrderToWarehouse($order);
        }

        $this->tellCustomerWeCouldNotTakePayment($order);

        return $order;
    }

    /**
     * A held order says why in its public notes, which the customer reads on the order and the order
     * history records, and keeps the details in data.banned_delivery, which the orders list filters on.
     * Without it the order just sat unpaid with nothing saying why (HELP-4392).
     */
    protected function recordBannedDelivery(Order $order): void
    {
        $bannedDelivery = $order->collection_address_id ? null : $this->getBannedDelivery($order->shop, $order->deliveryAddress);

        if (!$bannedDelivery) {
            return;
        }

        $order->update([
            'public_notes' => trim(__('On hold: :reason', ['reason' => $bannedDelivery['reason']])."\n".$order->public_notes),
            'data'         => array_merge((array) $order->data, ['banned_delivery' => $bannedDelivery]),
        ]);
    }

    /**
     * A platform order is placed without the customer watching, so an order we cannot charge would
     * otherwise stop dead without anyone outside this building knowing (HELP-3116). Only channel
     * orders: on a manual order the customer is at the checkout and sees the failure themselves.
     * When Checkout.com never answered, the money may have been taken, so the email waits an hour for
     * the webhook to say so, and is not sent if the order was charged by then (INI-785).
     */
    protected function tellCustomerWeCouldNotTakePayment(Order $order): void
    {
        if (!$order->isPlacedOnAChannel() || $order->is_shipping_by_external || $order->refresh()->pay_status === OrderPayStatusEnum::PAID) {
            return;
        }

        $chargeMayStillArrive = data_get($order->data, 'unanswered_card_charge_at');

        SendChannelOrderOnHoldEmail::dispatch($order->id)->delay($chargeMayStillArrive ? now()->addHour() : null);
    }

    /**
     * The money is taken before the submit, so a submit that fails leaves a paid order sitting in
     * the basket where nobody sees it (HELP-3064). SubmitOrder refuses with a ValidationException,
     * which Laravel keeps off Sentry, so the alert has to be raised here by hand. Any money taken
     * counts, not only a fully paid order: the balance is spent before the cards are tried, so a
     * part paid basket is just as invisible and just as much the customer's money.
     */
    protected function alertPaidOrderNotSubmitted(Order $order, Throwable $e): void
    {
        $order->refresh();

        $amountTaken = round($order->payment_amount, 2);

        if ($amountTaken <= 0) {
            return;
        }

        $paidDescription = $order->pay_status == OrderPayStatusEnum::PAID
            ? 'was paid'
            : 'was part paid ('.$amountTaken.' of '.round($order->total_amount, 2).')';

        $message = 'Order '.$order->reference.' ('.$order->id.') '.$paidDescription.' and then failed to submit: '.$e->getMessage();

        Sentry::captureMessage($message);

        /** Queued, not posted here: the order is already paid and Sentry has been told, so a webhook
         * that is down or slow must never become the customer's error as well. */
        SendDeveloperAlert::dispatch('💸 **Paid order not submitted** 💸', $message)->afterCommit();
    }
}
