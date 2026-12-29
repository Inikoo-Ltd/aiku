<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 01 Jun 2024 19:05:20 Central European Summer Time, Mijas Costa, Spain
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product;

use App\Actions\Catalogue\Asset\StoreAsset;
use App\Actions\Catalogue\HistoricAsset\StoreHistoricAsset;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateAvailableQuantity;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateBarcodeFromTradeUnit;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateForSale;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateGrossWeightFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateMarketingDimensionFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateMarketingWeightFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateProductVariants;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateHeathAndSafetyFromTradeUnits;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateExclusiveProducts;
use App\Actions\Discounts\Offer\UpdateProductCategoryOffersData;
use App\Actions\OrgAction;
use App\Actions\Traits\ModelHydrateSingleTradeUnits;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Enums\Catalogue\Asset\AssetStateEnum;
use App\Enums\Catalogue\Asset\AssetTypeEnum;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Enums\Catalogue\Product\ProductTradeConfigEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Discounts\Offer\OfferTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Discounts\Offer;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class StoreProduct extends OrgAction
{
    use WithProductHydrators;
    use WithNoStrictRules;

    private AssetStateEnum|null $state = null;

    /**
     * @throws \Throwable
     */
    public function handle(Shop|ProductCategory $parent, array $modelData): Product
    {
        data_set($modelData, 'is_for_sale', true, false);
        data_set($modelData, 'status', ProductStatusEnum::FOR_SALE, false);
        data_set($modelData, 'state', ProductStateEnum::ACTIVE, false);

        $tradeUnits = null;
        if ($this->strict) {
            $tradeUnits = Arr::pull($modelData, 'trade_units', []);
        }


        data_set($modelData, 'organisation_id', $parent->organisation_id);
        data_set($modelData, 'group_id', $parent->group_id);

        if ($parent instanceof Shop) {
            $shop = $parent;
            data_set($modelData, 'shop_id', $parent->id);
        } else {
            $shop = $parent->shop;
            data_set($modelData, 'shop_id', $parent->shop_id);
            data_set($modelData, 'department_id', $parent->department_id);

            if ($parent->type == ProductCategoryTypeEnum::FAMILY) {
                data_set($modelData, 'family_id', $parent->id);
                if ($parent->subDepartment) {
                    data_set($modelData, 'sub_department_id', $parent->subDepartment->id);
                }
            }
            if ($parent->type == ProductCategoryTypeEnum::DEPARTMENT) {
                data_set($modelData, 'department_id', $parent->id);
            }
        }
        data_set($modelData, 'currency_id', $shop->currency_id);
        data_set($modelData, 'bucket_images', $this->strict);

        if ($shop->language->code == 'en') {
            data_set($modelData, 'is_name_reviewed', true);
            data_set($modelData, 'is_description_title_reviewed', true);
            data_set($modelData, 'is_description_reviewed', true);
            data_set($modelData, 'is_description_extra_reviewed', true);
        }

        $product = DB::transaction(function () use ($shop, $modelData, $tradeUnits) {
            /** @var Product $product */
            $product = $shop->products()->create($modelData);
            $product->stats()->create();

            if ($product->exclusive_for_customer_id) {
                $product->exclusiveCustomers()->attach($product->exclusive_for_customer_id);
            }

            if ($tradeUnits) {
                $product = SyncProductTradeUnits::run($product, $tradeUnits);
            }


            ProductHydrateHeathAndSafetyFromTradeUnits::run($product);
            $product = ModelHydrateSingleTradeUnits::run($product);
            $product = ProductHydrateForSale::run($product);
            ProductHydrateGrossWeightFromTradeUnits::run($product);
            ProductHydrateBarcodeFromTradeUnit::run($product);
            ProductHydrateMarketingWeightFromTradeUnits::run($product);
            ProductHydrateMarketingDimensionFromTradeUnits::run($product);

            if ($product->is_main) {
                $product->updateQuietly([
                    'main_product_id' => $product->id
                ]);
            }


            $product->refresh();

            $product = $this->createAsset($product);
            ProductHydrateAvailableQuantity::run($product);
            $product->refresh();

            return $product;
        });


        ProductHydrateProductVariants::dispatch($product->main_product_id)->delay($this->hydratorsDelay);

        if ($product->exclusive_for_customer_id) {
            CustomerHydrateExclusiveProducts::dispatch($product->exclusive_for_customer_id)->delay($this->hydratorsDelay);
        }

        if ($parent instanceof ProductCategory && $parent->type == ProductCategoryTypeEnum::FAMILY) {
            $offer = Offer::where('trigger_id', $parent->id)
                ->where('trigger_type', class_basename(ProductCategory::class))
                ->where('type', OfferTypeEnum::CATEGORY_QUANTITY_ORDERED_ORDER_INTERVAL->value)
                ->with('offerAllowances')
                ->first();

            if ($offer) {
                // Generate offers data based on the parents offer data
                $offerData = UpdateProductCategoryOffersData::make()->getBasicOfferData($offer);
                UpdateProductCategoryOffersData::make()->updateModelOfferData($product, $offerData, $offer);
            }
        }

        $this->productHydrators($product);


        //todo create an action to add this product to a existing variant as minion or a leader (check master product to see id applicable)


        return $product;
    }


    private function createAsset(Product $product): Product
    {
        $asset = StoreAsset::run(
            $product,
            [
                'type'    => AssetTypeEnum::PRODUCT,
                'is_main' => $product->is_main,
                'state'   => match ($product->state) {
                    ProductStateEnum::IN_PROCESS => AssetStateEnum::IN_PROCESS,
                    ProductStateEnum::ACTIVE => AssetStateEnum::ACTIVE,
                    ProductStateEnum::DISCONTINUING => AssetStateEnum::DISCONTINUING,
                    ProductStateEnum::DISCONTINUED => AssetStateEnum::DISCONTINUED,
                }
            ],
            $this->hydratorsDelay
        );

        $product->updateQuietly(
            [
                'asset_id' => $asset->id
            ]
        );
        $product->refresh();
        $historicAsset = StoreHistoricAsset::run(
            $product,
            [
                'source_id' => $product->historic_source_id
            ],
            $this->hydratorsDelay
        );

        $asset->updateQuietly(
            [
                'current_historic_asset_id' => $historicAsset->id,
            ]
        );
        $product->updateQuietly(
            [
                'current_historic_asset_id' => $historicAsset->id,
            ]
        );

        return $product;
    }


    public function rules(): array
    {
        $codeRule = [
            'required',
            'max:64',
            $this->shop->type == ShopTypeEnum::EXTERNAL ? 'string' : new AlphaDashDot(),
            Rule::notIn(['export', 'create', 'upload']),
        ];

        if ($this->shop->type != ShopTypeEnum::EXTERNAL) {
            $codeRule[] = new IUnique(
                table: 'assets',
                extraConditions: [
                    ['column' => 'shop_id', 'value' => $this->shop->id],
                    ['column' => 'state', 'operator' => '!=', 'value' => ProductStateEnum::DISCONTINUED->value],
                    ['column' => 'deleted_at', 'operator' => 'null'],
                ]
            );
        }


        $rules = [
            'code'              => $codeRule,
            'name'              => ['required', 'max:250', 'string'],
            'state'             => ['sometimes', 'required', Rule::enum(ProductStateEnum::class)],
            'family_id'         => [
                'sometimes',
                'required',
                Rule::exists('product_categories', 'id')
                    ->where('shop_id', $this->shop->id)
                    ->where('type', ProductCategoryTypeEnum::FAMILY)
            ],
            'department_id'     => [
                'sometimes',
                'required',
                Rule::exists('product_categories', 'id')
                    ->where('shop_id', $this->shop->id)
                    ->where('type', ProductCategoryTypeEnum::DEPARTMENT)
            ],
            'price'             => ['required', 'numeric', 'min:0'],
            'unit'              => ['sometimes', 'required', 'string'],
            'rrp'               => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'description'       => ['sometimes', 'required', 'max:15000'],
            'data'              => ['sometimes', 'array'],
            'settings'          => ['sometimes', 'array'],
            'is_main'           => ['required', 'boolean'],
            'units'             => ['sometimes', 'numeric'],

            'has_independent_units' => ['sometimes', 'boolean'],
            'description_title' => ['sometimes', 'string', 'nullable', 'max:300'],
            'description_extra' => ['sometimes', 'string', 'nullable', 'max:15000'],

            'main_product_id'           => [
                'sometimes',
                'nullable',
                Rule::exists('products', 'id')
                    ->where('shop_id', $this->shop->id)
            ],
            'variant_ratio'             => ['sometimes', 'required', 'numeric', 'gt:0'],
            'variant_is_visible'        => ['sometimes', 'required', 'boolean'],
            'exclusive_for_customer_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where('shop_id', $this->shop->id)
            ],
            'master_product_id'         => ['sometimes'],
            'marketplace_id'            => [
                'sometimes',
                Rule::unique('products', 'marketplace_id')->where(function ($query) {
                    $query->where('group_id', $this->shop->group_id);
                    if ($this->shop->engine === ShopEngineEnum::WIX) {
                        $query->where('shop_id', $this->shop->id)
                            ->where('marketplace_second_id', $this->get('marketplace_second_id'));
                    }
                })
            ],
            'marketing_weight'          => ['sometimes', 'numeric', 'min:0'],
            'gross_weight'              => ['sometimes', 'numeric', 'min:0'],
            'marketing_dimensions'      => ['sometimes'],
            'is_bundle'      => ['sometimes', 'boolean'],
        ];

        if ($this->state == ProductStateEnum::DISCONTINUED) {
            $rules['code'] = [
                'required',
                'max:32',
                'alpha_dash',
            ];
        }


        if (!$this->strict) {
            $rules                              = $this->noStrictStoreRules($rules);
            $rules['historic_source_id']        = ['sometimes', 'required', 'string', 'max:255'];
            $rules['marketplace_second_id']     = ['sometimes', 'nullable', 'string'];
            $rules['state']                     = ['required', Rule::enum(ProductStateEnum::class)];
            $rules['status']                    = ['required', Rule::enum(ProductStatusEnum::class)];
            $rules['trade_config']              = ['required', Rule::enum(ProductTradeConfigEnum::class)];
            $rules['gross_weight']              = ['sometimes', 'integer', 'gt:0'];
            $rules['exclusive_for_customer_id'] = ['sometimes', 'nullable', 'integer'];
            $rules['description']               = ['sometimes', 'nullable', 'max:65500'];
        } else {
            $rules['trade_units'] = ['nullable', 'array'];
        }

        return $rules;
    }


    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if ($this->shop->fulfilment) {
            return $request->user()->authTo([
                "fulfilment-shop.{$this->shop->fulfilment->id}.edit",
                "supervisor-fulfilment-shop.{$this->shop->fulfilment->id}",
            ]);
        }

        return $request->user()->authTo("products.{$this->shop->id}.edit");
    }

    /**
     * @throws \Throwable
     */
    public function inShop(Shop $shop, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromShop($shop, $request);
        $this->handle($shop, $this->validatedData);

        return Redirect::route('grp.org.shops.show.catalogue.products.index', $shop);
    }

    /**
     * @throws \Throwable
     */
    public function inFulfilment(Organisation $organisation, Fulfilment $fulfilment, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromShop($fulfilment->shop, $request);
        $product = $this->handle($fulfilment->shop, $this->validatedData);

        return Redirect::route('grp.org.fulfilments.show.catalogue.physical_goods.show', [
            'organisation' => $organisation->slug,
            'fulfilment'   => $fulfilment->slug,
            'product'      => $product->slug
        ]);
    }

    /**
     * @throws \Throwable
     */
    public function inFamily(Organisation $organisation, Shop $shop, ProductCategory $family, ActionRequest $request): RedirectResponse
    {
        abort_unless($family->shop_id === $shop->id, 404);
        $this->initialisationFromShop($shop, $request);
        $this->handle($family, $this->validatedData);

        return Redirect::route('grp.org.shops.show.catalogue.families.show.products.index', [$organisation->slug, $shop->slug, $family->slug]);
    }

    /**
     * @throws \Throwable
     */
    public function action(Shop|ProductCategory $parent, array $modelData, int $hydratorsDelay = 0, $strict = true, $audit = true): Product
    {
        if (!$audit) {
            Product::disableAuditing();
        }

        $this->hydratorsDelay = $hydratorsDelay;
        $this->asAction       = true;
        $this->strict         = $strict;

        if ($parent instanceof Shop) {
            $shop = $parent;
        } else {
            $shop = $parent->shop;
        }

        $this->initialisationFromShop($shop, $modelData);

        return $this->handle($parent, $this->validatedData);
    }

}
