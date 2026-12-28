<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 01 Jun 2024 19:05:20 Central European Summer Time, Mijas Costa, Spain
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product;

use App\Actions\Catalogue\Product\Hydrators\ProductHydrateLabelInfoFromTradeUnits;
use App\Actions\Catalogue\Variant\StoreVariantFromMaster;
use App\Actions\OrgAction;
use App\Actions\Helpers\Translations\TranslateModel;
use App\Actions\Web\Webpage\PublishWebpage;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Product;
use App\Models\Masters\MasterAsset;
use Illuminate\Support\Arr;

class StoreProductFromMasterProduct extends OrgAction
{
    public string $jobQueue = 'urgent';

    /**
     * @throws \Throwable
     */
    public function handle(MasterAsset $masterAsset, array $modelData, $generateVariant = true, $ignoreCreateWebpage = false): void
    {
        if (!$masterAsset->masterFamily) {
            return;
        }

        $productCategories = $masterAsset->masterFamily->productCategories;

        if ($productCategories) {
            foreach ($productCategories as $productCategory) {
                $shop = $productCategory->shop;
                if (isset($modelData['shop_products']) && !array_key_exists($shop->id, $modelData['shop_products'])) {
                    continue;
                }

                $shopProductData = isset($modelData['shop_products'][$shop->id]) ? $modelData['shop_products'][$shop->id] : [];

                $createInShop = Arr::get($shopProductData, 'create_in_shop');

                if ($createInShop == 'Yes') {
                    $price = $masterAsset->getPriceFromCurrency($shop->currency) ;
                    $rrp   = $masterAsset->getRrpFromCurrency($shop->currency);

                    $tradeUnits = [];
                    foreach ($masterAsset->tradeUnits as $tradeUnit) {
                        $tradeUnits[$tradeUnit->id] = [
                            'id'       => $tradeUnit->id,
                            'quantity' => $tradeUnit->pivot->quantity,
                        ];
                    }

                    $isMain = $masterAsset->is_main;

                    $data   = [
                        'code'                      => $masterAsset->code,
                        'name'                      => $masterAsset->name,
                        'description'               => $masterAsset->description,
                        'description_title'         => $masterAsset->description_title,
                        'description_extra'         => $masterAsset->description_extra,
                        'price'                     => $price,
                        'rrp'                       => $rrp,
                        'unit'                      => $masterAsset->unit,
                        'units'                     => $masterAsset->units,
                        'trade_units'               => $tradeUnits,
                        'master_product_id'         => $masterAsset->id,
                        'state'                     => ProductStateEnum::ACTIVE,
                        'status'                    => ProductStatusEnum::FOR_SALE,
                        'is_main'                   => $isMain,
                        'is_for_sale'               => data_get($modelData, 'is_for_sale') ?? $masterAsset->is_for_sale ?? true,
                        'is_golden_product'         => $masterAsset->is_golden_product,
                        'is_indivisible'            => $masterAsset->is_indivisible,
                        'is_minion_variant'         => !$isMain,
                    ];

                    if (count($tradeUnits) > 1) {
                        data_set($data, 'gross_weight', $masterAsset->gross_weight);
                        data_set($data, 'marketing_weight', $masterAsset->marketing_weight);
                    }

                    $product = Product::where('shop_id', $shop->id)
                        ->whereRaw("lower(code) = lower(?)", [$masterAsset->code])
                        ->first();
                    if ($product) {
                        data_set($data, 'family_id', $productCategory->id);
                        data_set($data, 'trade_units', $tradeUnits);

                        $this->updateFoundProduct($product, $data, ($isMain && !$ignoreCreateWebpage), $generateVariant);

                        continue;
                    }
                    $product = StoreProduct::run($productCategory, $data);
                    $product->refresh();
                    ProductHydrateLabelInfoFromTradeUnits::run($product);
                    CloneProductImagesFromTradeUnits::run($product);
                    $product->refresh();

                    if ($isMain && !$ignoreCreateWebpage) {
                        $webpage = StoreProductWebpage::run($product);
                        PublishWebpage::make()->action($webpage, [
                            'comment' => 'first publish'
                        ]);
                    }

                    if ($generateVariant) {
                        $product = $this->setVariantData($product, $masterAsset);
                    }


                    TranslateModel::dispatch(
                        model: $product,
                        translationData: Arr::only($data, [
                            'unit',
                            'name',
                            'description',
                            'description_title',
                            'description_extra'
                        ]),
                        overwrite: true
                    );
                }
            }
        }
    }

    /**
     * @throws \Throwable
     */
    public function setVariantData(Product $product, MasterAsset $masterAsset): Product
    {
        $masterVariant = $masterAsset->masterVariant;

        if ($masterVariant) {
            $variant = $masterAsset->masterVariant->variants()->where('shop_id', $product->shop->id)->first();
            $leader  = $masterVariant->leaderMasterProduct?->products()->where('shop_id', $product->shop->id)->first();
            if (!$variant && !$leader) {
                return $product;
            }
            if (!$variant) {
                $variant = StoreVariantFromMaster::make()->action(
                    $masterAsset->masterVariant,
                    $product->shop,
                    [
                        'data' => $masterAsset->masterVariant->data,
                    ]
                );
            }
            $product->update([
                'variant_id' => $variant->id,
            ]);
            if ($leader?->id == $product->id) {
                $product->update([
                    'is_main'           => true,
                    'is_minion_variant' => false,
                    'is_variant_leader' => true,
                ]);
            }
        }

        return $product;
    }


    /**
     * @throws \Throwable
     */
    public function updateFoundProduct(Product $product, array $modelData, bool $createWebpage, bool $generateVariant = true): void
    {
        $modelData = Arr::except($modelData, CatalogueTextVersion::restoredFields($product));
        $product = UpdateProduct::run($product, $modelData);
        ProductHydrateLabelInfoFromTradeUnits::run($product);
        CloneProductImagesFromTradeUnits::run($product);
        $product->refresh();
        if ($product->masterProduct && $generateVariant) {
            $this->setVariantData($product, $product->masterProduct);
        }
        if ($createWebpage && $product->webpage === null) {
            $webpage = StoreProductWebpage::run($product);
            PublishWebpage::make()->action($webpage, [
                'comment' => 'first publish'
            ]);
        }
        TranslateModel::dispatch(
            $product,
            Arr::only($modelData, ['name', 'description', 'description_title', 'description_extra'])
        );
    }

    public function rules(): array
    {
        return [
            'shop_products'     => ['sometimes', 'array'],
            'is_minion_variant' => ['sometimes', 'boolean'],
            'is_for_sale'       => ['sometimes', 'boolean']
        ];
    }

    /**
     * @throws \Throwable
     */
    public function action(MasterAsset $masterAsset, array $modelData, int $hydratorsDelay = 0, $strict = true, $audit = true, $generateVariant = true, $ignoreCreateWebpage = false): void
    {
        if (!$audit) {
            Product::disableAuditing();
        }

        $this->hydratorsDelay = $hydratorsDelay;
        $this->asAction       = true;
        $this->strict         = $strict;

        $group = $masterAsset->group;

        $this->initialisationFromGroup($group, $modelData);

        $this->handle($masterAsset, $this->validatedData, $generateVariant, $ignoreCreateWebpage);
    }

}
