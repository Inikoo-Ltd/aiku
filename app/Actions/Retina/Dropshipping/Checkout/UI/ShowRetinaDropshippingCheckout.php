<?php

/*
 * author Arya Permana - Kirin
 * created on 14-05-2025-14h-16m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Retina\Dropshipping\Checkout\UI;

use App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint;
use App\Actions\Ordering\Order\CaptureOrderGoogleAnalyticsClient;
use App\Actions\Web\WebsiteConversionEvent\RecordOrderCheckoutConversionEvent;
use App\Actions\Ordering\PreOrder\GetOrderAmountToPayNow;
use App\Actions\Ordering\PreOrder\GetBasketPreOrders;
use App\Actions\Accounting\OrderPaymentApiPoint\StoreOrderPaymentApiPoint;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\GetOrderInsertsWithoutArtwork;
use App\Enums\Ordering\Order\OrderStateEnum;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use App\Actions\Accounting\Traits\CalculatesPaymentWithBalance;
use App\Actions\Ordering\Order\Watcher\FixMiscalculatedTransactionAmounts;
use App\Actions\Ordering\Order\WithOrderForbiddenCountryCheck;
use App\Actions\Retina\Dropshipping\Orders\ShowRetinaDropshippingBasket;
use App\Actions\Retina\Ecom\Basket\UI\IsOrder;
use App\Actions\Retina\GetRetinaPaymentMethods;
use App\Actions\Retina\UI\Dashboard\ShowRetinaDashboard;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Actions\Traits\WithBasketStockIssues;
use App\Http\Resources\Sales\OrderResource;
use App\Models\CRM\Customer;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowRetinaDropshippingCheckout extends RetinaAction
{
    use IsOrder;
    use CalculatesPaymentWithBalance;
    use WithOrderForbiddenCountryCheck;
    use WithBasketStockIssues;
    use WithRetinaCustomerOwnedRouteModels;

    public function handle(Order $order, Customer $customer): array
    {
        if ($this->isForbidden($order)) {
            abort(403, __('Order billing or delivery address is marked as forbidden'));
        }


        $insertsWithoutArtwork = GetOrderInsertsWithoutArtwork::run($order);
        $chosenPickupPoint     = data_get($order->data, UpdateOrderPacketaPickupPoint::DATA_KEY);
        $pickupPointError      = $chosenPickupPoint ? UpdateOrderPacketaPickupPoint::make()->getPointError($order, $chosenPickupPoint) : null;

        if ($insertsWithoutArtwork || $pickupPointError) {
            $notification = $pickupPointError ? null : [
                'status'      => 'error',
                'title'       => __('Insert file missing'),
                'description' => __('Upload the file for :inserts before checking out.', [
                    'inserts' => implode(', ', $insertsWithoutArtwork),
                ]),
            ];

            if ($order->customerSalesChannel) {
                return [
                    'redirect' => true,
                    'route'    => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.basket.show',
                        'parameters' => [
                            'customerSalesChannel' => $order->customerSalesChannel->slug,
                            'order'                => $order->slug,
                        ],
                    ],
                    'notification' => $notification,
                ];
            }

            return [
                'redirect'     => true,
                'route'        => ['name' => 'retina.dashboard.show', 'parameters' => []],
                'notification' => $notification,
            ];
        }

        $orderPaymentApiPoint = StoreOrderPaymentApiPoint::run($order);

        $order = FixMiscalculatedTransactionAmounts::run($order, true);

        /** Priced at the moment the amount to pay is derived: see ShowRetinaEcomCheckout. */
        CalculateOrderTotalAmounts::make()->handle($order, forceRecalculate: true);
        $order->refresh();

        $paymentMethods = GetRetinaPaymentMethods::run($order, $orderPaymentApiPoint);

        return [
            'order'          => $order,
            'paymentMethods' => $paymentMethods,
            'balance'        => $customer->balance,
        ];
    }


    public function asController(Order $order, ActionRequest $request): array|RedirectResponse
    {
        $this->initialisation($request);

        /** An order that already left the basket must never show a payment form again: a stale
         * tab or revisited URL would let the customer charge their card for a paid order */
        if ($order->state != OrderStateEnum::CREATING) {
            $notification = [
                'status'  => 'success',
                'title'   => __('Order already submitted'),
                'message' => __('This order has already been submitted and cannot be paid again.'),
            ];

            if ($order->customerSalesChannel) {
                return [
                    'redirect' => true,
                    'route' => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.orders.show',
                        'parameters' => [
                            'customerSalesChannel' => $order->customerSalesChannel->slug,
                            'order'                => $order->slug
                        ]
                    ],
                    'notification' => $notification
                ];
            }

            return [
                'redirect' => true,
                'route' => [
                    'name'       => 'retina.dashboard.show',
                    'parameters' => []
                ],
                'notification' => $notification
            ];
        }

        CaptureOrderGoogleAnalyticsClient::run($order, $request);
        RecordOrderCheckoutConversionEvent::run($order, $request);

        return $this->handle($order, $this->customer);
    }

    public function htmlResponse(array $checkoutData): Response|RedirectResponse
    {
        if (Arr::get($checkoutData, 'redirect') === true) {
            $redirect = Redirect::route(Arr::get($checkoutData, 'route.name'), Arr::get($checkoutData, 'route.parameters'));

            return Arr::get($checkoutData, 'notification') ? $redirect->with('notification', Arr::get($checkoutData, 'notification')) : $redirect;
        }

        /** @var Order $order */
        $order = Arr::get($checkoutData, 'order');

        $paymentAmounts = $this->calculatePaymentWithBalance(
            GetOrderAmountToPayNow::run($order),
            $this->customer->balance
        );

        $toPay = $paymentAmounts['total'];
        $toPayByBalance = $paymentAmounts['by_balance'];
        $toPayByOther = $paymentAmounts['by_other'];

        \Sentry\traceMetrics()->count('visit.checkout.ds', 1, ['shop' => $this->shop->slug]);

        return Inertia::render(
            'Dropshipping/RetinaDropshippingCheckout',
            [
                'breadcrumbs'    => $this->getBreadcrumbs($order),
                'title'          => __('Checkout'),
                'pageHead'    => [
                    'title'      => $order->reference,
                    'model'      => __('Checkout'),
                ],
                'order'          => OrderResource::make($order)->resolve(),
                'box_stats'      => ShowRetinaDropshippingBasket::make()->getDropshippingBasketBoxStats($order),
                'stock_issues'   => $this->getBasketStockIssues($order, $basketPreOrders = GetBasketPreOrders::run($order)),
                'pre_orders'     => $basketPreOrders,
                'paymentMethods' => Arr::get($checkoutData, 'paymentMethods'),
                'balance'        => $this->customer->balance,
                'total_amount'   => $order->total_amount,
                'currency_code'  => $order->currency->code,
                'to_pay_data'    => [
                    'total'      => $toPay,
                    'by_balance' => $toPayByBalance,
                    'by_other'   => $toPayByOther

                ],
                'routes'         => [
                    'pay_with_balance' => [
                        'name'       => 'retina.models.order.pay_with_balance',
                        'parameters' => [
                            'order' => $order->id
                        ],
                        'method'     => 'patch'
                    ],
                    'back_to_basket' => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.basket.show',
                        'parameters' => [
                            'customerSalesChannel' => $order->customerSalesChannel->slug,
                            'order'                => $order->slug
                        ]
                    ]
                ]
            ]
        );
    }

    public function getBreadcrumbs(Order $order): array
    {
        return
            array_merge(
                ShowRetinaDashboard::make()->getBreadcrumbs(),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'retina.dropshipping.checkout.show',
                                'parameters' => [
                                    'order' => $order->slug
                                ]
                            ],
                            'label' => __('Checkout'),
                        ]
                    ]
                ]
            );
    }
}
