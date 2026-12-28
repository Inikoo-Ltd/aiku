<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Tue, 18 Feb 2025 10:56:59 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Shopify\Fulfilment\Callback;

use App\Actions\Dropshipping\Shopify\Product\BulkUpdateShopifyPortfolio;
use App\Actions\Dropshipping\WooCommerce\Product\UpdateWooCustomerSalesChannelPortfolio;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\ShopifyUser;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class CallbackFetchStock extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;

    /**
     * Cache stock payload for 5 minutes per customer sales channel and dispatch background updater.
     * Only portfolios still on the channel answer: a removed one keeps its sku, and its 0 overwrote
     * the stock of the live product carrying the same sku (CUS-1851).
     *
     * @throws \Throwable
     */
    public function handle(ShopifyUser $shopifyUser): array
    {
        $channelId = $shopifyUser->customer_sales_channel_id;
        if (!$channelId) {
            return [];
        }

        $cacheKey = "shopify:fetch_stock:channel:".$channelId;

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($channelId) {
            /** @var CustomerSalesChannel $customerSalesChannel */
            $customerSalesChannel = CustomerSalesChannel::findOrFail($channelId);

            $products = Product::query()
                ->whereIn(
                    'id',
                    Portfolio::where('customer_sales_channel_id', $channelId)
                        ->where('item_type', 'Product')
                        ->where('status', true)
                        ->pluck('item_id')
                )
                ->get(['id', 'code', 'available_quantity', 'is_for_sale', 'exclusive_for_customer_id', 'state'])
                ->keyBy('id');

            $holdersBySku         = [];
            $holdersByPlatformSku = [];
            foreach (
                Portfolio::where('customer_sales_channel_id', $channelId)
                    ->where('item_type', 'Product')
                    ->where('status', true)
                    ->get(['id', 'sku', 'platform_sku', 'item_id']) as $portfolio
            ) {
                $product = $products->get($portfolio->item_id);
                if (!$product) {
                    continue;
                }

                $quantity = UpdateWooCustomerSalesChannelPortfolio::quantityToSend($product, $customerSalesChannel);

                if ($portfolio->sku !== null) {
                    $holdersBySku[$portfolio->sku][$portfolio->id] = ['code' => (string)$product->code, 'sku' => $portfolio->sku, 'quantity' => $quantity];
                }

                if ($portfolio->platform_sku !== null) {
                    $holdersByPlatformSku[$portfolio->platform_sku][$portfolio->id] = ['code' => (string)$product->code, 'sku' => $portfolio->platform_sku, 'quantity' => $quantity];
                }
            }

            return self::stockPerSku($holdersBySku) + self::stockPerSku($holdersByPlatformSku);
        });
    }

    /**
     * A sku carried by several portfolios gets the stock of the product whose code is the sku, as our
     * push does. When it can not be told which product it is, the lowest of their stocks is sent: Shopify
     * gives this one number to every listing with the sku, and those are often several listings.
     *
     * @param  array<string, array<int, array{code: string, sku: string, quantity: int}>>  $holdersBySku
     * @return array<string, int>
     */
    public static function stockPerSku(array $holdersBySku): array
    {
        $stock = [];
        foreach ($holdersBySku as $sku => $holders) {
            if (count($holders) === 1) {
                $stock[$sku] = reset($holders)['quantity'];

                continue;
            }

            [$senderId, $ordersReachSender] = BulkUpdateShopifyPortfolio::sharedListingSender($holders, (string)$sku);
            $stock[$sku] = $ordersReachSender ? $holders[$senderId]['quantity'] : min(array_column($holders, 'quantity'));
        }

        return $stock;
    }

    /**
     * @throws \Throwable
     */
    public function asController(ShopifyUser $shopifyUser, ActionRequest $request): array
    {
        if (!$shopifyUser->customer_id) {
            abort(422);
        }

        $this->initialisation($shopifyUser->organisation, $request);

        return $this->handle($shopifyUser);
    }
}
