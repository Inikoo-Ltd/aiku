<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 26 Aug 2024 14:04:18 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\Product;

use App\Actions\Dropshipping\WithStockUpdateFailures;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Platform;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\TiktokUser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class UpdateInventoryTiktokProducts
{
    use AsAction;
    use WithAttributes;
    use WithStockUpdateFailures;

    public const string NO_SHOP_MESSAGE = 'TikTok no longer lists a shop for this authorisation. Reconnect the channel to TikTok.';

    public const string RECONNECT_MESSAGE = 'The TikTok authorisation of this channel has expired. Reconnect the channel to TikTok.';

    public string $commandSignature = 'dropshipping:tiktok:product:inventory:update {customerSalesChannel?}';

    public function handle(?CustomerSalesChannel $customerSalesChannel = null, bool $force = false): void
    {
        $platform = Platform::where('type', PlatformTypeEnum::TIKTOK)->first();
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

            /** @var TiktokUser $tiktokUser */
            $tiktokUser = $customerSalesChannel->user;

            if (!$tiktokUser) {
                continue;
            }

            if (! $tiktokUser->tiktok_warehouse_id) {
                continue;
            }

            if (! $tiktokUser->tiktok_shop_id) {
                continue;
            }

            if (! $tiktokUser->tiktok_shop_chiper) {
                continue;
            }

            $authorizedShops = $tiktokUser->getAuthorizedShop();

            if (!Arr::get($authorizedShops, 'data.shops.0')) {
                $failure = Arr::get($authorizedShops, 'error') === true ? Arr::get($authorizedShops, 'data') : null;

                $this->connectionFailed($customerSalesChannel, PlatformTypeEnum::TIKTOK, is_string($failure) ? $this->reasonForTheCustomer($failure) : self::NO_SHOP_MESSAGE);

                continue;
            }

            $this->connectionWorks($customerSalesChannel, PlatformTypeEnum::TIKTOK);

            $portfolios = Portfolio::where('customer_sales_channel_id', $customerSalesChannel->id)
                ->whereNotNull('platform_product_id')
                ->where('item_type', 'Product')
                ->where('platform_status', true)
                ->with('item')
                ->get();

            foreach ($portfolios as $portfolio) {
                if ($this->checkIfApplicable($portfolio, $customerSalesChannel, $force)) {
                    UpdateTiktokInventory::dispatch($portfolio, $customerSalesChannel)->delay(5);
                }
            }
        }

        $this->markChannelsThatLostTheirConnection($sweepOfEveryChannel);
    }

    /**
     * The reason is shown to the customer once the channel is marked, and TikTok words a refused
     * authorisation for developers ("The 'x-tts-access-token' credential has expired").
     */
    private function reasonForTheCustomer(string $failure): string
    {
        return preg_match('/credentials|access[ _-]token/i', $failure) ? self::RECONNECT_MESSAGE : $failure;
    }

    public function checkIfApplicable(Portfolio $portfolio, CustomerSalesChannel $customerSalesChannel, bool $force = false): bool
    {
        $product = $portfolio->item;

        if (!$product instanceof Product) {
            return false;
        }

        if ($force) {
            return true;
        }

        $lastSuccessAt = $portfolio->stock_last_updated_at;
        $lastFailAt = $portfolio->stock_last_fail_updated_at;

        if ($lastFailAt && (!$lastSuccessAt || $lastFailAt->gt($lastSuccessAt))) {
            return !$this->isWaitingAfterFailedPush($portfolio, $product, fn () => UpdateTiktokInventory::quantityToSend($product, $customerSalesChannel));
        }

        if (!$lastSuccessAt || $portfolio->last_stock_value === null) {
            return true;
        }

        return (int) $portfolio->last_stock_value !== UpdateTiktokInventory::quantityToSend($product, $customerSalesChannel);
    }

    public function asCommand(Command $command): void
    {
        $customerSalesChannel = CustomerSalesChannel::where('slug', $command->argument('customerSalesChannel'))->first();

        $this->handle($customerSalesChannel);
    }
}
