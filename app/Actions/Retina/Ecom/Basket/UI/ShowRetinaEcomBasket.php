<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 30-04-2025, Bali, Indonesia
 * GitHub: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Retina\Ecom\Basket\UI;

use App\Actions\CRM\Customer\CompanyIdLabels;
use App\Actions\Retina\SysAdmin\UpdateRetinaCustomer;
use App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp;
use App\Actions\Ordering\PreOrder\GetBasketPreOrders;
use App\Actions\Ordering\Order\GetOrderShippingOptions;
use App\Actions\Iris\Basket\GetBasketBonusStockPreview;
use App\Actions\Ordering\Order\GetVoucherData;
use App\Actions\Ordering\Order\UI\GetOrderDeliveryAddressManagement;
use App\Actions\Ordering\Order\Watcher\FixMiscalculatedTransactionAmounts;
use App\Actions\Ordering\Order\WithOrderForbiddenCountryCheck;
use App\Actions\Retina\Ecom\Basket\IndexRetinaUpcomingTransactions;
use App\Actions\Retina\Ecom\Orders\IndexRetinaEcomOrders;
use App\Actions\Traits\HasBasketDetails;
use App\Actions\Traits\InteractsWithOrderInBasket;
use App\Actions\Traits\WithBasketStockIssues;
use App\Actions\RetinaAction;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Http\Resources\Catalogue\ChargeResource;
use App\Http\Resources\Fulfilment\RetinaEcomBasketTransactionsResources;
use App\Http\Resources\Helpers\AddressResource;
use App\Http\Resources\Ordering\UpcomingTransactionsResource;
use App\Models\CRM\Customer;
use App\Models\Ordering\Order;
use App\Http\Resources\Sales\OrderResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowRetinaEcomBasket extends RetinaAction
{
    use IsOrder;
    use InteractsWithOrderInBasket;
    use HasBasketDetails;
    use WithOrderForbiddenCountryCheck;
    use WithBasketStockIssues;

    public function handle(Customer $customer): Order|null
    {
        if (!$customer->current_order_in_basket_id) {
            return null;
        }

        $order = $this->getOrderInBasket($customer);

        return FixMiscalculatedTransactionAmounts::run($order, true);
    }


    public function authorize(ActionRequest $request): bool
    {
        if ($this->shop->type === ShopTypeEnum::FULFILMENT) {
            return false;
        }

        return parent::authorize($request);
    }

    public function asController(ActionRequest $request): Order|null
    {
        $this->initialisation($request);

        return $this->handle($this->customer);
    }

    public function htmlResponse(Order|null $order): Response|RedirectResponse
    {
        $isOrder = $order instanceof Order;


        $basketPreOrders = $order ? GetBasketPreOrders::run($order) : null;

        if ($order) {
            $charges         = $this->getBasketCharges($order);
            $premiumDispatch = $charges['premium_dispatch'];
            $extraPacking    = $charges['extra_packing'];
            $insurance       = $charges['insurance'];
            $giftMessage     = $charges['gift_message'];
        } else {
            $premiumDispatch = null;
            $extraPacking    = null;
            $insurance       = null;
            $giftMessage     = null;
        }

        $grGifts = [
            'status'      => false,
            'is_eligible' => false,
            'gifts'       => []
        ];
        $orderBanStatus = [];
        if ($order) {
            $grGifts = $this->getGrGifts($order);
            $orderBanStatus = $this->isForbiddenDetailed($order);
        }

        \Sentry\traceMetrics()->count('visit.basket.ecom', 1, ['shop' => $this->shop->slug]);

        return Inertia::render(
            'Ecom/RetinaEcomBasket',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => __('Basket'),
                'pageHead'    => [
                    'title'      => __('Basket'),
                    'icon'       => 'fal fa-shopping-cart',
                    'afterTitle' => [
                        'label' => $order ? '#'.$order->reference : ''
                    ]
                ],

                'routes' => [
                    'select_products'  => [
                        'name'       => $isOrder ? 'retina.dropshipping.select_products_for_basket' : 'retina.dropshipping.select_products_for_empty_basket',
                        'parameters' => $isOrder ? [
                            'order' => $order->id
                        ] : [],
                    ],
                    'update_route'     => [
                        'name'       => 'retina.models.order.update',
                        'parameters' => [
                            'order' => $order?->id
                        ],
                        'method'     => 'patch'
                    ],
                    'submit_route'     => [
                        'name'       => 'retina.models.order.submit',
                        'parameters' => [
                            'order' => $order?->id
                        ],
                        'method'     => 'patch'
                    ],
                    'pay_with_balance' => [
                        'name'       => 'retina.models.order.pay_with_balance',
                        'parameters' => [
                            'order' => $order?->id
                        ],
                        'method'     => 'patch'
                    ],
                ],

                'upload_spreadsheet' => $isOrder ? [
                    'title'               => [
                        'label'       => __('Upload products'),
                        'information' => __('The list of column file').': code, quantity'
                    ],
                    'progressDescription' => __('Adding Products'),
                    'preview_template'    => [
                        'header' => ['code', 'quantity'],
                        'rows'   => [
                            [
                                'code'     => 'product-001',
                                'quantity' => '1'
                            ]
                        ]
                    ],
                    'upload_spreadsheet'  => [
                        'event'           => 'action-progress',
                        'channel'         => 'retina.personal.'.request()->user()->id,
                        'required_fields' => ['code', 'quantity'],
                        'template'        => [
                            'label' => __('Download template (.xlsx)')
                        ],
                        'route'           => [
                            'upload'   => [
                                'name'       => 'retina.models.order.transaction.upload',
                                'parameters' => [
                                    'order' => $order->id
                                ]
                            ],
                            'history'  => [
                                'name'       => 'retina.json.recent_uploads',
                                'parameters' => [
                                    'order' => $order->slug
                                ]
                            ],
                            'download' => [
                                'name'       => 'retina.ecom.order_upload_templates',
                                'parameters' => []
                            ],
                        ],
                    ]
                ] : null,

                'is_basket_created'     => (bool) $order,

                'voucher' => $order ? GetVoucherData::run($order->offer_voucher_id, $order->customer_id) : null,
                'bonus_stock' => $order ? GetBasketBonusStockPreview::run($order) : [],
                'order'   => $order ? OrderResource::make($order)->resolve() : null,
                'summary' => $order
                    ? $this->getOrderBoxStats($order)
                    : [
                        'order_summary' => [
                            [
                                [
                                    'label'       => __('Products'),
                                    'quantity'    => 0,
                                    'price_base'  => 'Multiple',
                                    'price_total' => 0
                                ],
                            ],
                            [
                                [
                                    'label'       => __('Charges'),
                                    'information_icon' => $this->smallOrderChargeInformation($this->shop),
                                    'information_icon_button' => 'fal fa-info-circle',
                                    'price_total' => 0
                                ],
                                [
                                    'label'       => __('Shipping'),
                                    'information' => '',
                                    'price_total' => 0
                                ]
                            ],
                            [
                                [
                                    'label'       => __('Net'),
                                    'information' => '',
                                    'price_total' => 0
                                ],
                            ],
                            [
                                [
                                    'label'       => __('Total'),
                                    'price_total' => 0
                                ],
                            ],
                        ]
                    ],

                'is_forbidden_delivery'    => data_get($orderBanStatus, 'delivery', false),
                'is_forbidden_billing'  => data_get($orderBanStatus, 'billing', false),

                'charges' => [
                    'premium_dispatch' => $premiumDispatch ? ChargeResource::make($premiumDispatch)->toArray(request()) : null,
                    'extra_packing'    => $extraPacking ? ChargeResource::make($extraPacking)->toArray(request()) : null,
                    'insurance'        => $insurance ? ChargeResource::make($insurance)->toArray(request()) : null,
                    'gift_message'     => $giftMessage ? ChargeResource::make($giftMessage)->toArray(request()) : null,
                ],

                'upcoming_transactions' => UpcomingTransactionsResource::collection(IndexRetinaUpcomingTransactions::run($this->customer)),
                'dic_request'           => request()->user()?->is_root && UpdateRetinaCustomer::lacksDicForEInvoices($this->customer) ? [
                    'customer_id' => $this->customer->id,
                    'dic'         => UpdateRetinaCustomer::dicFor($this->customer),
                ] : null,

                'eu_vat_offer'          => request()->user()?->is_root && ($euVatOffer = CompanyIdLabels::basketEuVatOffer($order?->customer ?? $this->customer, $order))
                    ? ['customer_id' => $this->customer->id, ...$euVatOffer]
                    : null,

                'contact_address'    => $order ? AddressResource::make($order->customer->address)->getArray() : null,
                'address_management' => $order ? GetOrderDeliveryAddressManagement::run(order: $order, isRetina: true) : [],
                'balance'            => $this->customer->balance,
                'whatsapp_newsletter' => [
                    'is_subscribed' => (bool) $this->customer->comms?->is_subscribed_to_whatsapp_newsletter,
                    'label'         => Arr::get($this->shop->settings, 'registration.whatsapp_newsletter_label')
                        ?? __('Opt in to receive our newsletter and offers via WhatsApp.'),
                    'update_route'  => [
                        'name'       => 'retina.models.customer_comms.update',
                        'parameters' => ['customerComms' => $this->customer->comms?->id],
                    ],
                ],
                'whatsapp_notifications' => SendCustomerNotificationWhatsapp::make()->canOfferOptIn($this->customer) ? [
                    'is_subscribed' => (bool) $this->customer->comms?->is_subscribed_to_whatsapp_notifications,
                    'label'         => __('Send me WhatsApp updates about my orders and membership (order confirmation, dispatch, tracking and Gold status).'),
                    'update_route'  => [
                        'name'       => 'retina.models.customer_comms.update',
                        'parameters' => ['customerComms' => $this->customer->comms?->id],
                    ],
                ] : null,
                'shipping_options'   => $order ? GetOrderShippingOptions::run($order) : null,
                'select_shipper_route' => $order ? [
                    'name'       => 'retina.models.order.select_shipper',
                    'parameters' => ['order' => $order->id],
                    'method'     => 'patch'
                ] : null,
                'is_in_basket'       => true,
                'total_to_pay'       => $order ? round(max(0, $order->total_amount - $order->payment_amount - $order->customer->balance), 2) : 0,
                'total_products'     => $order ? $order->transactions->whereIn('model_type', ['Product', 'Service'])->count() : 0,
                'transactions'       => $order ? RetinaEcomBasketTransactionsResources::collection(IndexBasketTransactions::run($order)) : null,
                'gr_gifts'           => $grGifts,
                'missed_offers'      => $order ? $this->getMissedOffers($order) : [],
                'stock_issues'       => $order ? $this->getBasketStockIssues($order, $basketPreOrders) : ['low_stock' => [], 'out_of_stock' => []],
                'pre_orders'         => $basketPreOrders,
            ]
        )->table(
            IndexBasketTransactions::make()->tableStructure()
        );
    }

    public function getBreadcrumbs(): array
    {
        return
            array_merge(
                IndexRetinaEcomOrders::make()->getBreadcrumbs(),
                [
                ]
            );
    }
}
