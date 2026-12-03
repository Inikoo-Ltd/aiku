<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 20 Oct 2025 09:48:34 Central Indonesia Time, Canggu, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Actions\Chat\ChatSession\IsChatStaffed;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantSettings;
use App\Actions\CRM\TrafficSource\MergeTrafficSourceTouchHistories;
use App\Actions\CRM\TrafficSource\ParseGoogleAdsClick;
use App\Actions\CRM\TrafficSource\SyncCustomerGoogleAdsClick;
use App\Actions\CRM\TrafficSource\SyncCustomerTrafficSourcesFromDevice;
use App\Actions\Iris\CaptureTrafficSource;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Http\Resources\UI\LoggedWebUserResource;
use Illuminate\Support\Facades\DB;

trait HasIrisUserData
{
    use InteractsWithOrderInBasket;
    use HasGrData;

    public function getIrisUserData(): array
    {
        $webUser = $this->webUser;

        $this->syncDeviceTrafficSources();
        $this->syncDeviceGoogleAdsClick();

        $cartCount                    = 0;
        $cartAmount                   = 0;
        $cardItemsAmountAfterDiscount = 0;
        $grossAmount                  = 0;
        $customerSalesChannels        = [];
        $offerMeters                  = null;

        if ($this->shop->type == ShopTypeEnum::B2B) {
            $orderInBasket = $this->getOrderInBasket($this->customer);

            if ($orderInBasket) {
                $cartCount                    = $orderInBasket->number_item_transactions;
                $cartAmount                   = $orderInBasket->total_amount;
                $grossAmount                  = (float) $orderInBasket->gross_amount;
                $cardItemsAmountAfterDiscount = $orderInBasket->goods_amount;
                $offerMeters                  = $orderInBasket->offer_meters;
            }
        }


        if ($webUser && $webUser->shop?->type->value == ShopTypeEnum::DROPSHIPPING->value) {
            $channels = DB::table('customer_sales_channels')
                ->leftJoin('platforms', 'customer_sales_channels.platform_id', '=', 'platforms.id')
                ->select('customer_sales_channels.id', 'customer_sales_channels.slug as customer_sales_channel_slug', 'customer_sales_channels.name as customer_sales_channel_name', 'platform_id', 'platforms.slug', 'platforms.code', 'platforms.name')
                ->where('customer_id', $webUser->customer_id)
                ->where('status', CustomerSalesChannelStatusEnum::OPEN->value)
                ->whereNull('deleted_at')
                ->get();

            foreach ($channels as $channel) {
                $customerSalesChannels[$channel->id] = [
                    'customer_sales_channel_id'   => $channel->id,
                    'customer_sales_channel_name' => $channel->customer_sales_channel_name,
                    'customer_sales_channel_slug' => $channel->customer_sales_channel_slug,
                    'platform_id'                 => $channel->platform_id,
                    'platform_slug'               => $channel->slug,
                    'platform_code'               => $channel->code,
                    'platform_name'               => $channel->name,
                ];
            }
        }

        $grData = $this->getGrData($this->customer);

        $offerData = $this->getGrOfferData($this->customer);


        return [
            'is_logged_in' => true,
            'auth'         => [
                'user'                  => LoggedWebUserResource::make($webUser)->getArray(),
                'customerSalesChannels' => $customerSalesChannels
            ],
            'variables'    => [
                'customer_id'          => $this->customer->id,
                'reference'            => $this->customer->reference,
                'name'                 => $this->webUser->contact_name,
                'username'             => $this->webUser->username,
                'email'                => $this->webUser->email,
                'favourites_count'     => $this->customer->stats->number_favourites,
                'back_in_stock_count'  => $this->customer->backInStockReminder->count(),
                'cart_count'           => $cartCount, // products in the basket count
                'cart_amount'          => $cartAmount, // order total amount (including shipping, tax, etc.)
                'cart_amount_gross'    => $grossAmount, // order total amount gross (before discount)
                'cart_products_amount' => $cardItemsAmountAfterDiscount,  // order total items amount after discount
            ],
            'gr_data'                => $grData,
            'traffic_source_cookies' => CaptureTrafficSource::run(),
            'offer_meters'           => $offerMeters,
            'offer_data'             => $offerData, // this is used in the top bar
            'shopping_assistant'     => $assistant = GetShoppingAssistantSettings::run($this->website, $this->customer, true),
            'merlin_mode'            => $assistant !== null && !IsChatStaffed::run($this->website->shop),
            'display_currency'       => $displayCurrency = $this->shop->type === ShopTypeEnum::DROPSHIPPING ? $this->shop->displayCurrencyFor($webUser) : null,
            'shop_currency_code'     => $displayCurrency ? $this->shop->currency->code : null,
            'cookie_consent'         => $webUser->settings['cookie_consent'] ?? null,
            'documents_language'     => $webUser->is_root && $this->shop->issuesDocumentsInCustomerLanguage() ? $this->customer->documentsLocale() : null,
        ];
    }

    /**
     * The touch cookie is per browser, but the customer browses on several: fold this device's
     * cookie into the customer's server-side history so the ad clicked on the phone and the search
     * made on the desktop meet in one journey. Inline work is a string merge and comparison, only a
     * genuinely new touch dispatches the (unique, low-priority) sync job.
     */
    private function syncDeviceGoogleAdsClick(): void
    {
        try {
            $customer = $this->customer ?? null;
            $cookie   = request()->cookie(ParseGoogleAdsClick::COOKIE);

            if (blank($cookie) || !$customer instanceof \App\Models\CRM\Customer) {
                return;
            }

            SyncCustomerGoogleAdsClick::run($customer, $cookie);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function syncDeviceTrafficSources(): void
    {
        /* Attribution bookkeeping on the storefront hot path: nothing here may ever break a
           customer's page. A failed queue dispatch is a lost sync, not a lost page view. */
        try {
            /* Sanitized here too, with the same rules the job applies, so the dispatch decision and
               the job's outcome agree - comparing raw cookie against sanitized state would re-queue
               a job forever for any visitor whose cookie holds rejected segments. */
            $deviceTouches = SyncCustomerTrafficSourcesFromDevice::sanitize(
                (string) request()->cookie('aiku_tsd', '')
            );

            $customer = $this->customer ?? null;

            if (blank($deviceTouches) || !$customer instanceof \App\Models\CRM\Customer) {
                return;
            }

            $merged = MergeTrafficSourceTouchHistories::run($customer->traffic_sources, $deviceTouches);

            if ($merged !== $customer->traffic_sources) {
                SyncCustomerTrafficSourcesFromDevice::dispatch($customer, $deviceTouches);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
