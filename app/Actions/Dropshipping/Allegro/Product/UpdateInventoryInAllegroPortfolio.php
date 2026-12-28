<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Jul 2025 11:35:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Allegro\Product;

use App\Actions\Dropshipping\WithStockUpdateFailures;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Platform;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateInventoryInAllegroPortfolio
{
    use AsAction;
    use WithStockUpdateFailures;

    public string $commandSignature = 'allegro:update-inventory {customerSalesChannel?}';

    public function handle(?CustomerSalesChannel $customerSalesChannel = null): void
    {
        $platform = Platform::where('type', PlatformTypeEnum::ALLEGRO)->first();
        $sweepOfEveryChannel = $customerSalesChannel === null;

        if ($customerSalesChannel === null) {
            $customerSalesChannels = CustomerSalesChannel::where('platform_id', $platform->id)
                ->where('platform_status', true)
                ->where('stock_update', true)
                ->get();
        } else {
            $customerSalesChannels = CustomerSalesChannel::where('platform_id', $platform->id)
                ->where('id', $customerSalesChannel->id)
                ->get();
        }

        /** @var CustomerSalesChannel $customerSalesChannel */
        foreach ($customerSalesChannels as $customerSalesChannel) {
            if ($customerSalesChannel->ban_stock_update_util && $customerSalesChannel->ban_stock_update_util->gt(now())) {
                continue;
            }

            if ($customerSalesChannel->status != CustomerSalesChannelStatusEnum::OPEN) {
                continue;
            }

            /** @var AllegroUser $allegroUser */
            $allegroUser = $customerSalesChannel->user;

            if (!$allegroUser) {
                continue;
            }

            $userInfo = $allegroUser->getUserInfo();

            if (!Arr::get($userInfo, 'id')) {
                $this->connectionFailed($customerSalesChannel, PlatformTypeEnum::ALLEGRO, Arr::get($userInfo, 'message'));

                continue;
            }

            $this->connectionWorks($customerSalesChannel, PlatformTypeEnum::ALLEGRO);

            $portfolios = Portfolio::where('customer_sales_channel_id', $customerSalesChannel->id)
                ->whereNotNull('platform_product_id')
                ->where('item_type', 'Product')
                ->where('exist_in_platform', true)
                ->get();

            $portfolios->filter(fn (Portfolio $portfolio) => $portfolio->stock_last_updated_at || $portfolio->stock_last_fail_updated_at)->load('item');

            $first = true;
            /** @var Portfolio $portfolio */
            foreach ($portfolios as $portfolio) {
                if (!$this->checkIfApplicable($portfolio)) {
                    continue;
                }

                if ($first) {
                    if ($portfolio->relationLoaded('item')) {
                        $portfolio->load('item');
                    }

                    UpdateInventoryAllegro::run($portfolio);
                    $first = false;
                } else {
                    $delaySeconds = random_int(1, 120);
                    UpdateInventoryAllegro::dispatch($portfolio)->delay(now()->addSeconds($delaySeconds));
                }
            }
        }

        $this->markChannelsThatLostTheirConnection($sweepOfEveryChannel);
    }

    public function checkIfApplicable(Portfolio $portfolio): bool
    {
        if (!$portfolio->stock_last_updated_at && !$portfolio->stock_last_fail_updated_at) {
            return true;
        }

        /** @var Product $product */
        $product = $portfolio->item;

        if ($this->isWaitingAfterFailedPush($portfolio, $product, fn () => UpdateInventoryAllegro::quantityToSend($product, $portfolio->customerSalesChannel))) {
            return false;
        }

        if (!$portfolio->stock_last_updated_at) {
            return true;
        }

        if ($product->available_quantity > 0 && CheckAllegroPortfolio::storedAsEndedForEmptyStock($portfolio)) {
            return true;
        }

        return !$product->available_quantity_updated_at
            || $product->available_quantity_updated_at->gt($portfolio->stock_last_updated_at);
    }

    public function asCommand(Command $command): void
    {
        $customerSalesChannel = null;

        if ($command->argument('customerSalesChannel')) {
            $customerSalesChannel = CustomerSalesChannel::where('slug', $command->argument('customerSalesChannel'))->firstOrFail();
        }

        $this->handle($customerSalesChannel);
    }
}
