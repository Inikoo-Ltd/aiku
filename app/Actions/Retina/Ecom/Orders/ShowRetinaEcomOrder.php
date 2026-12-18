<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 28 Aug 2025 14:56:22 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Ecom\Orders;

use App\Actions\Ordering\Order\UI\ClearCancelledOrderSummary;
use App\Actions\Ordering\Order\UpdateOrderIsShippingTBC;
use App\Actions\CRM\CustomerClaim\GetCustomerClaimForm;
use App\Actions\GoodsIn\ReturnDeliveryNote\GetCustomerReturnForm;
use App\Actions\Ordering\PreOrder\GetPreOrderShowcase;
use App\Actions\Ordering\Order\UI\GetOrderDeliveryAddressManagement;
use App\Actions\Ordering\Order\UI\ShowOrder;
use App\Actions\Ordering\Transaction\UI\IndexNonProductItems;
use App\Actions\Ordering\Transaction\UI\IndexTransactions;
use App\Actions\Retina\UI\Layout\GetPlatformLogo;
use App\Actions\RetinaAction;
use App\Enums\UI\Ordering\RetinaOrderTabsEnum;
use App\Helpers\NaturalLanguage;
use App\Http\Resources\Accounting\PaymentsResource;
use App\Http\Resources\CRM\CustomerResource;
use App\Http\Resources\Dispatching\RetinaShipmentsResource;
use App\Http\Resources\Helpers\AddressResource;
use App\Http\Resources\Helpers\CurrencyResource;
use App\Http\Resources\Ordering\NonProductItemsResource;
use App\Http\Resources\Ordering\TransactionsResource;
use App\Http\Resources\Sales\OrderResource;
use App\Enums\Catalogue\Review\ReviewScopeEnum;
use App\Models\Helpers\Address;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\Reviews\Review;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use App\Enums\Ordering\Order\OrderStateEnum;
use Illuminate\Support\Facades\DB;
use App\Actions\Ordering\Order\UI\IndexAllReviewsInOrder;
use App\Http\Resources\Ordering\RetinaOrderReviewListResource;
use Illuminate\Support\Arr;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;

class ShowRetinaEcomOrder extends RetinaAction
{
    use \App\Actions\Traits\WithLineTaxCategories;
    use GetPlatformLogo;

    public function handle(Order $order): Order
    {
        return $order;
    }

    public function authorize(ActionRequest $request): bool
    {
        $order = $request->route('order');
        if ($order->customer_id == $this->customer->id) {
            return true;
        }

        return false;
    }

    public function asController(Order $order, ActionRequest $request): Order
    {
        $this->initialisation($request)->withTab(RetinaOrderTabsEnum::values());

        return $this->handle($order);
    }


    public function htmlResponse(Order $order, ActionRequest $request): Response
    {
        $finalTimeline = ShowOrder::make()->getOrderTimeline($order);


        $nonProductItems = NonProductItemsResource::collection(IndexNonProductItems::run($order));

        $reviewsEnabled       = (bool) data_get($order->shop->settings, 'reviews.enabled', false);
        $hoursAfterDispatched = (int) data_get($order->shop->settings, 'reviews.data.hours_after_dispatched', 24);
        $reviewAvailable      = $reviewsEnabled
            && $order->state === OrderStateEnum::DISPATCHED
            && $order->dispatched_at !== null
            && now()->diffInHours($order->dispatched_at, false) <= -$hoursAfterDispatched;
        $hasReviews           = $reviewAvailable && Review::where('order_id', $order->id)->exists();

        $action = $reviewAvailable ? [
            [
                'type'    => 'button',
                'style'   => '',
                'tooltip' => __('Review your order and let us know how we can improve our service'),
                'label'   => __('Review order'),
                'icon'    => 'fal fa-stars',
                'route'   => [
                    'name'       => 'retina.ecom.orders.review',
                    'parameters' => [
                        'order' => $order->slug,
                    ],
                ],
            ],
        ] : [];

        $this->tab = $this->tab ?: RetinaOrderTabsEnum::TRANSACTIONS->value;




        return Inertia::render(
            'Ecom/RetinaEcomOrder',
            [
                'claim'       => GetCustomerClaimForm::accountButton($order, $request->boolean('claim')),
                'customer_return' => GetCustomerReturnForm::forOrder($order),
                'title'       => __('order') . ' #' . $order->reference,
                'breadcrumbs' => $this->getBreadcrumbs($order),
                'pageHead'    => [
                    'title'   => $order->reference,
                    'model'   => __('Order'),
                    'icon'    => [
                        'icon'  => 'fal fa-shopping-basket',
                        'title' => __('Order')
                    ],
                    'actions' => $action,
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => $hasReviews
                        ? RetinaOrderTabsEnum::navigation()
                        : RetinaOrderTabsEnum::navigationExcept([RetinaOrderTabsEnum::REVIEWS]),
                ],

                'routes'        => [
                    'update_route'        => [
                        'name'       => 'retina.models.order.update',
                        'parameters' => [
                            'order' => $order->id
                        ],
                        'method'     => 'patch'
                    ],
                    'submit_route'        => [
                        'name'       => 'retina.models.order.submit',
                        'parameters' => [
                            'order' => $order->id
                        ],
                        'method'     => 'patch'
                    ],
                    'route_to_pay_unpaid' => [
                        'name'       => 'retina.json.get_checkout_com_token_to_pay_order',
                        'parameters' => [
                            'order' => $order->id,
                        ],
                    ],


                ],
                'summary'       => $this->getOrderBoxStats($order),


                'address_management' => GetOrderDeliveryAddressManagement::run(order: $order, isRetina: true),
                'timelines'          => $finalTimeline,
                'balance'            => $this->customer->balance,
                'currency'           => CurrencyResource::make($order->currency)->toArray(request()),
                'data'               => OrderResource::make($order),
                'pre_order'          => $order->preOrder ? GetPreOrderShowcase::run($order->preOrder) : null,
                'split_pre_order'    => $order->splitPreOrder ? [
                    'reference' => $order->splitPreOrder->order->reference,
                    'slug'      => $order->splitPreOrder->order->slug,
                ] : null,
                'review_settings'    => Arr::get($order->shop->settings, 'reviews'),
                'is_notes_editable'  => false,  // TODO: make it dynamic, only disable on 'after' state
                'review_reactions'   => [
                    'likes'     => $this->customer->likeReactions,
                    'dislikes'  => $this->customer->dislikeReactions,
                ],
                RetinaOrderTabsEnum::TRANSACTIONS->value => $this->tab == RetinaOrderTabsEnum::TRANSACTIONS->value ?
                    fn () => TransactionsResource::collection(IndexTransactions::run(parent: $order, prefix: RetinaOrderTabsEnum::TRANSACTIONS->value))
                    : Inertia::optional(fn () => TransactionsResource::collection(IndexTransactions::run(parent: $order, prefix: RetinaOrderTabsEnum::TRANSACTIONS->value))),

                RetinaOrderTabsEnum::REVIEWS->value => $this->tab == RetinaOrderTabsEnum::REVIEWS->value
                    ? fn () => RetinaOrderReviewListResource::collection(IndexAllReviewsInOrder::run(order: $order, customer: $this->customer, prefix: RetinaOrderTabsEnum::REVIEWS->value))->additional(['summary' => $this->getReviewSummary($order), 'settings' => $this->getReviewSettings($order)])
                    : Inertia::optional(fn () => RetinaOrderReviewListResource::collection(IndexAllReviewsInOrder::run(order: $order, customer: $this->customer, prefix: RetinaOrderTabsEnum::REVIEWS->value))->additional(['summary' => $this->getReviewSummary($order), 'settings' => $this->getReviewSettings($order)])),

            ]
        )
            ->table(
                IndexTransactions::make()->tableStructure(
                    parent: $order,
                    tableRows: $nonProductItems,
                    prefix: RetinaOrderTabsEnum::TRANSACTIONS->value
                )
            )
            ->table(
                IndexAllReviewsInOrder::make()->tableStructure(
                    prefix: RetinaOrderTabsEnum::REVIEWS->value
                )
            );
    }


    public function jsonResponse(Order $order): OrderResource
    {
        return new OrderResource($order);
    }

    private function getReviewSettings(Order $order): array
    {
        $settings = $order->shop->settings;

        return [
            'allow_reactions'       => (bool) data_get($settings, 'reviews.allow_reactions', true),
            'allow_reply_reactions' => (bool) data_get($settings, 'reviews.allow_reply_reactions', true),
        ];
    }

    private function getReviewSummary(Order $order): array
    {
        $reviewStats = Review::query()
            ->where('order_id', $order->id)
            ->selectRaw('scope, COUNT(*) as count, AVG(rating_main) as avg_rating, SUM(likes) as total_likes, SUM(dislikes) as total_dislikes')
            ->groupBy('scope')
            ->get()
            ->keyBy('scope');

        $totalProducts = Transaction::query()
            ->where('order_id', $order->id)
            ->where('model_type', 'Product')
            ->distinct('model_id')
            ->count('model_id');

        $totalFamilies = Transaction::query()
            ->where('order_id', $order->id)
            ->where('model_type', 'Product')
            ->whereNotNull('family_id')
            ->distinct('family_id')
            ->count('family_id');

        $overallAvg = Review::query()
            ->where('order_id', $order->id)
            ->avg('rating_main');

        return [
            'overall_review'       => (int) ($reviewStats->get(ReviewScopeEnum::ORDER->value)?->count ?? 0),
            'product_review'       => (int) ($reviewStats->get(ReviewScopeEnum::PRODUCT->value)?->count ?? 0),
            'total_product_review' => $totalProducts,
            'family_review'        => (int) ($reviewStats->get(ReviewScopeEnum::FAMILY->value)?->count ?? 0),
            'total_family_review'  => $totalFamilies,
            'average_review'       => $overallAvg ? round((float) $overallAvg, 1) : 0.0,
        ];
    }

    public function getBreadcrumbs(Order $order): array
    {
        return array_merge(
            IndexRetinaEcomOrders::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'retina.ecom.orders.show',
                            'parameters' => [
                                'order' => $order->slug
                            ]
                        ],
                        'label' => $order->reference,
                    ]
                ]
            ]
        );
    }

    public function getOrderBoxStats(Order $order): array
    {
        $roundedDiff = $order->amountStillToPay();

        $estWeight = ($order->estimated_weight ?? 0) / 1000;


        $invoicesData = [];

        foreach ($order->invoices as $invoice) {
            $routeShow = [
                'name'       => 'retina.ecom.invoices.show',
                'parameters' => [
                    'invoice' => $invoice->slug,
                ],
            ];

            $routeDownload = [
                'name'       => 'retina.ecom.invoices.pdf',
                'parameters' => [
                    'invoice' => $invoice->slug,
                ],
            ];

            $invoicesData[] = [
                'reference' => $invoice->reference,
                'routes'    => [
                    'show'     => $routeShow,
                    'download' => $routeDownload,
                ],
            ];
        }


        $deliveryNotes     = $order->deliveryNotes;
        $deliveryNotesData = [];

        if ($deliveryNotes) {
            foreach ($deliveryNotes as $deliveryNote) {
                $deliveryNotesData[] = [
                    'id'               => $deliveryNote->id,
                    'slug'             => $deliveryNote->slug,
                    'reference'        => $deliveryNote->reference,
                    'state'            => $deliveryNote->state->stateIcon()[$deliveryNote->state->value],
                    'has_packing_list' => in_array($deliveryNote->state, [DeliveryNoteStateEnum::PACKED, DeliveryNoteStateEnum::FINALISED, DeliveryNoteStateEnum::DISPATCHED]),
                    'shipments'        => $deliveryNote?->shipments ? RetinaShipmentsResource::collection($deliveryNote->shipments()->with('shipper')->get())->resolve() : null
                ];
            }
        }


        $numberOrders = DB::table('orders')->where('customer_id', $order->customer_id)
            ->whereNotIn('state', [
                OrderStateEnum::CANCELLED->value,
                OrderStateEnum::CREATING->value,
            ])->count();
        $numberOrders = $numberOrders + 1;

        return [
            'customer'         => array_merge(
                CustomerResource::make($order->customer)->getArray(),
                [
                    'addresses' => [
                        'delivery' => AddressResource::make($order->deliveryAddress ?? new Address()),
                        'billing'  => AddressResource::make($order->billingAddress ?? new Address())
                    ],
                    'route'     => [
                        'name'       => 'grp.org.shops.show.crm.customers.show',
                        'parameters' => [
                            'organisation' => $order->organisation->slug,
                            'shop'         => $order->shop->slug,
                            'customer'     => $order->customer->slug,
                        ]
                    ]
                ]
            ),
            'invoices'         => $invoicesData,
            'order_properties' => [
                'weight'                         => NaturalLanguage::make()->weight($order->estimated_weight),
                'customer_order_number'          => $numberOrders,
                'customer_order_ordinal'         => ordinal($numberOrders)." ".__('order'),
                'customer_order_ordinal_tooltip' => __('This is the nth order this customer has placed with this shop.')
            ],
            'delivery_notes'   => $deliveryNotesData,
            'products'         => [
                'payment'          => [
                    'routes'       => [
                        'fetch_payment_accounts' => [
                            'name'       => 'grp.json.shop.payment-accounts',
                            'parameters' => [
                                'shop' => $order->shop->slug
                            ]
                        ],
                        'submit_payment'         => [
                            'name'       => 'grp.models.order.payment.store',
                            'parameters' => [
                                'order' => $order->id
                            ]
                        ]

                    ],
                    'total_amount' => (float)$order->total_amount,
                    'paid_amount'  => (float)$order->payment_amount,
                    'pay_amount'   => $roundedDiff,
                    'pay_status'   => $order->pay_status,
                ],
                'estimated_weight' => $estWeight,
            ],

            'payments' => PaymentsResource::collection($order->payments)->toArray(request()),

            'order_summary' => ClearCancelledOrderSummary::run($order, [
                [
                    [
                        'label'       => __('Products'),
                        'quantity'    => $order->stats->number_item_transactions,
                        'price_base'  => 'Multiple',
                        'price_total' => $order->goods_amount
                    ],
                ],
                [
                    [
                        'label'       => __('Charges'),
                        'information' => '',
                        'price_total' => $order->charges_amount
                    ],
                    [
                        'label'       => __('Shipping'),
                        'information' => '',
                        'price_total' => $order->shipping_amount,
                        'is_tbc'      => UpdateOrderIsShippingTBC::make()->isAwaitingShippingAmount($order),
                    ],
                    ...((float)$order->amount_off != 0 ? [
                        [
                            'label'       => __('Amount off'),
                            'information' => '',
                            'price_total' => -$order->amount_off
                        ]
                    ] : []),
                ],
                [
                    [
                        'label'       => __('Net'),
                        'information' => '',
                        'price_total' => $order->net_amount
                    ],
                    ...$this->getOrderTaxRows($order),
                ],
                [
                    [
                        'label'       => __('Total'),
                        'price_total' => $order->total_amount
                    ],
                ],

                'currency' => CurrencyResource::make($order->currency),
            ]),
        ];
    }

}
