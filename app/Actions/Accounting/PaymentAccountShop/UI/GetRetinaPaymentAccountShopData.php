<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 05 May 2025 15:14:28 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\PaymentAccountShop\UI;

use App\Actions\Accounting\OrderPaymentApiPoint\WebHooks\CheckoutComOrderPaymentSuccess;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Accounting\PaymentAccountShop\PaymentAccountShopStateEnum;
use App\Enums\Catalogue\Charge\ChargeStateEnum;
use App\Enums\Catalogue\Charge\ChargeTypeEnum;
use App\Models\Accounting\OrderPaymentApiPoint;
use App\Models\Accounting\PaymentAccountShop;
use App\Models\Billables\Charge;
use App\Models\Ordering\Order;
use Lorisleiva\Actions\Concerns\AsObject;
use Illuminate\Support\Arr;

class GetRetinaPaymentAccountShopData
{
    use AsObject;

    public function handle(Order $order, PaymentAccountShop $paymentAccountShop, OrderPaymentApiPoint $orderPaymentApiPoint): ?array
    {
        if ($paymentAccountShop->state != PaymentAccountShopStateEnum::ACTIVE) {
            return null;
        }

        if ($paymentAccountShop->type == PaymentAccountTypeEnum::CHECKOUT) {
            if (app()->environment('production')) {
                $publicKey = Arr::get($paymentAccountShop->paymentAccount->data, 'credentials.public_key');
            } else {
                $publicKey = config('app.sandbox.checkout_com.public_key');
            }

            $pendingPaymentId = CheckoutComOrderPaymentSuccess::make()->pendingPaymentId($order);

            return
                [
                    'label'                   => __('Online payments'),
                    'key'                     => 'credit_card',
                    'public_key'              => $publicKey,
                    'environment'             => app()->environment('production') ? 'production' : 'sandbox',
                    'locale'                  => $paymentAccountShop->shop->language->code,
                    'icon'                    => 'fal fa-credit-card-front',
                    'data'                    => $pendingPaymentId ? null : GetRetinaPaymentAccountShopCheckoutComData::run($order, $paymentAccountShop, $orderPaymentApiPoint),
                    'pending_payment_id'      => $pendingPaymentId,
                    'paypal_payment_pending'  => !$pendingPaymentId && CheckoutComOrderPaymentSuccess::make()->hasPayPalPaymentPendingPastWait($order),
                    'order_payment_api_point' => $orderPaymentApiPoint->ulid
                ];
        } elseif ($paymentAccountShop->type == PaymentAccountTypeEnum::BANK) {
            $bankData = [
                'bank_name'      => Arr::get($paymentAccountShop->paymentAccount->data, 'bank.name'),
                'account_number' => Arr::get($paymentAccountShop->paymentAccount->data, 'bank.account'),
                'iban'           => Arr::get($paymentAccountShop->paymentAccount->data, 'bank.iban'),
            ];

            $sortCode = Arr::get($paymentAccountShop->paymentAccount->data, 'bank.sort_code');
            if ($sortCode && str_starts_with(strtoupper((string) $bankData['iban']), 'GB')) {
                $bankData['sort_code'] = $sortCode;
            }

            $note = Arr::get($paymentAccountShop->data, 'note');
            if ($note) {
                $bankData['note']      = $note;
                $bankData['swift']     = Arr::get($paymentAccountShop->paymentAccount->data, 'bank.swift');
                $bankData['recipient'] = Arr::get($paymentAccountShop->paymentAccount->data, 'bank.recipient');
            }

            return
                [
                    'label' => __('Bank transfer'),
                    'key'   => 'bank_transfer',
                    'icon'  => 'fal fa-university',
                    'data'  => $bankData
                ];
        } elseif ($paymentAccountShop->type == PaymentAccountTypeEnum::PASTPAY) {

            $options = Arr::get($paymentAccountShop->data, 'charges.options', []);

            if (empty($options)) {
                return null;
            }

            if (!$order->customer->taxNumber) {
                return null;
            }

            if (blank(Arr::get($paymentAccountShop->paymentAccount->data, 'tax_number'))) {
                return null;
            }

            if (blank(trim(strip_tags((string) $paymentAccountShop->invoice_footer)))) {
                return null;
            }

            return
                [
                    'label' => __('Buy now pay later'),
                    'key'   => 'pastpay',
                    'icon'  => 'fal fa-hand-holding-usd',
                    'order_payment_api_point' => $orderPaymentApiPoint->ulid,
                    'data'  => [
                        'charges'      => $options
                    ]
                ];
        } elseif ($paymentAccountShop->type == PaymentAccountTypeEnum::CASH_ON_DELIVERY) {
            if (!in_array($order->deliveryAddress->country_id, Arr::get($paymentAccountShop->paymentAccount->data, 'countries', []))) {
                return null;
            }

            /** @var Charge $charge */
            $charge      = $order->shop->charges()->where('type', ChargeTypeEnum::COD)
                ->where('state', ChargeStateEnum::ACTIVE)
                ->first();
            $chargesInfo = $charge?->description;


            return
                [
                    'label'   => __('Cash on delivery'),
                    'key'     => 'cash_on_delivery',
                    'icon'    => 'fal fa-hand-holding-usd',
                    'content' => [
                        'charges' => $chargesInfo
                    ]

                ];
        }

        return null;
    }

}
