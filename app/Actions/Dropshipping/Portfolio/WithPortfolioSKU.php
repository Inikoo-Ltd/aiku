<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Portfolio;

use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait WithPortfolioSKU
{
    public const int MAX_SKU_LENGTH = 255;

    /**
     * A product made of one stock is known by its own code: the slug of the stock is shared by every
     * product built on that stock and survives a recode, so it can be the code of another product.
     * A product made of several stocks keeps the composite of their slugs, and so does a bundle,
     * whose sku is already on the listings and is the inventory key on eBay. A bundle holding several
     * of one stock adds how many products made of it it holds, or a two pack would carry the sku of the
     * single. The quantity of the stock itself is a fraction when its SKO packs several products (PRE-152).
     * A composite longer than the portfolios.sku column is no sku at all: writing it would abort
     * whatever was saving the product (HELP-4801, a 25 stock gift set), so the portfolio is left
     * without one and the customer is told why on upload, as for a product with no SKO.
     */
    public function getSKU(Product|StoredItem $item): ?string
    {
        if (!$item instanceof Product) {
            return $item->reference;
        }

        if (!$item->is_bundle && $item->orgStocks->count() === 1) {
            return Str::lower($item->code);
        }

        $skuArray         = [];
        $productsPerStock = $item->is_bundle ? $this->getBundleProductsPerStock(collect([$item->id])) : collect();

        foreach ($item->orgStocks as $orgStock) {
            $slug       = $orgStock->stock ? $orgStock->stock->slug : $orgStock->slug;
            $skuArray[] = $item->is_bundle
                ? $this->bundleSkuPart($slug, $productsPerStock->get($item->id.':'.$orgStock->id, $orgStock->pivot->quantity))
                : $slug;
        }

        $sku = implode('-', $skuArray);

        return $sku === '' || strlen($sku) > self::MAX_SKU_LENGTH ? null : $sku;
    }

    private function bundleSkuPart(string $slug, mixed $quantity): string
    {
        $quantity = (float) $quantity;

        return $quantity > 1 ? $slug.'-x'.$quantity : $slug;
    }

    /**
     * @param  Collection<int, int>  $bundleProductIds
     * @return Collection<string, int|string> keyed by bundle product id and org stock id, as "12:34"
     */
    private function getBundleProductsPerStock(Collection $bundleProductIds): Collection
    {
        return DB::table('bundles')
            ->join('bundle_items', 'bundle_items.bundle_id', '=', 'bundles.id')
            ->join('product_has_org_stocks', 'product_has_org_stocks.product_id', '=', 'bundle_items.item_id')
            ->where('bundles.bundleable_type', class_basename(Product::class))
            ->where('bundle_items.item_type', class_basename(Product::class))
            ->whereIn('bundles.bundleable_id', $bundleProductIds)
            ->groupBy('bundles.bundleable_id', 'product_has_org_stocks.org_stock_id')
            ->selectRaw("concat(bundles.bundleable_id, ':', product_has_org_stocks.org_stock_id) as bundle_stock, sum(bundle_items.quantity) as products")
            ->pluck('products', 'bundle_stock');
    }

    public function findItemBySKU(string $sku, ?Shop $shop = null, ?string $itemType = null): Product|StoredItem|null
    {
        $sku = trim($sku);

        if (blank($sku)) {
            return null;
        }

        if ($itemType === class_basename(StoredItem::class)) {
            return $this->findStoredItemBySKU($sku, $shop);
        }

        if ($itemType === class_basename(Product::class)) {
            return $this->findProductBySKU($sku, $shop);
        }

        return $this->findProductBySKU($sku, $shop) ?? $this->findStoredItemBySKU($sku, $shop);
    }

    public function findProductBySKU(string $sku, ?Shop $shop = null): ?Product
    {
        return $this->findProductsBySKU($sku, $shop)->first();
    }

    public function findProductsBySKU(string $sku, ?Shop $shop = null): EloquentCollection
    {
        $productsByCode = Product::whereRaw('lower(code collate "C") = ?', [Str::lower($sku)])
            ->when($shop, fn ($query) => $query->where('shop_id', $shop->id))
            ->get();

        if ($productsByCode->isNotEmpty()) {
            return $productsByCode;
        }

        $candidateProductIds = $this->getCandidateProductIds($sku);

        if (blank($candidateProductIds)) {
            return Product::whereRaw('1 = 0')->get();
        }

        $slugsByProduct = $this->getSlugsByProduct($candidateProductIds);

        $matchedProductIds = $candidateProductIds->filter(
            fn ($productId) => $this->skuIsMadeOfSlugs($sku, $slugsByProduct->get($productId, []))
        );

        if (blank($matchedProductIds)) {
            return Product::whereRaw('1 = 0')->get();
        }

        return Product::whereIn('id', $matchedProductIds)
            ->when($shop, fn ($query) => $query->where('shop_id', $shop->id))
            ->orderByRaw("case products.state when ? then 0 when ? then 1 when ? then 2 else 3 end", [
                ProductStateEnum::ACTIVE->value,
                ProductStateEnum::IN_PROCESS->value,
                ProductStateEnum::DISCONTINUING->value
            ])
            ->orderBy('products.id')
            ->get();
    }

    public function findStoredItemBySKU(string $sku, ?Shop $shop = null): ?StoredItem
    {
        return StoredItem::where('reference', $sku)
            ->when(
                $shop,
                fn ($query) => $query->whereHas('fulfilment', fn ($query) => $query->where('shop_id', $shop->id))
            )
            ->first();
    }

    private function getCandidateProductIds(string $sku): Collection
    {
        $words           = explode('-', $sku);
        $leadingSlugs    = [];
        $leadingSlug     = '';

        foreach ($words as $word) {
            $leadingSlug    = $leadingSlug === '' ? $word : $leadingSlug.'-'.$word;
            $leadingSlugs[] = $leadingSlug;
        }

        $orgStockIds = DB::table('org_stocks')
            ->leftJoin('stocks', 'stocks.id', '=', 'org_stocks.stock_id')
            ->where(function ($query) use ($leadingSlugs) {
                $query->whereIn('stocks.slug', $leadingSlugs)
                    ->orWhere(function ($query) use ($leadingSlugs) {
                        $query->whereNull('org_stocks.stock_id')
                            ->whereIn('org_stocks.slug', $leadingSlugs);
                    });
            })
            ->pluck('org_stocks.id');

        if (blank($orgStockIds)) {
            return collect();
        }

        return DB::table('product_has_org_stocks')
            ->whereIn('org_stock_id', $orgStockIds)
            ->whereNotNull('product_id')
            ->distinct()
            ->pluck('product_id');
    }

    /**
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, array<int, string>>
     */
    private function getSlugsByProduct(Collection $productIds): Collection
    {
        $productsPerStock = $this->getBundleProductsPerStock($productIds);

        return DB::table('product_has_org_stocks')
            ->join('org_stocks', 'org_stocks.id', '=', 'product_has_org_stocks.org_stock_id')
            ->leftJoin('stocks', 'stocks.id', '=', 'org_stocks.stock_id')
            ->join('products', 'products.id', '=', 'product_has_org_stocks.product_id')
            ->whereIn('product_has_org_stocks.product_id', $productIds)
            ->selectRaw('product_has_org_stocks.product_id, product_has_org_stocks.org_stock_id, coalesce(stocks.slug, org_stocks.slug) as slug, product_has_org_stocks.quantity, products.is_bundle')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows
                ->filter(fn ($row) => filled($row->slug))
                ->map(fn ($row) => $row->is_bundle
                    ? $this->bundleSkuPart($row->slug, $productsPerStock->get($row->product_id.':'.$row->org_stock_id, $row->quantity))
                    : $row->slug)
                ->values()
                ->all());
    }

    private function skuIsMadeOfSlugs(string $sku, array $slugs): bool
    {
        if (blank($slugs)) {
            return false;
        }

        if (count($slugs) === 1) {
            return $sku === $slugs[0];
        }

        foreach ($slugs as $index => $slug) {
            if (!str_starts_with($sku, $slug.'-')) {
                continue;
            }

            $remainingSlugs = $slugs;
            unset($remainingSlugs[$index]);

            if ($this->skuIsMadeOfSlugs(substr($sku, strlen($slug) + 1), array_values($remainingSlugs))) {
                return true;
            }
        }

        return false;
    }
}
