<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 26 Aug 2024 14:04:18 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce\Product;

use App\Actions\Dropshipping\WithPlatformListedProducts;
use App\Models\Dropshipping\WooCommerceUser;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class GetProductForWooCommerce
{
    use AsAction;
    use WithAttributes;
    use WithPlatformListedProducts;

    public $commandSignature = 'dropshipping:wooCommerce:product:get {wooCommerceUser}';

    private const int COLD_PAGE_SIZE = 50;

    private const int COLD_MAX_VARIABLE_PRODUCTS = 10;

    private const int COLD_TIMEOUT_SECONDS = 10;

    /**
     * The picker is served from the catalogue WarmWooListedProducts keeps in the cache: reading a
     * large store inside the request took 26-40 s, stopped at 2,000 products, and a store of
     * 2,430 got no answer at all (PRE-190). A stale catalogue is still served while a fresh one
     * is read; with none yet, a short lookup on the store answers while it is read.
     */
    public function handle(?WooCommerceUser $wooCommerceUser, $query = '', $offset = 0, $limit = 50): array
    {
        if (!$wooCommerceUser) {
            return [];
        }

        $query  = trim((string) $query);
        $offset = max(0, (int) $offset);
        $limit  = max(1, (int) $limit);

        $listing = $this->cachedListing($wooCommerceUser);

        if ($listing === null || $listing['read_at'] < now()->getTimestamp() - WarmWooListedProducts::FRESH_FOR_SECONDS) {
            WarmWooListedProducts::dispatch($wooCommerceUser);
            $listing ??= $this->cachedListing($wooCommerceUser);
        }

        if ($listing !== null) {
            return $this->pageListedProducts($listing['products'], $query, $offset, $limit);
        }

        if ($offset > 0) {
            return [];
        }

        $timeout = $wooCommerceUser->timeOut;
        $wooCommerceUser->setTimeout(self::COLD_TIMEOUT_SECONDS);

        try {
            return $this->lookUpOnStore($wooCommerceUser, $query, $limit);
        } finally {
            $wooCommerceUser->setTimeout($timeout);
        }
    }

    /**
     * @return array{read_at: int, products: array<int, array>}|null
     */
    private function cachedListing(WooCommerceUser $wooCommerceUser): ?array
    {
        $listing = Cache::get(WarmWooListedProducts::cacheKey($wooCommerceUser));

        return is_array($listing) && is_array(Arr::get($listing, 'products')) ? $listing : null;
    }

    /**
     * While the catalogue is first read: with a query, the store is asked by name, by partial
     * SKU (search_sku, newer WooCommerce only: an older store ignores it and sends its first
     * products, which are dropped here) and by exact SKU; with none, its first page is read.
     * A variation found only by its own SKU or option shows once the catalogue is read.
     *
     * @return array<int, array>
     */
    private function lookUpOnStore(WooCommerceUser $wooCommerceUser, string $query, int $limit): array
    {
        $requests = filled($query)
            ? [['search' => $query], ['search_sku' => $query], ['sku' => $query]]
            : [['per_page' => $limit]];

        $products = [];

        foreach ($requests as $params) {
            $reply = $wooCommerceUser->getWooCommerceProducts([
                'per_page' => self::COLD_PAGE_SIZE,
                'status'   => 'publish',
                ...$params
            ]);

            if (!WarmWooListedProducts::isProductsPage($reply)) {
                break;
            }

            foreach ($reply as $product) {
                if (!isset($params['search']) && filled($query) && !Str::contains(Str::lower((string) Arr::get($product, 'sku')), Str::lower($query))) {
                    continue;
                }

                $products[$product['id']] ??= $product;
            }
        }

        $warmer           = WarmWooListedProducts::make();
        $listedProducts   = [];
        $variableProducts = 0;

        foreach ($products as $product) {
            $withVariations = Arr::get($product, 'type') === 'variable' && $variableProducts++ < self::COLD_MAX_VARIABLE_PRODUCTS;

            array_push($listedProducts, ...$warmer->listedEntries($wooCommerceUser, $product, $withVariations));
        }

        if (blank($query)) {
            return $listedProducts;
        }

        return $this->pageListedProducts($listedProducts, $query, 0, $limit);
    }

    public function asController(WooCommerceUser $wooCommerceUser, ActionRequest $request): array
    {
        return $this->handle($wooCommerceUser);
    }
}
