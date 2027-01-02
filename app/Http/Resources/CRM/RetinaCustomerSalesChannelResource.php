<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Jul 2025 21:45:44 British Summer Time, Sheffield, UK
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Http\Resources\CRM;

use App\Actions\Dropshipping\WooCommerce\Product\DispatchWooUploadQueue;
use App\Actions\Dropshipping\WooCommerce\ProbeWooStoreFromServer;
use App\Actions\Retina\UI\Layout\GetPlatformLogo;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\EbayUser;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Dropshipping\TiktokUser;
use App\Models\Dropshipping\WooCommerceUser;
use App\Models\Helpers\TaxCategory;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * @property mixed $type
 * @property bool $can_connect_to_platform
 * @property mixed $slug
 * @property mixed $number_portfolios
 * @property mixed $number_customer_clients
 * @property mixed $number_orders
 * @property mixed $platform_id
 * @property mixed $reference
 * @property mixed $id
 * @property mixed $name
 * @property mixed $status
 * @property mixed $total_amount
 * @property mixed $platform_code
 * @property mixed $platform_name
 * @property mixed $ban_stock_update_util
 * @property mixed $settings
 */
class RetinaCustomerSalesChannelResource extends JsonResource
{
    use GetPlatformLogo;

    public function toArray($request): array
    {
        /** @var CustomerSalesChannel $customerSalesChannels */
        $customerSalesChannels = $this;

        $reconnectRoute = null;
        $testRoute      = null;
        $siteUrl      = null;

        if (in_array($customerSalesChannels->platform->type, [
            PlatformTypeEnum::SHOPIFY,
            PlatformTypeEnum::WOOCOMMERCE,
            PlatformTypeEnum::MAGENTO,
            PlatformTypeEnum::EBAY,
            PlatformTypeEnum::WIX,

        ])) {
            $reconnectRoute = [
                'name'       => 'retina.dropshipping.customer_sales_channels.reconnect',
                'parameters' => [
                    'customerSalesChannel' => $this->slug
                ],
                'method'     => 'get',
            ];
        }

        if ($customerSalesChannels->platform->type == PlatformTypeEnum::WOOCOMMERCE) {
            $testRoute = [
                'name'       => 'retina.dropshipping.platform.wc.test_connection',
                'parameters' => [
                    'customerSalesChannel' => $this->slug
                ],
                'method'     => 'post',
            ];

            /** @var \App\Models\Dropshipping\WooCommerceUser $wooUser */
            $wooUser = $customerSalesChannels->user;

            if ($wooUser) {
                $siteUrl = $wooUser->store_url;
            }
        }

        // For now only used by ebay
        $platformCompletion = false;
        $tiktokShopHasNoWarehouse = false;
        if ($customerSalesChannels->platform->type == PlatformTypeEnum::EBAY) {
            /** @var EbayUser $ebayUser */
            $ebayUser = $customerSalesChannels->user;

            if ($ebayUser) {
                $platformCompletion = $ebayUser->fulfillment_policy_id && $ebayUser->return_policy_id && $ebayUser->payment_policy_id && $ebayUser->location_key;
            }
        } elseif ($customerSalesChannels->platform->type == PlatformTypeEnum::TIKTOK) {
            /** @var TiktokUser $tiktokUser */
            $tiktokUser = $customerSalesChannels->user;

            if ($tiktokUser) {
                $platformCompletion = $tiktokUser->tiktok_shop_id && $tiktokUser->tiktok_shop_chiper && $tiktokUser->tiktok_warehouse_id;
                $tiktokShopHasNoWarehouse = $tiktokUser->tiktok_shop_id && !$tiktokUser->tiktok_warehouse_id;
            }
        }

        $taxCategory = null;
        if (Arr::get($this->settings, 'tax_category.checked')) {
            $taxCategory = TaxCategory::find(Arr::get($this->settings, 'tax_category.id'));
        }

        return [
            'slug'                    => $this->slug,
            'id'                      => $this->id,
            'reference'               => $this->reference,
            'name'                    => $this->name ?? $this->reference,
            'number_portfolios'       => $this->number_portfolios,
            'number_customer_clients' => $this->number_customer_clients,
            'number_orders'           => $this->number_orders,
            'type'                    => $customerSalesChannels->platform->type,
            'status'                  => $this->status,
            'amount'                  => $this->total_amount,
            'platform_code'           => $this->platform_code,
            'platform_name'           => $this->platform_name,
            'user_data'               => $this->user?->data,
            'user'                    => $this->user ? [
                'id'          => $this->user->id,
                'name'        => $this->user->name ?? null,
                'step'        => $this->user->step ?? null,
                'marketplace' => $this->user->marketplace ?? null,
            ] : null,
            'platform_image'          => $this->getPlatformLogo($customerSalesChannels->platform->code),

            'ban_stock_update_until' => $this->ban_stock_update_util,
            'include_vat'            => Arr::get($this->settings, 'tax_category.checked'),
            'do_not_update_prices'   => (bool) Arr::get($this->settings, 'do_not_update_prices'),
            'vat_rate'               => $taxCategory?->rate,
            'store_url' => $siteUrl,
            'not_ready_reason' => Arr::get($this->settings, $customerSalesChannels->platform->type->value.'.not_ready_reason'),
            'woo_uploads_waiting' => $this->user instanceof WooCommerceUser ? (int) Redis::llen(DispatchWooUploadQueue::queueKey($this->user)) : 0,
            'woo_server_probe'    => $this->user instanceof WooCommerceUser ? ProbeWooStoreFromServer::results($this->user) : null,
            'stock_management_off' => (bool) Arr::get($this->settings, 'woocommerce.stock_management_off'),
            'shopify_uninstall_url' => $this->user instanceof ShopifyUser && $this->can_connect_to_platform && $this->user->hasFulfilmentServiceOfAnotherLogin()
                ? 'https://admin.shopify.com/store/'.Str::before($this->user->name, '.').'/settings/apps'
                : null,
            'platform_completion' => $platformCompletion,
            'tiktok_shop_has_no_warehouse' => $tiktokShopHasNoWarehouse,
            'reconnect_route' => $reconnectRoute,
            'test_route'      => $testRoute,
            'delete_route'    => [
                'method'     => 'delete',
                'name'       => 'retina.models.customer_sales_channel.delete',
                'parameters' => [
                    'customerSalesChannel' => $this->id
                ]
            ],

        ];
    }
}
