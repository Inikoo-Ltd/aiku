<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 27 Dec 2024 21:46:46 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset;

use App\Actions\Catalogue\Product\StoreProductFromMasterProduct;
use App\Actions\Masters\MasterProductCategory\Hydrators\MasterDepartmentHydrateMasterAssets;
use App\Actions\Masters\MasterProductCategory\Hydrators\MasterFamilyHydrateMasterAssets;
use App\Actions\Masters\MasterShop\Hydrators\MasterShopHydrateMasterAssets;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateMasterAssets;
use App\Actions\Traits\Authorisations\WithMastersEditAuthorisation;
use App\Actions\Traits\WithMasterAssetTradeUnits;
use App\Actions\Traits\ModelHydrateSingleTradeUnits;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\Masters\MasterAsset\MasterAssetTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMasterAsset extends OrgAction
{
    use WithNoStrictRules;
    use WithMastersEditAuthorisation;
    use WithMasterAssetTradeUnits;

    /**
     * @var \App\Models\Masters\MasterProductCategory
     */
    private MasterProductCategory $masterFamily;

    /**
     * @throws \Throwable
     */
    public function handle(MasterProductCategory $masterFamily, array $modelData): MasterAsset
    {
        $isMain          = Arr::get($modelData, 'is_main', true);
        $isMinionVariant = false;
        if (Arr::has($modelData, 'is_minion_variant')) {
            $isMinionVariant = Arr::get($modelData, 'is_minion_variant', false);
            $isMain          = !$isMinionVariant;
        }

        data_set($modelData, 'is_main', $isMain);
        data_set($modelData, 'is_minion_variant', $isMinionVariant);


        $tradeUnits   = Arr::pull($modelData, 'trade_units', []);
        $shopProducts = Arr::pull($modelData, 'shop_products', []);

        $unitsFromTradeUnits = $this->getUnitsFromTradeUnits($tradeUnits);
        $hasIndependentUnits = Arr::get($modelData, 'has_independent_units', false);
        if (!$hasIndependentUnits) {
            data_set($modelData, 'units', $unitsFromTradeUnits['units'] ?? Arr::get($modelData, 'units', 1));
        }
        if (count($tradeUnits) > 1 && !($hasIndependentUnits && Arr::get($modelData, 'unit'))) {
            data_set($modelData, 'unit', $unitsFromTradeUnits['unit']);
        }

        data_set($modelData, 'group_id', $masterFamily->group_id);

        data_set($modelData, 'master_department_id', $masterFamily->master_department_id);
        data_set($modelData, 'master_shop_id', $masterFamily->master_shop_id);
        data_set($modelData, 'master_family_id', $masterFamily->id);
        if ($masterFamily->master_sub_department_id) {
            data_set($modelData, 'master_sub_department_id', $masterFamily->master_sub_department_id);
        }

        data_set($modelData, 'bucket_images', $this->strict);

        if (Arr::has($modelData, 'master_prices')) {
            $eurPrice = data_get($modelData, 'master_prices.EUR.value');
            if ($eurPrice) {
                data_set($modelData, 'price', $eurPrice);
            }
        }

        if (Arr::has($modelData, 'master_rrps')) {
            $eurRRP = data_get($modelData, 'master_rrps.EUR.value');
            if ($eurRRP) {
                data_set($modelData, 'rrp', $eurRRP);
            }
        }

        $masterAsset = DB::transaction(function () use ($masterFamily, $modelData, $tradeUnits, $shopProducts) {
            /** @var MasterAsset $masterAsset */
            $masterAsset = $masterFamily->masterAssets()->create($modelData);
            $masterAsset->stats()->create();

            foreach (TimeSeriesFrequencyEnum::cases() as $frequency) {
                $masterAsset->timeSeries()->create(['frequency' => $frequency]);
            }

            $this->processTradeUnits($masterAsset, $tradeUnits);
            $masterAsset->refresh();

            if ($masterAsset->type == MasterAssetTypeEnum::PRODUCT && count($shopProducts) > 0) {
                $isForSale = data_get($modelData, 'is_for_sale', true);
                StoreProductFromMasterProduct::dispatch(
                    $masterAsset,
                    [
                        'shop_products' => $shopProducts,
                        'is_for_sale'   => $isForSale
                    ],
                    generateVariant:true,
                    ignoreCreateWebpage: !$isForSale
                );
            }

            return ModelHydrateSingleTradeUnits::run($masterAsset);
        });

        CloneMasterAssetImagesFromTradeUnits::run($masterAsset);

        if ($masterAsset->type == MasterAssetTypeEnum::PRODUCT) {
            $this->linkExistingShopProducts($masterAsset);
        }

        GroupHydrateMasterAssets::dispatch($masterFamily->group)->delay($this->hydratorsDelay);
        MasterShopHydrateMasterAssets::dispatch($masterAsset->masterShop)->delay($this->hydratorsDelay);
        if ($masterAsset->masterdepartment) {
            MasterDepartmentHydrateMasterAssets::dispatch($masterAsset->masterDepartment)->delay($this->hydratorsDelay);
        }
        if ($masterAsset->masterFamily) {
            MasterFamilyHydrateMasterAssets::dispatch($masterAsset->masterFamily)->delay($this->hydratorsDelay);
        }

        return $masterAsset;
    }

    private function linkExistingShopProducts(MasterAsset $masterAsset): void
    {
        Product::whereIn('shop_id', $masterAsset->masterFamily->productCategories()->select('shop_id'))
            ->whereNull('master_product_id')
            ->whereRaw('lower(code) = lower(?)', [$masterAsset->code])
            ->each(fn (Product $product) => MatchAssetsToMaster::run($product->asset));
    }

    public function rules(): array
    {
        $rules = [
            'code'                     => [
                'required',
                'max:32',
                new AlphaDashDot(),
                new IUnique(
                    table: 'master_assets',
                    extraConditions: [
                        ['column' => 'master_shop_id', 'value' => $this->masterFamily->master_shop_id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                    ]
                ),
            ],
            'name'                     => ['required', 'max:250', 'string'],
            'master_family_id'         => [
                'sometimes',
                'nullable',
                Rule::exists('master_product_categories', 'id')
                    ->where('master_shop_id', $this->masterFamily->master_shop_id)
                    ->where('type', ProductCategoryTypeEnum::FAMILY)
            ],
            'master_sub_department_id' => [
                'sometimes',
                'nullable',
                Rule::exists('master_product_categories', 'id')
                    ->where('master_shop_id', $this->masterFamily->master_shop_id)
                    ->where('type', ProductCategoryTypeEnum::SUB_DEPARTMENT)
            ],
            'image_id'                 => ['sometimes', 'required', Rule::exists('media', 'id')->where('group_id', $this->group->id)],
            // Free of charge is a real price, 129 masters hold it; UpdateMasterAsset already allows it
            'price'                    => ['sometimes', 'numeric', 'min:0'],
            'unit'                     => ['sometimes', 'required', 'string'],
            'rrp'                      => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'description'              => ['sometimes', 'nullable', 'max:15000'],
            'data'                     => ['sometimes', 'array'],
            'is_main'                  => ['sometimes', 'boolean'],
            'main_master_asset_id'     => [
                'sometimes',
                'nullable',
                Rule::exists('master_assets', 'id')
                    ->where('group_id', $this->group->id)
            ],
            'variant_ratio'            => ['sometimes', 'required', 'numeric', 'gt:0'],
            'variant_is_visible'       => ['sometimes', 'required', 'boolean'],
            'trade_units'              => ['sometimes', 'array', 'nullable'],
            'type'                     => ['required', Rule::enum(MasterAssetTypeEnum::class)],
            'shop_products'            => ['sometimes', 'array'],
            'units'                    => ['sometimes'],

            'has_independent_units'    => ['sometimes', 'boolean'],
            'description_title'        => ['sometimes', 'string', 'nullable', 'max:300'],
            'description_extra'        => ['sometimes', 'string', 'nullable', 'max:15000'],
            'marketing_weight'         => ['sometimes', 'numeric', 'min:0'],
            'gross_weight'             => ['sometimes', 'numeric', 'min:0'],
            'marketing_dimensions'     => ['sometimes'],
            'is_minion_variant'        => ['sometimes', 'boolean'],
            'is_for_sale'              => ['sometimes', 'boolean'],
            // Master Prices
            'master_prices'                => ['sometimes', 'array'],
            'master_prices.*.value'        => ['sometimes', 'nullable', 'numeric', 'gte:0'],
            'master_prices.*.independent'  => ['sometimes', 'boolean'],
            // Master RRPs | This is per unit btw
            'master_rrps'                   => ['sometimes', 'array'],
            'master_rrps.*.value'           => ['sometimes', 'nullable', 'numeric', 'gte:0'],
            'master_rrps.*.independent'     => ['sometimes', 'boolean'],

        ];

        if (!$this->strict) {
            $rules['status'] = ['sometimes', 'required', 'boolean'];
            $rules           = $this->noStrictStoreRules($rules);
        }

        return $rules;
    }

    /**
     * @throws \Throwable
     */
    public function afterValidator(Validator $validator): void
    {
        if ($this->strict) {
            $this->validateTradeUnitQuantities($validator, Arr::get($validator->getData(), 'trade_units') ?? []);
        }
    }

    public function action(MasterProductCategory $masterFamily, array $modelData, int $hydratorsDelay = 0, $strict = true, $audit = true): MasterAsset
    {
        if (!$audit) {
            MasterAsset::disableAuditing();
        }

        $this->masterFamily   = $masterFamily;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->asAction       = true;
        $this->strict         = $strict;


        $this->initialisationFromGroup($masterFamily->group, $modelData);

        return $this->handle($masterFamily, $this->validatedData);
    }

}
