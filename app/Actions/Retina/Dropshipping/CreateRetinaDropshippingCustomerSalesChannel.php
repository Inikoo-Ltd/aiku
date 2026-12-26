<?php

/*
 * Author: Vika Aqordi <aqordivika@yahoo.co.id>
 * Created on: 19-08-2024, Bali, Indonesia
 * Github: https://github.com/aqordeon
 * Copyright: 2024
 *
*/

namespace App\Actions\Retina\Dropshipping;

use App\Actions\Dropshipping\Allegro\User\AuthenticateAllegroAccount;
use App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel;
use App\Actions\Dropshipping\ShopifyUser\ClaimShopifyUser;
use App\Actions\Dropshipping\Tiktok\User\AuthenticateTiktokAccount;
use App\Actions\Dropshipping\Wix\User\AuthenticateWixAccount;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\UI\IndexRetinaDropshippingCustomerSalesChannels;
use App\Actions\RetinaAction;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\CRM\Customer;
use App\Models\Helpers\Language;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class CreateRetinaDropshippingCustomerSalesChannel extends RetinaAction
{
    public function asController(ActionRequest $request): ActionRequest
    {
        $this->initialisation($request);

        return $request;
    }

    public function htmlResponse(ActionRequest $request): Response
    {
        $customer = $this->customer;

        $title = __('Create Channels');

        return Inertia::render(
            'Dropshipping/DropshippingCreateChannel',
            [
                'breadcrumbs'        => $this->getBreadcrumbs(
                    $request->route()->originalParameters()
                ),
                'title'              => $title,
                'pageHead'           => [
                    'title'         => $title,
                    'icon'          => 'fal fa-code-branch',
                    'icon_rotation' => 90,
                ],
                'channel_steps'      => [
                    'ebay'        => [__('Account name'), __('Auth Key'), __('Listing Profile Confirmation')],
                    'woocommerce' => [__('Account name'), __('Auth Key'), __('Connected')],
                    'tiktok'      => [__('Auth Key'), __('Business Accounts'), __('Connected')],
                ],
                'shopify_url'        => '.'.config('shopify-app.my_shopify_domain'),
                'channelLanguage'    => $this->channelLanguage($customer),
                'unlinkRoute'        => [
                    'name'       => 'retina.dropshipping.platform.shopify_user.delete',
                    'parameters' => [],
                    'method'     => 'delete'
                ],
                'fetchCustomerRoute' => [
                    'name'       => 'retina.dropshipping.customer_clients.fetch',
                    'parameters' => []
                ],
                'connectRoute'       => $customer->shopifyUser ? [
                    'url' => ClaimShopifyUser::make()->authenticateUrl($customer, $customer->shopifyUser->name)
                ] : null,
                'total_channels'     => [
                    'manual'      => DB::table('customer_sales_channels')->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)->where('customer_id', $customer->id)->leftJoin('platforms', 'platforms.id', 'customer_sales_channels.platform_id')->where('platforms.type', PlatformTypeEnum::MANUAL->value)->count(),
                    'shopify'     => DB::table('customer_sales_channels')->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)->where('customer_id', $customer->id)->leftJoin('platforms', 'platforms.id', 'customer_sales_channels.platform_id')->where('platforms.type', PlatformTypeEnum::SHOPIFY->value)->count(),
                    'tiktok'      => DB::table('customer_sales_channels')->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)->where('customer_id', $customer->id)->leftJoin('platforms', 'platforms.id', 'customer_sales_channels.platform_id')->where('platforms.type', PlatformTypeEnum::TIKTOK->value)->count(),
                    'woocommerce' => DB::table('customer_sales_channels')->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)->where('customer_id', $customer->id)->leftJoin('platforms', 'platforms.id', 'customer_sales_channels.platform_id')->where('platforms.type', PlatformTypeEnum::WOOCOMMERCE->value)->count(),
                    'ebay'        => DB::table('customer_sales_channels')->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)->where('customer_id', $customer->id)->leftJoin('platforms', 'platforms.id', 'customer_sales_channels.platform_id')->where('platforms.type', PlatformTypeEnum::EBAY->value)->count(),
                    'allegro'     => DB::table('customer_sales_channels')->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)->where('customer_id', $customer->id)->leftJoin('platforms', 'platforms.id', 'customer_sales_channels.platform_id')->where('platforms.type', PlatformTypeEnum::ALLEGRO->value)->count(),
                    'wix'         => DB::table('customer_sales_channels')->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)->where('customer_id', $customer->id)->leftJoin('platforms', 'platforms.id', 'customer_sales_channels.platform_id')->where('platforms.type', PlatformTypeEnum::WIX->value)->count(),
                ],
                'tiktokAuth'         => [
                    'url'                    => AuthenticateTiktokAccount::make()->redirectToTikTok($customer)
                ],
                'wixAuth'            => [
                    'isActive' => (bool) config('services.wix.app_id'),
                    'url'      => AuthenticateWixAccount::make()->redirectToWix($customer)
                ],
                'allegroAuth'         => [
                    'isActive'               => $this->website->domain !== 'aw-dropship.com',
                    'url'                    => AuthenticateAllegroAccount::make()->redirectToAllegro($customer)
                ],
                'type_shopify'       => [
                    'shopify_url'  => '.'.config('shopify-app.my_shopify_domain'),
                    'connectRoute' => $customer->shopifyUser ? [
                        'url' => route('pupil.authenticate')
                    ] : null,
                    'createRoute'  => [
                        'name'       => 'retina.dropshipping.platform.shopify_user.store',
                        'parameters' => [],
                        'method'     => 'post'
                    ],
                ],
                'type_manual'        => [
                    'createRoute' => [
                        'method' => 'post',
                        'name'   => match ($customer->is_fulfilment) {
                            true => 'retina.models.fulfilment.customer_sales_channel.manual.store',
                            default => 'retina.models.customer_sales_channel.manual.store',
                        }
                    ]
                ],
                'type_tiktok'        => [

                ],
                'type_woocommerce'   => [
                    'connectRoute' => [
                        'name'       => 'retina.dropshipping.platform.wc.authorize',
                        'parameters' => [],
                        'method'     => 'post'
                    ],
                    'isConnected'  => DB::table('customer_sales_channels')->where('customer_id', $customer->id)->leftJoin('platforms', 'platforms.id', 'customer_sales_channels.platform_id')->where('platforms.type', PlatformTypeEnum::WOOCOMMERCE->value)->exists(),
                ],
                'type_ebay'          => [
                    'connectRoute' => [
                        'name'       => match ($customer->is_fulfilment) {
                            true => 'retina.fulfilment.dropshipping.customer_sales_channels.ebay.authorize',
                            default => 'retina.dropshipping.platform.ebay.authorize',
                        },
                        'parameters' => [],
                        'method'     => 'post'
                    ],
                    'is_active' => Arr::hasAll($customer->shop->settings, ['ebay.warehouse_country', 'ebay.warehouse_state', 'ebay.warehouse_city'])
                ],
                'type_amazon'        => [
                    'connectRoute' => [
                        'name'       => match ($customer->is_fulfilment) {
                            true => 'retina.fulfilment.dropshipping.customer_sales_channels.amazon.authorize',
                            default => 'retina.dropshipping.platform.amazon.authorize',
                        },
                        'parameters' => [],
                        'method'     => 'post'
                    ],
                ],
                'type_magento'       => [
                    'connectRoute' => [
                        'name'       => match ($customer->is_fulfilment) {
                            true => 'retina.fulfilment.dropshipping.platform.magento.store',
                            default => 'retina.dropshipping.platform.magento.store',
                        },
                        'parameters' => [],
                        'method'     => 'post'
                    ],
                ],
            ]
        );
    }

    /**
     * @return array{options: array<int, array{value: int, label: string}>, value: int, route: array{name: string}}|null
     */
    public function channelLanguage(Customer $customer): ?array
    {
        $shop        = $customer->shop;
        $languageIds = $shop->customersChooseChannelLanguage() ? $shop->languageIdsFor($customer) : [];

        if (count($languageIds) < 2) {
            return null;
        }

        return [
            'options' => Language::whereIn('id', $languageIds)->orderBy('name')->get()->map(fn (Language $language) => [
                'value' => $language->id,
                'label' => $language->native_name ?: $language->name,
            ])->all(),
            'value'   => StoreCustomerSalesChannel::make()->customerLanguageId($customer) ?? $shop->language_id,
            'route'   => ['name' => 'retina.models.customer_sales_channel.new_language'],
        ];
    }

    public function getBreadcrumbs($routeParameters): array
    {
        return
            array_merge(
                IndexRetinaDropshippingCustomerSalesChannels::make()->getBreadcrumbs(),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'retina.dropshipping.customer_sales_channels.create',
                                'parameters' => $routeParameters
                            ],
                            'label' => __('Create'),
                        ]
                    ]
                ]
            );
    }
}
