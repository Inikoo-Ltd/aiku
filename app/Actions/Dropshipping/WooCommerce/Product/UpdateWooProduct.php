<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Jul 2025 08:26:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce\Product;

use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\WooCommerceUser;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class UpdateWooProduct implements ShouldBeUnique
{
    use AsAction;
    use WithWooStoreCurrency;

    /**
     * Why the price was left out of the last update, for the edit dialog to tell the customer.
     */
    public ?string $priceRefusal = null;

    /**
     * A description goes out as the product got it on create: with its document links, in both the description and the
     * short description. The price goes out in the store's currency, and never for a portfolio whose price the merchant
     * keeps ("Do not follow") unless a caller names regular_price.
     *
     * @param  array<int, string>|null  $onlyFields  regular_price, name and/or description: sends just those
     *
     * @return bool whether WooCommerce took the update
     */
    public function handle(Portfolio $portfolio, ?array $onlyFields = null): bool
    {
        if ($portfolio->platform_product_id == null || !$portfolio->customerSalesChannel || !$portfolio->platform_status) {
            return false;
        }

        $customerSalesChannel = $portfolio->customerSalesChannel;

        if ($customerSalesChannel->status != CustomerSalesChannelStatusEnum::OPEN) {
            return false;
        }

        $wooCommerceUser = $customerSalesChannel->user;
        if (!$wooCommerceUser instanceof WooCommerceUser) {
            return false;
        }

        $fields = $onlyFields ?? (Arr::get($portfolio->settings, 'pricing.type') === 'not_follow'
            ? ['name', 'description']
            : ['regular_price', 'name', 'description']);

        $productData = [];

        if (in_array('regular_price', $fields)) {
            [$regularPrice, $this->priceRefusal] = $this->priceInWooStoreCurrency($wooCommerceUser, $customerSalesChannel->shop->currency, $portfolio->customer_price);

            if ($regularPrice !== null) {
                $productData['regular_price'] = $regularPrice;
            }
        }

        if (in_array('name', $fields)) {
            $productData['name'] = $portfolio->customer_product_name;
        }

        if (in_array('description', $fields)) {
            $description                      = StoreWooCommerceProduct::make()->descriptionWithAttachments($portfolio);
            $productData['description']       = $description;
            $productData['short_description'] = $description;
        }

        if (!$productData) {
            return true;
        }

        $platformPortfolioLog = StorePlatformPortfolioLog::run($portfolio, ['type' => PlatformPortfolioLogsTypeEnum::UPDATE_PRODUCT]);

        $wooCommerceUser->setTimeout(45);

        try {
            $response = $wooCommerceUser->updateWooCommerceProduct($portfolio->platform_product_id, $productData);

            if (!Arr::get($response, 'id')) {
                UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => 'E1: '.json_encode($response)
                ]);

                return false;
            }

            UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                'status'           => PlatformPortfolioLogsStatusEnum::OK
            ]);

            return true;
        } catch (Throwable $e) {
            UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => 'E2: '.$e->getMessage()
            ]);

            return false;
        }
    }
}
