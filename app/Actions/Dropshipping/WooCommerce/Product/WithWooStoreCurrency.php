<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:45:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce\Product;

use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Models\Dropshipping\WooCommerceUser;
use App\Models\Helpers\Currency;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

trait WithWooStoreCurrency
{
    /**
     * WooCommerce takes regular_price in the store's own currency. A store in the shop's currency, or one whose
     * currency we cannot read, gets the price as it is.
     *
     * @return array{0: string|null, 1: string|null} the price for the store, or null and why not
     */
    protected function priceInWooStoreCurrency(WooCommerceUser $wooCommerceUser, Currency $shopCurrency, $price): array
    {
        if ($price === null) {
            return [null, null];
        }

        $storeCurrencyCode = self::wooStoreCurrencyCode($wooCommerceUser);

        if (!$storeCurrencyCode || $storeCurrencyCode === $shopCurrency->code) {
            return [(string) $price, null];
        }

        $storeCurrency = Currency::where('code', $storeCurrencyCode)->first();

        if (!$storeCurrency) {
            return [null, __('The WooCommerce store sells in :currency, a currency we do not know', ['currency' => $storeCurrencyCode])];
        }

        $exchange = GetCurrencyExchange::run($shopCurrency, $storeCurrency);

        if (!$exchange) {
            return [null, __('The WooCommerce store sells in :currency and the :from to :currency exchange rate is not available', ['currency' => $storeCurrencyCode, 'from' => $shopCurrency->code])];
        }

        return [number_format((float) $price * $exchange, 2, '.', ''), null];
    }

    /**
     * Kept in the channel settings by CheckWooChannel; a channel checked before that is read here the first time a price
     * goes out. A key that cannot read the store settings is not asked again for an hour.
     */
    public static function wooStoreCurrencyCode(WooCommerceUser $wooCommerceUser): ?string
    {
        if ($code = Arr::get($wooCommerceUser->settings, 'currency')) {
            return $code;
        }

        $unreadableKey = 'woo-store-currency-unreadable:'.$wooCommerceUser->id;

        if (Cache::has($unreadableKey)) {
            return null;
        }

        $code = $wooCommerceUser->getStoreCurrencySetting();

        if (!$code) {
            Cache::put($unreadableKey, true, now()->addHour());

            return null;
        }

        $wooCommerceUser->update([
            'settings' => array_merge($wooCommerceUser->settings ?? [], ['currency' => $code])
        ]);

        return $code;
    }
}
