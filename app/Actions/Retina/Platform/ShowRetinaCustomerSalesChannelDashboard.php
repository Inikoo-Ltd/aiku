<?php

/*
 * author Arya Permana - Kirin
 * created on 08-05-2025-15h-01m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Retina\Platform;

use App\Actions\Retina\Dropshipping\CustomerSalesChannel\UI\IndexRetinaDropshippingCustomerSalesChannels;
use App\Actions\Retina\UI\Layout\GetPlatformLogo;
use App\Actions\RetinaAction;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Http\Resources\CRM\RetinaCustomerSalesChannelResource;
use App\Http\Resources\Dropshipping\EbayOverseasWarehousePolicy;
use App\Models\Dropshipping\CustomerSalesChannel;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowRetinaCustomerSalesChannelDashboard extends RetinaAction
{
    use GetPlatformLogo;

    public function authorize(ActionRequest $request): bool
    {
        $customerSalesChannel = $request->route('customerSalesChannel');
        if ($customerSalesChannel->customer_id == $this->customer->id) {
            return true;
        }

        return false;
    }

    public function asController(CustomerSalesChannel $customerSalesChannel, ActionRequest $request): CustomerSalesChannel
    {
        $this->initialisation($request);

        return $customerSalesChannel;
    }

    public function htmlResponse(CustomerSalesChannel $customerSalesChannel): Response
    {
        $title = __('Channel Dashboard');

        $step     = [];
        $timeline = null;

        $renderPage = $customerSalesChannel->platform->type == PlatformTypeEnum::MANUAL ? 'Dropshipping/Platform/PlatformManualDashboard' : 'Dropshipping/Platform/PlatformDashboard';

        $isFulfilment = $this->shop->type == ShopTypeEnum::FULFILMENT;

        $canConnectToPlatform = $customerSalesChannel->can_connect_to_platform;
        $existInPlatform = $customerSalesChannel->exist_in_platform;
        $platformStatus = $customerSalesChannel->platform_status;

        $isClosed = $customerSalesChannel->status == CustomerSalesChannelStatusEnum::CLOSED;

        if ($isClosed) {
            $canConnectToPlatform = false;
            $existInPlatform = false;
            $platformStatus = false;
        }

        $isShowActions = !$isClosed;

        return Inertia::render($renderPage, [
            'title'                   => $title,
            'breadcrumbs'             => $this->getBreadcrumbs($customerSalesChannel),
            'pageHead'                => [

                'title'   => $customerSalesChannel->name ?? $customerSalesChannel->reference,
                'model'   => $customerSalesChannel->platform->name,
                'icon'    => [
                    'icon'          => ['fal', 'fa-code-branch'],
                    'icon_rotation' => 90,
                    'title'         => $title
                ],
                'actions' => [
                    $isShowActions && $customerSalesChannel->platform->type == PlatformTypeEnum::MANUAL ? [
                        'type'  => 'button',
                        'style' => 'tertiary',
                        'label' => __('API'),
                        'icon'  => 'fal fa-plug',
                        'key'   => 'api',
                        'route' => [
                            'name'       => $isFulfilment ? 'retina.fulfilment.dropshipping.customer_sales_channels.api.dashboard' : 'retina.dropshipping.customer_sales_channels.api.dashboard',
                            'parameters' => [
                                'customerSalesChannel' => $customerSalesChannel->slug,
                            ],
                            'method'     => 'get'
                        ]
                    ] : [],
                    $isShowActions ? [
                        'type'  => 'button',
                        'style' => 'edit',
                        'label' => __('Edit'),
                        'route' => [
                            'name'       => $isFulfilment ? 'retina.fulfilment.dropshipping.customer_sales_channels.edit' : 'retina.dropshipping.customer_sales_channels.edit',
                            'parameters' => [
                                'customerSalesChannel' => $customerSalesChannel->slug,
                            ],
                            'method'     => 'get'
                        ]
                    ] : []
                ]

            ],
            'timeline'                => $timeline,
            'headline'                => [
                'title'       => __('Manual/API order management'),
                'description' => '<p><span>First, add desired products to your </span><strong>My Products</strong><span> using the </span><strong>Add Products</strong><span> button. When an order comes in, find the client under the </span><strong>Clients</strong><span> tab (add them if new), then click </span><strong>Create Order.</strong><span> Finally, enter product codes and quantities to complete the order.</span></p>'
            ],
            'portfolios_count'        => $customerSalesChannel->number_portfolios,
            'customer_sales_channel'  => RetinaCustomerSalesChannelResource::make($customerSalesChannel)->toArray(request()),
            'platform'                => $customerSalesChannel->platform,
            'platform_logo'           => $this->getPlatformLogo($customerSalesChannel->platform->code),
            'platformData'            => $this->getPlatformData($customerSalesChannel),
            'can_connect_to_platform' => $canConnectToPlatform,
            'exist_in_platform'       => $existInPlatform,
            'platform_status'         => $platformStatus,
            'deleted_notice'          => $isClosed ? [
                'create_route' => [
                    'name'       => $isFulfilment ? 'retina.fulfilment.dropshipping.customer_sales_channels.create' : 'retina.dropshipping.customer_sales_channels.create',
                    'parameters' => [],
                ]
            ] : null,
            'fetch_orders_route'      => $customerSalesChannel->platform->type == PlatformTypeEnum::MANUAL ? null : [
                'name'       => 'retina.models.customer_sales_channel.fetch_orders',
                'parameters' => [
                    'customerSalesChannel' => $customerSalesChannel->id,
                ],
                'method'     => 'post',
            ],
            'stock_update_notice'     => $customerSalesChannel->platform->type == PlatformTypeEnum::MANUAL ? null : [
                'enabled'    => (bool)$customerSalesChannel->stock_update,
                'edit_route' => [
                    'name'       => $isFulfilment ? 'retina.fulfilment.dropshipping.customer_sales_channels.edit' : 'retina.dropshipping.customer_sales_channels.edit',
                    'parameters' => [
                        'customerSalesChannel' => $customerSalesChannel->slug,
                        'section'              => '1'
                    ]
                ]
            ],
            'shopify_permission_notice' => $customerSalesChannel->platform->type == PlatformTypeEnum::SHOPIFY
                && Arr::get($customerSalesChannel->user?->data, 'delivery_profile.missing_shipping_scope') === true ? [
                    'url' => route('pupil.authenticate', ['shop' => $customerSalesChannel->user->name]),
                ] : null,
            'ebay_registration_notice' => $customerSalesChannel->platform->type == PlatformTypeEnum::EBAY
                && Arr::get($customerSalesChannel->user?->data, 'seller_registration_completed') === false,
            'ebay_seller_notice'      => $customerSalesChannel->platform->type == PlatformTypeEnum::EBAY && !in_array('ebay_seller', Arr::get($customerSalesChannel->settings, 'dismissed_notices', [])) ? [
                'dismiss_route' => [
                    'name'       => 'retina.models.customer_sales_channel.dismiss_notice',
                    'parameters' => [
                        'customerSalesChannel' => $customerSalesChannel->id
                    ]
                ]
            ] : null,
            'pricing_notice'          => $customerSalesChannel->platform->type == PlatformTypeEnum::EBAY ? [
                'mode' => Arr::get($customerSalesChannel->settings, 'do_not_update_prices')
                    ? 'manual'
                    : (in_array(Arr::get($customerSalesChannel->settings, 'pricing.type'), ['percent', 'fixed'])
                        ? 'all_products'
                        : 'none'),
                'pricing_type'  => Arr::get($customerSalesChannel->settings, 'pricing.type'),
                'pricing_value' => Arr::get($customerSalesChannel->settings, 'pricing.value'),
                'number_not_following' => $customerSalesChannel->portfolios()->where('status', true)->where('settings->pricing_opt_out', true)->count(),
                'edit_route' => [
                    'name'       => $isFulfilment ? 'retina.fulfilment.dropshipping.customer_sales_channels.edit' : 'retina.dropshipping.customer_sales_channels.edit',
                    'parameters' => [
                        'customerSalesChannel' => $customerSalesChannel->slug,
                        'section'              => '2'
                    ]
                ]
            ] : null,
            'ebay_warehouse_policy_msg'    => [
                'show_msg' => $this->customerSalesChannel->platform->type == PlatformTypeEnum::EBAY ? EbayOverseasWarehousePolicy::isAffected($this->customer->deliveryAddress->country_code) : false,
                'customer_country' => $this->customer->deliveryAddress->country->name
            ],

            'error_captcha' => Arr::get($customerSalesChannel->user?->data ?? [], 'error_data'),

            'step'                    => $step
        ]);
    }

    public function getPlatformData(CustomerSalesChannel $customerSalesChannel): array
    {
        $stats = [];

        $isFulfilment = $this->shop->type == ShopTypeEnum::FULFILMENT;

        $isManual = $customerSalesChannel->platform->type == PlatformTypeEnum::MANUAL;

        $stats['orders'] = [
            'label'       => __('Orders'),
            'icon'        => 'fal fa-shopping-cart',
            'count'       => $customerSalesChannel->number_orders,
            'description' => __('total orders'),
            'route'       => [
                'name'       => $isFulfilment ? 'retina.fulfilment.dropshipping.customer_sales_channels.orders.index' : 'retina.dropshipping.customer_sales_channels.orders.index',
                'parameters' => [
                    'customerSalesChannel' => $customerSalesChannel->slug,
                ]
            ]
        ];

        if ($isManual) {
            $stats['clients'] = [
                'label'       => __('Clients'),
                'icon'        => 'fal fa-user-friends',
                'count'       => $customerSalesChannel->number_customer_clients,
                'description' => __('total clients'),
                'route'       => [
                    'name'       => $isFulfilment ? 'retina.fulfilment.dropshipping.customer_sales_channels.client.index' : 'retina.dropshipping.customer_sales_channels.client.index',
                    'parameters' => [
                        'customerSalesChannel' => $customerSalesChannel->slug,
                    ]
                ]
            ];
        }

        $stats['portfolios'] = [
            'label'       => __('Products'),
            'icon'        => 'fal fa-cube',
            'count'       => $customerSalesChannel->number_portfolios,
            'description' => __('total products'),
            'route'       => [
                'name'       => $isFulfilment ? 'retina.fulfilment.dropshipping.customer_sales_channels.portfolios.index' : 'retina.dropshipping.customer_sales_channels.portfolios.index',
                'parameters' => [
                    'customerSalesChannel' => $customerSalesChannel->slug,
                ]
            ]
        ];

        return $stats;
    }

    public function getBreadcrumbs(CustomerSalesChannel $customerSalesChannel): array
    {
        return
            array_merge(
                IndexRetinaDropshippingCustomerSalesChannels::make()->getBreadcrumbs(),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'retina.dropshipping.customer_sales_channels.show',
                                'parameters' => [$customerSalesChannel->slug]
                            ],
                            'label' => $customerSalesChannel->name.' ('.$customerSalesChannel->platform->type->labels()[$customerSalesChannel->platform->type->value].')',
                        ]
                    ]
                ]
            );
    }
}
