<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 10 Jun 2024 19:36:35 Central European Summer Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Bundle;

use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\Product\UpdateProductImages;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateBundles;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\Dropshipping\Portfolio\WithPortfolioSKU;
use App\Actions\OrgAction;
use App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioToCurrentChannel;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithAttachMediaToModel;
use App\Actions\Traits\WithImageUpdate;
use App\Actions\Traits\WithOpenCustomerSalesChannelCheck;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Models\Catalogue\Product;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\Bundle;
use App\Models\Dropshipping\BundleItem;
use App\Models\Dropshipping\Portfolio;
use App\Models\Helpers\Media;
use App\Models\Ordering\Transaction;
use Faker\Factory as Faker;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class UpdateBundle extends OrgAction
{
    use WithNoStrictRules;
    use WithActionUpdate;
    use WithAttachMediaToModel;
    use WithImageUpdate;
    use WithOpenCustomerSalesChannelCheck;
    use WithBundleTradeUnits;
    use WithPortfolioSKU;

    private Customer $customer;

    /**
     * @throws \Throwable
     */
    public function handle(Bundle $bundle, array $modelData): Bundle
    {
        $this->assertCustomerSalesChannelIsOpen($bundle->customerSalesChannel);
        $this->assertComponentsCanChange($bundle, $modelData);

        return DB::transaction(function () use ($bundle, $modelData) {
            Arr::forget($modelData, 'id');

            /** @var Product $product */
            $product = $bundle->bundleable;
            $portfolio = Portfolio::where('bundle_id', $bundle->id)->first();
            $shopBundleDiscount = Bundle::discountPercentage($product->shop);
            $rrpBeforeSave = $product->rrp;

            $this->update($product, Arr::only($modelData, ['name', 'description', 'rrp']));

            $portfolioData = $this->getPortfolioPresentationData($modelData);

            $selectedProducts = [];
            if (Arr::get($modelData, 'products')) {
                $selectedProducts = $this->processDelete($bundle, Arr::get($modelData, 'products'));
            }

            if (Arr::exists($modelData, 'images')) {
                $this->syncBundleImages($product, Arr::get($modelData, 'images'));
            }

            if ($bundle->customerSalesChannel->platform->type === PlatformTypeEnum::MANUAL) {
                $this->update($bundle, [
                    'platform_status' => true,
                    'has_valid_platform_product_id' => true,
                    'exist_in_platform' => true
                ]);
            }

            $productPrice = null;
            $productRrp   = null;

            if (Arr::get($modelData, 'payloadItems')) {
                $selectedBundleItems = Arr::get($modelData, 'payloadItems');

                foreach ($selectedBundleItems as $selectedBundleItem) {
                    $bundleItem = BundleItem::find($selectedBundleItem['bundle_item_id']);

                    $this->update($bundleItem, [
                        'quantity' => $selectedBundleItem['quantity']
                    ]);
                }

                $productPrice = collect($selectedBundleItems)->sum(function ($selectedBundleItem) {
                    $bundleItem = BundleItem::find($selectedBundleItem['bundle_item_id']);
                    return $bundleItem->item->price * $selectedBundleItem['quantity'];
                });
                $productPrice = $productPrice * (1 - ($shopBundleDiscount / 100));

                $productRrp = collect($selectedBundleItems)->sum(function ($selectedBundleItem) {
                    $bundleItem = BundleItem::find($selectedBundleItem['bundle_item_id']);
                    return $bundleItem->item->rrp * $selectedBundleItem['quantity'];
                });
                $productRrp = $productRrp * (1 - ($shopBundleDiscount / 100));
                $productRrp = Arr::get($modelData, 'rrp') ?? $productRrp;
            }

            if (! blank($selectedProducts)) {
                foreach ($selectedProducts as $selectedProduct) {
                    $bundleItem = BundleItem::where('bundle_id', $bundle->id)
                        ->where('item_type', class_basename(Product::class))
                        ->where('item_id', $selectedProduct['product_id'])
                        ->first();

                    if ($bundleItem) {
                        $this->update($bundleItem, [
                            'quantity' => Arr::get($selectedProduct, 'quantity')
                        ]);

                        continue;
                    }

                    $bundle->items()->create([
                        'item_id' => Arr::get($selectedProduct, 'product_id'),
                        'item_type' => class_basename(Product::class),
                        'quantity' => Arr::get($selectedProduct, 'quantity')
                    ]);
                }

                $calculatedPrice = CalculateBundleItemPriceDetails::run($bundle->customerSalesChannel, $modelData);
                $productPrice    = Arr::get($calculatedPrice, 'total_bundle_price');
                $productRrp      = Arr::get($modelData, 'rrp') ?? Arr::get($calculatedPrice, 'total_rrp');
            }

            /* The trade units are read back off the bundle once every item has been created,
               requantified or deleted, so what the product carries is the whole of what the bundle
               now holds rather than whichever slice this request happened to mention. */
            if ($productRrp !== null) {
                UpdateProduct::make()->action($product, [
                    'trade_units' => $this->getCurrentBundleTradeUnits($bundle),
                    'price'       => $productPrice,
                    'rrp'         => $productRrp
                ]);

                $product->refresh();

                if ($portfolio && !$portfolio->platform_product_id && !$portfolio->platform_product_variant_id) {
                    data_set($portfolioData, 'sku', $this->getSKU($product));
                }
            }

            $portfolioPrice = $productRrp ?? Arr::get($modelData, 'rrp');
            if ($portfolioPrice !== null && round((float) $portfolioPrice, 2) === round((float) $rrpBeforeSave, 2)) {
                $portfolioPrice = null;
            }

            if ($portfolioPrice !== null) {
                data_set($portfolioData, 'selling_price', $portfolioPrice);
                data_set($portfolioData, 'customer_price', $portfolioPrice);
            }

            if ($portfolio && $portfolioData) {
                $texts = Arr::only($portfolioData, ['customer_product_name', 'customer_description']);
                if ($otherPortfolioData = Arr::except($portfolioData, array_keys($texts))) {
                    UpdatePortfolio::make()->action($portfolio, $otherPortfolioData);
                }
                UpdateAndUploadRetinaPortfolioToCurrentChannel::run(
                    $portfolio,
                    $texts + ($portfolioPrice === null ? [] : ['customer_price' => (string) $portfolioPrice]),
                    isDraft: (bool) Arr::get($portfolio->data, 'is_platform_draft')
                );
            }

            $bundle->refresh();

            ShopHydrateBundles::dispatch($bundle->customer->shop)->delay($this->hydratorsDelay);

            return $bundle;
        });
    }

    public function writeCurrentBundleTradeUnits(Bundle $bundle): Product
    {
        /** @var Product $product */
        $product = $bundle->bundleable;

        return UpdateProduct::make()->action($product, [
            'trade_units' => $this->getCurrentBundleTradeUnits($bundle),
            'units'       => $product->units
        ]);
    }

    /**
     * @return array<int, array{id: int, quantity: float}>
     */
    public function getCurrentBundleTradeUnits(Bundle $bundle): array
    {
        $bundleItems = $bundle->items()
            ->where('item_type', class_basename(Product::class))
            ->get();

        $componentProducts = Product::whereIn('id', $bundleItems->pluck('item_id'))->get();

        $componentQuantities = $bundleItems->map(fn (BundleItem $bundleItem) => [
            'product_id' => $bundleItem->item_id,
            'quantity'   => $bundleItem->quantity
        ])->all();

        return $this->getBundleTradeUnits($componentProducts, $componentQuantities);
    }

    /**
     * The components are what the bundle's sku, its cost on the platform and every submitted order of it
     * describe. Once it is listed in the customer's store or has been ordered, another set of
     * components is another bundle: DuplicateBundle makes the copy to change and publish.
     */
    public function componentsAreLocked(Bundle $bundle): bool
    {
        $isListed = Portfolio::where('bundle_id', $bundle->id)
            ->where(fn ($query) => $query->whereNotNull('platform_product_id')->orWhereNotNull('platform_product_variant_id'))
            ->exists();

        return $isListed || Transaction::where('model_type', class_basename(Product::class))
            ->where('model_id', $bundle->bundleable_id)
            ->where('state', '!=', TransactionStateEnum::CREATING)
            ->exists();
    }

    /**
     * @throws ValidationException
     */
    private function assertComponentsCanChange(Bundle $bundle, array $modelData): void
    {
        if (!Arr::get($modelData, 'products') && !Arr::get($modelData, 'payloadItems')) {
            return;
        }

        if (!$this->componentsAreLocked($bundle)) {
            return;
        }

        $items   = $bundle->items()->where('item_type', class_basename(Product::class))->get();
        $current = $items->mapWithKeys(fn (BundleItem $item) => [$item->item_id => (float) $item->quantity])->all();

        $requested = $current;
        $isChanged = false;
        foreach (Arr::get($modelData, 'payloadItems', []) as $payloadItem) {
            $item = $items->firstWhere('id', $payloadItem['bundle_item_id']);
            if (!$item) {
                $isChanged = true;
                continue;
            }
            $requested[$item->item_id] = (float) $payloadItem['quantity'];
        }

        if (Arr::get($modelData, 'products')) {
            $requested = collect($modelData['products'])
                ->mapWithKeys(fn (array $selectedProduct) => [Arr::get($selectedProduct, 'product_id') => (float) Arr::get($selectedProduct, 'quantity')])
                ->all();
        }

        ksort($current);
        ksort($requested);

        if ($isChanged || $requested !== $current) {
            throw ValidationException::withMessages([
                'products' => __('This bundle is already in your store or has been ordered, so its products cannot change. Duplicate it, change the copy and publish that instead.'),
            ]);
        }
    }

    /**
     * @param array<int, array{id: int, is_main?: bool}> $images
     */
    private function syncBundleImages(Product $product, array $images): void
    {
        $imageIds = collect($images)->pluck('id')->unique()->values();

        $product->images()->wherePivotIn('scope', ['image', 'images', 'photo'])->detach();

        foreach (Media::whereIn('id', $imageIds)->get() as $media) {
            $this->attachMediaToModel($product, $media, 'image');
        }

        $mainImageId = Arr::get(collect($images)->firstWhere('is_main', true), 'id') ?? $imageIds->first();

        $deselectedSlots = collect($this->imageTypeMapping())
            ->except(['image_id', 'audio_id'])
            ->filter(fn (string $subScope, string $slot) => $product->{$slot} && !$imageIds->contains($product->{$slot}))
            ->map(fn () => null)
            ->all();

        UpdateProductImages::run($product, [
            ...$deselectedSlots,
            'image_id' => $mainImageId,
        ]);
    }

    private function getPortfolioPresentationData(array $modelData): array
    {
        $portfolioData = [];

        if (Arr::exists($modelData, 'name')) {
            data_set($portfolioData, 'customer_product_name', Arr::get($modelData, 'name'));
        }

        if (Arr::exists($modelData, 'description')) {
            data_set($portfolioData, 'customer_description', Arr::get($modelData, 'description'));
        }

        return $portfolioData;
    }

    public function processDelete(Bundle $bundle, array $selectedProducts): array
    {
        $productIds = collect($selectedProducts)->pluck('product_id')->toArray();
        $bundleItems = BundleItem::where('bundle_id', $bundle->id)->get();
        $productDiff = array_diff($bundleItems->pluck('item_id')->toArray(), $productIds);

        foreach ($selectedProducts as $key => $selectedProduct) {
            if (in_array($selectedProduct['product_id'], $productDiff)) {
                unset($selectedProducts[$key]);
            }
        }

        BundleItem::where('bundle_id', $bundle->id)
            ->whereIn('item_id', $productDiff)
            ->delete();

        return $selectedProducts;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("crm.{$this->shop->id}.edit");
    }

    public function rules(): array
    {
        $rules = [
            'id' => ['nullable'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:15000'],
            'rrp' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'images' => ['sometimes', 'array'],
            'images.*.id' => ['sometimes', 'integer', 'exists:media,id'],
            'images.*.is_main' => ['sometimes', 'boolean'],
            'payloadItems' => ['sometimes', 'array'],
            'payloadItems.*.bundle_item_id' => ['required', 'integer', 'exists:bundle_items,id'],
            'payloadItems.*.quantity' => ['required', 'integer', 'min:1'],
            'products' => ['sometimes', 'array'],
            'products.*.product_id' => ['sometimes', 'integer', 'exists:products,id'],
            'products.*.quantity' => ['sometimes', 'integer', 'min:1'],
        ];

        if (!$this->strict) {
            $rules = $this->noStrictStoreRules($rules);
        }

        return $rules;
    }

    /**
     * @throws \Throwable
     */
    public function action(Bundle $bundle, array $modelData, int $hydratorsDelay = 0, bool $strict = true, $audit = true): Bundle
    {
        if (!$audit) {
            Portfolio::disableAuditing();
        }
        $this->asAction = true;
        $this->strict = $strict;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->customer = $bundle->customer;
        $this->initialisationFromShop($bundle->customer->shop, $modelData);

        return $this->handle($bundle, $this->validatedData);
    }

    /**
     * @throws \Throwable
     */
    public function asController(Bundle $bundle, ActionRequest $request): Bundle
    {
        $this->customer = $bundle->customer;

        $this->initialisationFromShop($bundle->customer->shop, $request);

        return $this->handle($bundle, $this->validatedData);
    }

    public string $commandSignature = 'ds:bundle:update {bundle}';

    public function asCommand(Command $command): void
    {
        $bundle = Bundle::where('id', $command->argument('bundle'))->firstOrFail();

        $faker = Faker::create();
        $modelData = [
            'name' => $faker->name,
            'code' => $faker->bothify('B-####'),
            'price' => $faker->randomFloat(2, 10, 1000),
            'rrp' => $faker->randomFloat(2, 10, 1000),
            'description' => $faker->sentence(),
            'products' => [
                ['product_id' => 151812, 'quantity' => 1],
                ['product_id' => 411847, 'quantity' => 2],
                ['product_id' => 154425, 'quantity' => 3]
            ]
        ];

        $bundle = $this->handle($bundle, $modelData);

        $command->info("Bundle [{$bundle->id}] updated successfully.");
    }
}
