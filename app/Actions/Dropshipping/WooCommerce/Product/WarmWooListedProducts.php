<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce\Product;

use App\Models\Dropshipping\WooCommerceUser;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Reads a store's whole published catalogue for the "Match it with an existing product" picker
 * and keeps it in the cache. It runs as a job because a large store took 26-40 s to read inside
 * the web request, and one of 2,430 products got no answer at all (PRE-190).
 */
class WarmWooListedProducts implements ShouldBeUnique
{
    use AsAction;
    use WithWooProductVariations;

    public string $jobQueue = 'dropshipping-long';

    public const int FRESH_FOR_SECONDS = 300;

    private const int KEEP_FOR_SECONDS = 86400;

    private const int PAGE_SIZE = 100;

    private const int MAX_PAGES = 200;

    public static function cacheKey(WooCommerceUser $wooCommerceUser): string
    {
        return 'woo-listed-products-v2-'.$wooCommerceUser->id;
    }

    public function getJobUniqueId(WooCommerceUser $wooCommerceUser): int
    {
        return $wooCommerceUser->id;
    }

    /**
     * A draft or pending product is not on sale, so it is left out: matching a portfolio to one
     * would point it at something no buyer can see. Only a complete read is kept: a page that
     * comes back as an error would otherwise be held as the store's catalogue.
     */
    public function handle(WooCommerceUser $wooCommerceUser): void
    {
        $listedProducts = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $products = $wooCommerceUser->getWooCommerceProducts([
                'per_page' => self::PAGE_SIZE,
                'page'     => $page,
                'status'   => 'publish'
            ]);

            if (!self::isProductsPage($products)) {
                Log::warning('WooCommerce catalogue read for the product picker stopped at an error page', [
                    'woo_commerce_user_id' => $wooCommerceUser->id,
                    'page'                 => $page
                ]);

                return;
            }

            foreach ($products as $product) {
                array_push($listedProducts, ...$this->listedEntries($wooCommerceUser, $product));
            }

            if (count($products) < self::PAGE_SIZE) {
                break;
            }
        }

        if ($page > self::MAX_PAGES) {
            Log::warning('WooCommerce catalogue too large to read in full for the product picker', [
                'woo_commerce_user_id' => $wooCommerceUser->id,
                'products_read'        => count($listedProducts)
            ]);
        }

        Cache::put(self::cacheKey($wooCommerceUser), [
            'read_at'  => now()->getTimestamp(),
            'products' => $listedProducts
        ], self::KEEP_FOR_SECONDS);
    }

    /**
     * The API client answers an error with a list too ([body] or [[message]]), so a page is
     * only taken as products when every entry is a product with an id.
     */
    public static function isProductsPage(mixed $reply): bool
    {
        if (!is_array($reply) || !array_is_list($reply)) {
            return false;
        }

        foreach ($reply as $product) {
            if (!is_array($product) || !Arr::get($product, 'id')) {
                return false;
            }
        }

        return true;
    }

    /**
     * A product as the picker lists it, followed by its published variations: what a variable
     * product sells is its variations, each with its own id and SKU.
     *
     * @return array<int, array>
     */
    public function listedEntries(WooCommerceUser $wooCommerceUser, array $product, bool $withVariations = true): array
    {
        $entries = [$this->transformToStandardFormat($product)];

        if ($withVariations) {
            foreach ($this->getPublishedVariations($wooCommerceUser, $product) as $variation) {
                $entries[] = $this->transformVariationToStandardFormat($product, $variation);
            }
        }

        return $entries;
    }

    private function transformToStandardFormat(array $product): array
    {
        return [
            'id'     => Arr::get($product, 'id'),
            'name'   => Arr::get($product, 'name'),
            'slug'   => Arr::get($product, 'slug'),
            'code'   => Arr::get($product, 'sku'),
            'price'  => Arr::get($product, 'price'),
            'images' => $this->firstImage(Arr::get($product, 'images'))
        ];
    }

    private function transformVariationToStandardFormat(array $product, array $variation): array
    {
        return [
            'id'     => Arr::get($variation, 'id'),
            'name'   => $this->variationName($product, $variation),
            'slug'   => Arr::get($product, 'slug'),
            'code'   => Arr::get($variation, 'sku'),
            'price'  => Arr::get($variation, 'price'),
            'images' => $this->firstImage(Arr::get($variation, 'image') ? [Arr::get($variation, 'image')] : Arr::get($product, 'images'))
        ];
    }

    /**
     * The picker shows one picture per row, and the whole catalogue is held in the cache, so only
     * the first image's address is kept.
     */
    private function firstImage(mixed $images): array
    {
        $src = is_array($images) ? Arr::get($images, '0.src') : null;

        return $src ? [['src' => $src]] : [];
    }
}
