<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 03 May 2023 11:42:32 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\TradeUnit;

use App\Actions\Catalogue\Product\CloneProductAttachmentsFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateBarcodeFromTradeUnit;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateMarketingIngredientsFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateHeathAndSafetyFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateLabelInfoFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateGrossWeightFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateMarketingWeightFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateMarketingDimensionFromTradeUnits;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateGrossWeightFromTradeUnits;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateHealthAndSafetyFromTradeUnits;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateLabelInfoFromTradeUnits;
use App\Actions\Goods\Stock\Hydrators\StockHydrateGrossWeightFromTradeUnits;
use App\Actions\Goods\Stock\Hydrators\StockHydrateGbOrigin;
use App\Actions\Goods\Stock\SyncStockCosmeticFromCpnp;
use App\Actions\Goods\TradeUnitFamily\Hydrators\TradeUnitFamilyHydrateTradeUnits;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateMarketingWeightFromTradeUnits;
use App\Actions\Masters\MasterAsset\UpdateMasterAsset;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateTradeUnits;
use App\Enums\Goods\TradeUnit\TradeUnitLabelPresenceEnum;
use App\Enums\Goods\TradeUnit\TradeUnitBatteryTypeEnum;
use App\Enums\Goods\TradeUnit\TradeUnitElectronicsCategoryEnum;
use App\Enums\Goods\TradeUnit\TradeUnitBestBeforeEnum;
use App\Enums\Goods\TradeUnit\TradeUnitMarketEnum;
use App\Enums\Goods\TradeUnit\TradeUnitNonPackagingMaterialEnum;
use App\Enums\Goods\TradeUnit\TradeUnitPackagingWeightEnum;
use App\Enums\Goods\TradeUnit\TradeUnitPackagingMaterialEnum;
use App\Enums\Masters\MasterAsset\MasterAssetTypeEnum;
use App\Models\Helpers\Country;
use App\Stubs\Migrations\HasDangerousGoodsFields;
use App\Actions\OrgAction;
use App\Actions\Helpers\Brand\AttachBrandToModel;
use App\Actions\Helpers\Tag\AttachTagsToModel;
use App\Actions\Traits\Authorisations\WithComplianceEditing;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Http\Resources\Goods\TradeUnitResource;
use App\Models\Goods\TradeUnit;
use App\Models\Helpers\Barcode;
use App\Models\Inventory\OrgStock;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use App\Stubs\Migrations\HasProductInformation;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class UpdateTradeUnit extends OrgAction
{
    use WithActionUpdate;
    use WithNoStrictRules;
    use WithComplianceEditing;
    use HasDangerousGoodsFields;
    use HasProductInformation;


    private TradeUnit $tradeUnit;

    public function handle(TradeUnit $tradeUnit, array $modelData): TradeUnit
    {
        if (Arr::has($modelData, 'origin_country_id')) {
            if (Arr::get($modelData, 'origin_country_id') == null) {
                data_set($modelData, 'country_of_origin', null);
            } else {
                $country = Country::find(Arr::get($modelData, 'origin_country_id'));
                if ($country) {
                    data_set($modelData, 'country_of_origin', $country->iso3, false);
                } else {
                    data_set($modelData, 'country_of_origin', null, false);
                }
            }
        }

        if (Arr::has($modelData, 'name_i8n')) {
            UpdateTradeUnitTranslationsFromUpdate::make()->action($tradeUnit, [
                'translations' => [
                    'name' => Arr::pull($modelData, 'name_i8n')
                ]
            ]);
        }

        if (Arr::has($modelData, 'barcode_id')) {
            $barcode = Barcode::find(data_get($modelData, 'barcode_id'));
            data_set($modelData, 'barcode', $barcode?->number);
        }

        if (Arr::has($modelData, 'description_title_i8n')) {
            UpdateTradeUnitTranslationsFromUpdate::make()->action($tradeUnit, [
                'translations' => [
                    'description_title' => Arr::pull($modelData, 'description_title_i8n')
                ]
            ]);
        }

        if (Arr::has($modelData, 'description_i8n')) {
            UpdateTradeUnitTranslationsFromUpdate::make()->action($tradeUnit, [
                'translations' => [
                    'description' => Arr::pull($modelData, 'description_i8n')
                ]
            ]);
        }

        if (Arr::has($modelData, 'description_extra_i8n')) {
            UpdateTradeUnitTranslationsFromUpdate::make()->action($tradeUnit, [
                'translations' => [
                    'description_extra' => Arr::pull($modelData, 'description_extra_i8n')
                ]
            ]);
        }

        if (Arr::has($modelData, 'tags')) {
            AttachTagsToModel::make()->action($tradeUnit, [
                'tags_id' => Arr::pull($modelData, 'tags')
            ], true);
        }

        if (Arr::has($modelData, 'brands')) {
            AttachBrandToModel::make()->action($tradeUnit, [
                'brand_id' => Arr::pull($modelData, 'brands')
            ]);
        }

        if (Arr::has($modelData, 'ingredients')) {
            SyncIngredientsToTradeUnit::make()->action($tradeUnit, [
                'ingredients' => Arr::pull($modelData, 'ingredients') ?? []
            ]);
        }

        $oldTradeUnitFamily = null;
        if (Arr::has($modelData, 'trade_unit_family_id')) {
            $oldTradeUnitFamily = $tradeUnit->tradeUnitFamily;
        }

        if (Arr::has($modelData, 'is_for_sale')) {
            data_set($modelData, 'not_for_sale_since', Arr::get($modelData, 'is_for_sale') ? null : now());
        }

        foreach (TradeUnitLabelPresenceEnum::values() as $labelPresenceField) {
            if (Arr::has($modelData, $labelPresenceField)) {
                data_set($modelData, 'label_info.'.$labelPresenceField, (bool) Arr::pull($modelData, $labelPresenceField));
            }
        }

        foreach (['markets', 'languages', 'best_before'] as $labelInfoField) {
            if (Arr::has($modelData, $labelInfoField)) {
                data_set($modelData, 'label_info.'.$labelInfoField, Arr::pull($modelData, $labelInfoField));
            }
        }

        if (Arr::has($modelData, 'label_info_approved')) {
            data_set($modelData, 'label_info.label_info_approved', (bool) Arr::pull($modelData, 'label_info_approved'));
        }

        if (Arr::has($modelData, 'show_net_quantity')) {
            data_set($modelData, 'label_info.show_net_quantity', (bool) Arr::pull($modelData, 'show_net_quantity'));
        }

        if (Arr::has($modelData, 'packaging_material_codes')) {
            data_set($modelData, 'label_info.packaging_material_codes.value', Arr::pull($modelData, 'packaging_material_codes') ?? []);
        }

        if (Arr::has($modelData, 'packaging_material_codes_show')) {
            data_set($modelData, 'label_info.packaging_material_codes.show', (bool) Arr::pull($modelData, 'packaging_material_codes_show'));
        }

        $compliance = $modelData['compliance'] ?? $tradeUnit->compliance ?? [];
        $complianceChanged = false;
        foreach (TradeUnitNonPackagingMaterialEnum::cases() as $material) {
            if (Arr::has($modelData, $material->field())) {
                $complianceChanged = true;
                $weight              = Arr::pull($modelData, $material->field());
                if (!(float)$weight) {
                    Arr::forget($compliance, 'non_packaging_materials.'.$material->value);
                } else {
                    data_set($compliance, 'non_packaging_materials.'.$material->value, (float)$weight);
                }
            }
        }
        foreach (TradeUnitPackagingWeightEnum::cases() as $material) {
            if (Arr::has($modelData, $material->field())) {
                $complianceChanged = true;
                $weight            = Arr::pull($modelData, $material->field());
                if (!(float)$weight) {
                    Arr::forget($compliance, 'packaging_materials.'.$material->value);
                } else {
                    data_set($compliance, 'packaging_materials.'.$material->value, (float)$weight);
                }
            }
        }
        if (Arr::has($modelData, 'battery_type')) {
            $complianceChanged = true;
            $batteryType         = Arr::pull($modelData, 'battery_type');
            $batteryType ? data_set($compliance, 'batteries.type', $batteryType) : Arr::forget($compliance, 'batteries');
        }
        if (Arr::has($modelData, 'electronics_category')) {
            $complianceChanged   = true;
            $electronicsCategory = Arr::pull($modelData, 'electronics_category');
            $electronicsCategory ? data_set($compliance, 'electronics.category', $electronicsCategory) : Arr::forget($compliance, 'electronics');
        }
        if ($complianceChanged) {
            $modelData['compliance'] = $compliance;
        }
        $tradeUnit = $this->update($tradeUnit, $modelData, ['data', 'marketing_dimensions', 'label_info']);
        $tradeUnit->refresh();

        if (Arr::has($modelData, 'description')) {
            GroupHydrateTradeUnits::dispatch($tradeUnit->group)->delay(10);
        }

        if ($tradeUnit->wasChanged('name')) {
            TranslateTradeUnitName::queue($tradeUnit);
        }

        if ($tradeUnit->wasChanged('cpnp_number')) {
            SyncStockCosmeticFromCpnp::run($tradeUnit);
        }

        if ($tradeUnit->wasChanged('origin_country_id')) {
            $tradeUnit->stocks()->get()->each(fn ($stock) => StockHydrateGbOrigin::run($stock));
        }

        if ($tradeUnit->wasChanged('type')) {
            foreach ($tradeUnit->masterAssets as $masterAsset) {
                if ($masterAsset->is_single_trade_unit) {
                    UpdateMasterAsset::run($masterAsset, [
                        'unit' => $tradeUnit->type,
                    ]);
                }
            }
        }

        if ($tradeUnit->wasChanged('is_for_sale')) {
            foreach ($tradeUnit->masterAssets()->where('type', MasterAssetTypeEnum::PRODUCT)->get() as $masterProduct) {
                UpdateMasterAsset::run($masterProduct, [
                    'is_for_sale'                  => $tradeUnit->is_for_sale,
                    'not_for_sale_from_trade_unit' => !$tradeUnit->is_for_sale
                ]);
            }

            foreach ($tradeUnit->products as $product) {
                UpdateProduct::run($product, [
                    'is_for_sale'                  => $tradeUnit->is_for_sale,
                    'not_for_sale_from_master'     => false,
                    'not_for_sale_from_trade_unit' => !$tradeUnit->is_for_sale
                ]);
            }
        }

        if ($tradeUnit->wasChanged('marketing_dimensions')) {
            foreach ($tradeUnit->products as $product) {
                ProductHydrateMarketingDimensionFromTradeUnits::dispatch($product);
            }
            foreach ($tradeUnit->masterAssets as $masterAsset) {
                ProductHydrateMarketingDimensionFromTradeUnits::dispatch($masterAsset);
            }
        }

        if ($tradeUnit->wasChanged('gross_weight')) {
            foreach ($tradeUnit->stocks as $stock) {
                StockHydrateGrossWeightFromTradeUnits::dispatch($stock);
            }
            foreach ($tradeUnit->products as $product) {
                ProductHydrateGrossWeightFromTradeUnits::dispatch($product);
            }
            foreach ($tradeUnit->masterAssets as $masterAsset) {
                MasterAssetHydrateGrossWeightFromTradeUnits::dispatch($masterAsset->id);
            }
        }

        if ($tradeUnit->wasChanged('marketing_weight')) {
            foreach ($tradeUnit->products as $product) {
                ProductHydrateMarketingWeightFromTradeUnits::dispatch($product);
            }
            foreach ($tradeUnit->masterAssets as $masterAsset) {
                MasterAssetHydrateMarketingWeightFromTradeUnits::dispatch($masterAsset->id);
            }
        }

        if ($tradeUnit->wasChanged('marketing_ingredients')) {
            foreach ($tradeUnit->products as $product) {
                ProductHydrateMarketingIngredientsFromTradeUnits::run($product);
            }

            foreach ($tradeUnit->masterAssets as $masterAsset) {
                ProductHydrateMarketingIngredientsFromTradeUnits::run($masterAsset);
            }
        }

        if ($tradeUnit->wasChanged('trade_unit_family_id')) {
            if ($oldTradeUnitFamily) {
                TradeUnitFamilyHydrateTradeUnits::dispatch($oldTradeUnitFamily);
            }
            TradeUnitFamilyHydrateTradeUnits::dispatch($tradeUnit->tradeUnitFamily);
            foreach ($tradeUnit->products as $product) {
                CloneProductAttachmentsFromTradeUnits::dispatch($product);
            }
        }

        $dangerousGoodsFields     = $this->getDangerousGoodsFieldNames();
        $productInformationFields = $this->getProductInformationFieldNames();

        $fieldsForProductsUpdated = false;

        foreach (array_merge($dangerousGoodsFields, $productInformationFields) as $field) {
            if ($tradeUnit->wasChanged($field)) {
                $fieldsForProductsUpdated = true;
                break;
            }
        }

        if ($fieldsForProductsUpdated) {
            // Hydrate Master Assets/Product
            foreach ($tradeUnit->masterAssets as $masterAsset) {
                MasterAssetHydrateHealthAndSafetyFromTradeUnits::run($masterAsset);
            }
            // Hydrate Products
            if ($tradeUnit->products->count() > 500) {
                // If a trade unit is linked with more than 500 products, use a horizon
                foreach ($tradeUnit->products as $product) {
                    ProductHydrateHeathAndSafetyFromTradeUnits::dispatch($product);
                }
            } else {
                // If a trade unit is linked with 500 or fewer products, brute force it
                foreach ($tradeUnit->products as $product) {
                    ProductHydrateHeathAndSafetyFromTradeUnits::run($product);
                }
            }
        }

        if ($tradeUnit->wasChanged('label_info')) {
            foreach ($tradeUnit->masterAssets as $masterAsset) {
                MasterAssetHydrateLabelInfoFromTradeUnits::run($masterAsset);
            }

            $independentProducts = $tradeUnit->products()
                ->where(fn ($query) => $query->whereNull('master_product_id')->orWhere('not_follow_master_trade_units', true))
                ->get();

            foreach ($independentProducts as $product) {
                ProductHydrateLabelInfoFromTradeUnits::run($product);
            }
        }

        if ($tradeUnit->wasChanged('barcode')) {
            foreach ($tradeUnit->products as $product) {
                ProductHydrateBarcodeFromTradeUnit::dispatch($product);
            }

            OrgStock::where('is_single_trade_unit', true)
                ->whereHas('tradeUnits', fn ($query) => $query->where('trade_units.id', $tradeUnit->id))
                ->update(['unit_barcode' => $tradeUnit->barcode]);
        }

        return $tradeUnit;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $this->canEdit           = $request->user()->authTo('goods.edit');
        $this->canEditCompliance = $request->user()->authTo('compliance.edit');

        return $this->canEdit || $this->canEditCompliance;
    }

    public function afterValidator(Validator $validator): void
    {
        $this->rejectNonComplianceFields($validator);
    }

    public function rules(): array
    {
        $rules = [
            'code'                         => [
                'sometimes',
                'required',
                'max:64',
                $this->strict ? new AlphaDashDot() : 'string',
                Rule::notIn(['export', 'create', 'upload']),
                new IUnique(
                    table: 'trade_units',
                    extraConditions: [
                        ['column' => 'group_id', 'value' => $this->group->id],
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->tradeUnit->id
                        ],

                    ]
                ),
            ],
            'name'                         => ['sometimes', 'required', 'string', 'max:255'],
            'description'                  => ['sometimes', 'required', 'string', 'max:1024'],
            'barcode_id'                   => ['sometimes', 'nullable', 'exists:barcodes,id'],
            'barcode'                      => ['sometimes', 'nullable'],
            'gross_weight'                 => ['sometimes', 'required', 'integer', 'min:0'],
            'net_weight'                   => ['sometimes', 'required', 'integer', 'min:0'],
            'net_volume'                   => ['sometimes', 'nullable', 'integer', 'min:0'],
            'marketing_weight'             => ['sometimes', 'required', 'integer', 'min:0'],
            'marketing_dimensions'         => ['sometimes', 'required'],
            'type'                         => ['sometimes', 'required'],
            'is_divisible'                 => ['sometimes', 'boolean'],
            'image_id'                     => ['sometimes', 'required', Rule::exists('media', 'id')->where('group_id', $this->group->id)],
            'data'                         => ['sometimes', 'required'],

            // Dangerous goods string fields
            'un_number'                    => ['sometimes', 'nullable', 'string'],
            'un_class'                     => ['sometimes', 'nullable', 'string'],
            'packing_group'                => ['sometimes', 'nullable', 'string'],
            'proper_shipping_name'         => ['sometimes', 'nullable', 'string'],
            'hazard_identification_number' => ['sometimes', 'nullable', 'string'],
            'gpsr_manufacturer'            => ['sometimes', 'nullable', 'string'],
            'gpsr_eu_responsible'          => ['sometimes', 'nullable', 'string'],
            'gpsr_warnings'                => ['sometimes', 'nullable', 'string'],
            'gpsr_manual'                  => ['sometimes', 'nullable', 'string'],
            'gpsr_class_category_danger'   => ['sometimes', 'nullable', 'string'],
            'gpsr_class_languages'         => ['sometimes', 'nullable', 'string'],

            // Dangerous goods boolean fields
            'pictogram_toxic'              => ['sometimes', 'boolean'],
            'pictogram_corrosive'          => ['sometimes', 'boolean'],
            'pictogram_explosive'          => ['sometimes', 'boolean'],
            'pictogram_flammable'          => ['sometimes', 'boolean'],
            'pictogram_gas'                => ['sometimes', 'boolean'],
            'pictogram_environment'        => ['sometimes', 'boolean'],
            'pictogram_health'             => ['sometimes', 'boolean'],
            'pictogram_oxidising'          => ['sometimes', 'boolean'],
            'pictogram_danger'             => ['sometimes', 'boolean'],

            'ce_marking'                    => ['sometimes', 'boolean'],
            'ukca_marking'                  => ['sometimes', 'boolean'],
            'weee_symbol'                   => ['sometimes', 'boolean'],
            'ip_rating'                     => ['sometimes', 'boolean'],
            'sorting_recycling_information' => ['sometimes', 'boolean'],
            'safety_icons'                  => ['sometimes', 'boolean'],
            'batch_number'                  => ['sometimes', 'boolean'],
            'show_net_quantity'             => ['sometimes', 'boolean'],
            'markets'                       => ['sometimes', 'nullable', 'array'],
            'markets.*'                     => ['string', Rule::enum(TradeUnitMarketEnum::class)],
            'languages'                     => ['sometimes', 'nullable', 'array'],
            'languages.*'                   => ['string', Rule::exists('languages', 'code')],
            'best_before'                   => ['sometimes', 'nullable', Rule::enum(TradeUnitBestBeforeEnum::class)],
            'packaging_material_codes'      => ['sometimes', 'nullable', 'array'],
            'packaging_material_codes.*'    => ['string', Rule::enum(TradeUnitPackagingMaterialEnum::class)],
            'packaging_material_codes_show' => ['sometimes', 'boolean'],
            'label_info_approved'           => ['sometimes', 'boolean'],


            'cpnp_number'           => ['sometimes', 'nullable', 'string'],
            'ufi_number'            => ['sometimes', 'nullable', 'string'],
            'scpn_number'           => ['sometimes', 'nullable', 'string'],
            'tariff_code'           => ['sometimes', 'nullable', 'string'],
            'duty_rate'             => ['sometimes', 'nullable', 'string'],
            'hts_us'                => ['sometimes', 'nullable', 'string'],
            'marketing_ingredients' => ['sometimes', 'nullable', 'string'],
            'ingredients'           => ['sometimes', 'nullable', 'array'],
            'ingredients.*'         => [
                'string',
                Rule::exists('ingredients', 'slug')->where('group_id', $this->group->id)
            ],
            'name_i8n'              => ['sometimes', 'array'],
            'description_title_i8n' => ['sometimes', 'array'],
            'description_i8n'       => ['sometimes', 'array'],
            'description_extra_i8n' => ['sometimes', 'array'],
            'tags'                  => ['sometimes', 'array'],
            'brands'                => ['sometimes'],
            'trade_unit_family_id'  => ['sometimes'],
            'country_of_origin'     => ['sometimes', 'nullable', 'string'],
            'origin_country_id'     => ['sometimes', 'nullable', 'exists:countries,id'],
            'is_for_sale'           => ['sometimes', 'boolean']
        ];

        $rules['battery_type'] = ['sometimes', 'nullable', Rule::enum(TradeUnitBatteryTypeEnum::class)];
        $rules['electronics_category'] = ['sometimes', 'nullable', Rule::enum(TradeUnitElectronicsCategoryEnum::class)];
        foreach (TradeUnitNonPackagingMaterialEnum::cases() as $material) {
            $rules[$material->field()] = ['sometimes', 'nullable', 'numeric', 'min:0'];
        }
        foreach (TradeUnitPackagingWeightEnum::cases() as $material) {
            $rules[$material->field()] = ['sometimes', 'nullable', 'numeric', 'min:0'];
        }

        if (!$this->strict) {
            $rules['gross_weight']     = ['sometimes', 'nullable', 'numeric'];
            $rules['net_weight']       = ['sometimes', 'nullable', 'numeric'];
            $rules['marketing_weight'] = ['sometimes', 'nullable', 'numeric'];
            $rules['code']             = ['sometimes', 'string'];

            $rules = $this->noStrictUpdateRules($rules);
        }

        if ($this->asAction) {
            $rules['compliance']          = ['sometimes', 'array'];
            $rules['packaging_family_id'] = ['sometimes', 'nullable', Rule::exists('packaging_families', 'id')->where('group_id', $this->group->id)];
        }

        return $rules;
    }

    public function jsonResponse(TradeUnit $tradeUnit): TradeUnitResource|\Illuminate\Http\Resources\Json\JsonResource
    {
        return TradeUnitResource::make($tradeUnit);
    }


    public function prepareForValidation(): void
    {
        if (is_array($this->get('markets'))) {
            $selectedMarkets = [];
            foreach ($this->get('markets') as $market) {
                if (!is_array($market)) {
                    $selectedMarkets[] = $market;
                } elseif (filter_var(Arr::get($market, 'value'), FILTER_VALIDATE_BOOLEAN)) {
                    $selectedMarkets[] = Arr::get($market, 'key');
                }
            }

            $this->set('markets', array_values(array_unique([
                ...array_intersect(TradeUnitMarketEnum::values(), $selectedMarkets),
                ...array_diff($selectedMarkets, TradeUnitMarketEnum::values()),
            ])));
        }

        if ($this->has('origin_country_id')) {
            if (is_string($this->get('origin_country_id'))) {

                $countryId = (int)$this->get('origin_country_id');
                $this->set('origin_country_id', value: $countryId);
            } elseif (is_array($this->get('origin_country_id'))) {
                $this->set('origin_country_id', Arr::get($this->get('origin_country_id'), 'id'));
            }
        }
    }

    public function action(TradeUnit $tradeUnit, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): TradeUnit
    {
        $this->asAction = true;
        $this->strict   = $strict;

        if (!$audit) {
            TradeUnit::disableAuditing();
        }
        $this->tradeUnit = $tradeUnit;

        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisationFromGroup($tradeUnit->group, $modelData);
        return $this->handle($tradeUnit, $this->validatedData);
    }

    public function asController(TradeUnit $tradeUnit, ActionRequest $request): TradeUnit
    {
        $this->tradeUnit = $tradeUnit;
        $this->initialisationFromGroup($tradeUnit->group, $request);

        return $this->handle($tradeUnit, $this->validatedData);
    }
}
