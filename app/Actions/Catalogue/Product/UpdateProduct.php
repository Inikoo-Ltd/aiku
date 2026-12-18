<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 02 Jun 2024 09:05:18 Central European Summer Time, Mijas Costa, Spain
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product;

use App\Actions\Catalogue\Shop\External\Shopify\UpdateShopifyProductInventoryQuantity;
use App\Actions\Catalogue\Shop\External\Wix\UpdateWixProductInventoryQuantity;
use App\Actions\Ordering\Transaction\SyncBasketLinesWithProductStock;
use App\Actions\Catalogue\Asset\UpdateAsset;
use App\Actions\Catalogue\Asset\UpdateAssetFromModel;
use App\Actions\Catalogue\HistoricAsset\StoreHistoricAsset;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateAvailableQuantity;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateHeathAndSafetyFromTradeUnits;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateMarketingWeightFromTradeUnits;
use App\Actions\Catalogue\Product\Traits\WithProductOrgStocks;
use App\Actions\Catalogue\TextVersion\RecordCatalogueTextVersion;
use App\Actions\Catalogue\WithWebsiteTranslationFields;
use App\Actions\Catalogue\Shop\BreakShopPricesCache;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateProductsWithDuplicatedBarcode;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateProductsWithNoDescription;
use App\Actions\Catalogue\Shop\External\Faire\UpdateFaireProductInventoryQuantity;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateAssets;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateMasterPricesRRPtoChild;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateMissingChildDescription;
use App\Actions\Masters\MasterAsset\PropagateMasterContentToProducts;
use App\Actions\Maintenance\Catalogue\FlagFaireCaseSizeMismatch;
use App\Actions\Web\Webpage\CloseDiscontinuedWebpage;
use App\Actions\Web\Webpage\ReopenDiscontinuedWebpage;
use App\Models\Masters\MasterAsset;
use App\Actions\Helpers\Translations\RecordTranslationReview;
use App\Actions\OrgAction;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithMasterAssetTradeUnits;
use App\Actions\Web\Webpage\UpdateWebpage;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Enums\Catalogue\Product\ProductTradeConfigEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Http\Resources\Catalogue\ProductResource;
use App\Models\Catalogue\Product;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use App\Stubs\Migrations\HasDangerousGoodsFields;
use App\Stubs\Migrations\HasProductInformation;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use App\Actions\Traits\Authorisations\WithComplianceEditing;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

class UpdateProduct extends OrgAction
{
    use WithActionUpdate;
    use WithProductHydrators;
    use WithNoStrictRules;
    use WithComplianceEditing;
    use WithProductOrgStocks;
    use HasDangerousGoodsFields;
    use HasProductInformation;
    use WithMasterAssetTradeUnits;
    use WithWebsiteTranslationFields;

    private Product $product;

    public bool $bulkPriceUpdate = false;

    public bool $skipWebpageCacheBreak = false;

    public function handle(Product $product, array $modelData): Product
    {
        // Note laravel wasChanged do not work! for this action, no idea why need to use $oldData
        $oldState = $product->state;
        $tradeUnitsChanged = false;
        $translationsChanged = Arr::hasAny($modelData, self::WEBSITE_TRANSLATION_FIELDS);
        $modelData = $this->forgetBlankWebsiteTranslations($product, $modelData);
        $oldUnits = (float) $product->units;

        $webpageData = [];
        $newData     = [];
        $oldData     = $product->toArray();

        if (Arr::has($modelData, 'rrp_per_unit')) {
            $rrpPerUnit = Arr::pull($modelData, 'rrp_per_unit');
            $rrp        = $rrpPerUnit * trimDecimalZeros($product->units);
            if ($rrp >= 1e9) {
                Log::warning("Skip rrp update for product $product->code: computed rrp $rrp overflows, source data looks corrupt");
            } else {
                data_set($modelData, 'rrp', $rrp);
            }
        }

        if (Arr::has($modelData, 'webpage_title')) {
            $webpageData['title'] = Arr::pull($modelData, 'webpage_title');
        }
        if (Arr::has($modelData, 'webpage_description')) {
            $webpageData['description'] = Arr::pull($modelData, 'webpage_description');
        }
        if (Arr::has($modelData, 'webpage_breadcrumb_label')) {
            $webpageData['breadcrumb_label'] = Arr::pull($modelData, 'webpage_breadcrumb_label');
        }

        $oldIsInStock = $product->available_quantity > 0;
        $oldStatus    = $product->status;

        $oldHistoricProduct = $product->current_historic_asset_id;

        if (Arr::has($modelData, 'family_id')) {
            UpdateProductFamily::make()->action($product, [
                'family_id' => Arr::pull($modelData, 'family_id'),
            ]);
        }

        // todo: remove this after total aurora migration
        if (!$this->strict) {
            $orgStocks = null;

            if (Arr::has($modelData, 'org_stocks')) {
                $orgStocksRaw = Arr::pull($modelData, 'org_stocks', []);


                $orgStocksRaw = array_column($orgStocksRaw, null, 'org_stock_id');

                $orgStocksRaw = array_map(function ($item) {
                    $filtered             = Arr::only($item, ['org_stock_id', 'quantity', 'notes']);
                    $filtered['quantity'] = (float)$filtered['quantity']; // or (int) if you want integers

                    return $filtered;
                }, $orgStocksRaw);

                $orgStocks = $orgStocksRaw;
            }

            if (Arr::has($modelData, 'well_formatted_org_stocks')) {
                $orgStocks = Arr::pull($modelData, 'well_formatted_org_stocks', []);
            }

            if ($orgStocks !== null) {
                $this->syncOrgStocksToBeDeleted($product, $orgStocks);
            }
        } elseif (!$product->is_bundle && !Arr::has($modelData, 'trade_units') && Arr::has($modelData, 'has_independent_units') && !Arr::get($modelData, 'has_independent_units') && $product->has_independent_units) {
            $unitsFromComposition = $this->getUnitsFromCurrentTradeUnits($product);
            if ($unitsFromComposition !== null) {
                data_set($modelData, 'units', $unitsFromComposition);
            }
        } elseif (Arr::has($modelData, 'trade_units')) {
            $tradeUnits = Arr::pull($modelData, 'trade_units');
            $tradeUnitsBefore = $this->getTradeUnitQuantities($product);
            $product    = SyncProductTradeUnits::run($product, $tradeUnits);
            $tradeUnitsChanged = $tradeUnitsBefore != $this->getTradeUnitQuantities($product);

            $hasIndependentUnits = Arr::get($modelData, 'has_independent_units', $product->has_independent_units);
            if (!$product->is_bundle && !empty($tradeUnits) && !$hasIndependentUnits && !Arr::has($modelData, 'units')) {
                $unitsFromTradeUnits = $this->getUnitsFromTradeUnits($tradeUnits);
                if ($unitsFromTradeUnits['units'] !== null) {
                    data_set($modelData, 'units', $unitsFromTradeUnits['units']);
                }
                if (!Arr::has($modelData, 'unit') && $unitsFromTradeUnits['unit']) {
                    data_set($modelData, 'unit', $unitsFromTradeUnits['unit']);
                }
            }
        }


        $assetData = [];
        if (Arr::has($modelData, 'follow_master')) {
            data_set($assetData, 'follow_master', Arr::pull($modelData, 'follow_master'));
        }

        if (Arr::has($modelData, 'name_i8n')) {
            UpdateProductTranslations::make()->action($product, [
                'translations' => [
                    'name' => Arr::pull($modelData, 'name_i8n')
                ]
            ]);
        }

        if (Arr::has($modelData, 'description_title_i8n')) {
            UpdateProductTranslations::make()->action($product, [
                'translations' => [
                    'description_title' => Arr::pull($modelData, 'description_title_i8n')
                ]
            ]);
        }

        if (Arr::has($modelData, 'description_i8n')) {
            UpdateProductTranslations::make()->action($product, [
                'translations' => [
                    'description' => Arr::pull($modelData, 'description_i8n')
                ]
            ]);
        }

        if (Arr::has($modelData, 'description_extra_i8n')) {
            UpdateProductTranslations::make()->action($product, [
                'translations' => [
                    'description_extra' => Arr::pull($modelData, 'description_extra_i8n')
                ]
            ]);
        }

        if (Arr::get($modelData, 'is_for_sale')
            && $product->state == ProductStateEnum::IN_PROCESS
            && $product->shop->type !== ShopTypeEnum::EXTERNAL) {
            data_set($modelData, 'state', ProductStateEnum::ACTIVE, false);
        }

        if (Arr::hasAny($modelData, ['is_for_sale'])) {
            data_set($modelData, 'not_for_sale_since', $modelData['is_for_sale'] ? null : Carbon::now('UTC'));
            // For auditing | Ignore not_for_sale_since
            $newData = array_merge($newData, Arr::except($modelData, ['not_for_sale_since', 'out_of_stock_since', 'back_in_stock_since']));
        }


        $product = $this->update($product, $modelData);
        $changed = Arr::except($product->getChanges(), ['updated_at', 'last_fetched_at']);

        TranslateProductGpsrText::make()->recordShopTranslation($product, array_keys($changed));
        RecordCatalogueTextVersion::run($product, $changed, $oldData);


        if ($product->webpage && !empty($webpageData)) {
            UpdateWebpage::make()->action($product->webpage, $webpageData);
        }

        if (Arr::has($changed, 'name')) {
            UpdateProductAndMasterTranslations::make()->action($product, [
                'translations' => [
                    'name' => [$product->shop->language->code => Arr::pull($modelData, 'name')]
                ]
            ]);
        }

        if (Arr::get($oldData, 'is_for_sale') != $product->is_for_sale && $product->webpage) {
            if ($product->master_product_id) {
                MasterAssetHydrateAssets::run($product->master_product_id);
            }

            SyncProductWebpageWithForSale::run($product, true);
        }


        if (Arr::get($oldData, 'is_for_sale') != $product->is_for_sale || $newData) {
            $product->auditEvent    = 'update';
            $product->isCustomEvent = true;

            $product->auditCustomOld = array_intersect_key($oldData, $newData);

            $product->auditCustomNew = $newData;

            Event::dispatch(new AuditCustom($product));
        }

        if (Arr::has($changed, 'barcode')) {
            $product->portfolios()->update(['barcode' => $product->barcode]);
            ShopHydrateProductsWithDuplicatedBarcode::dispatch($product->shop)->delay($this->hydratorsDelay);
        }

        if (Arr::has($changed, 'description_title')) {
            UpdateProductAndMasterTranslations::make()->action($product, [
                'translations' => [
                    'description_title' => [$product->shop->language->code => Arr::pull($modelData, 'description_title')]
                ]
            ]);
        }

        if (Arr::has($changed, 'description')) {
            UpdateProductAndMasterTranslations::make()->action($product, [
                'translations' => [
                    'description' => [$product->shop->language->code => Arr::pull($modelData, 'description')]
                ]
            ]);

            ShopHydrateProductsWithNoDescription::dispatch($product->shop)->delay($this->hydratorsDelay);

            if ($product->master_product_id) {
                MasterAssetHydrateMissingChildDescription::dispatch(
                    MasterAsset::find($product->master_product_id)
                )->delay($this->hydratorsDelay);
            }
        }

        if (Arr::has($changed, 'description_extra')) {
            UpdateProductAndMasterTranslations::make()->action($product, [
                'translations' => [
                    'description_extra' => [$product->shop->language->code => Arr::pull($modelData, 'description_extra')]
                ]
            ]);
        }

        if (Arr::has($changed, 'units')) {
            ProductHydrateMarketingWeightFromTradeUnits::dispatch($product);
        }

        if (Arr::hasAny($changed, ['name', 'code', 'price', 'units', 'unit', 'is_golden_product'])) {
            $historicAsset = StoreHistoricAsset::run($product, [], $this->hydratorsDelay);

            $product->updateQuietly(
                [
                    'current_historic_asset_id' => $historicAsset->id,
                ]
            );

            if (!$this->bulkPriceUpdate) {
                UpdateOrdersInBasketsAfterProductUpdated::dispatch($product->id);
            }
        }


        if ($product->asset) {
            UpdateAssetFromModel::run($product->asset, $assetData, $this->hydratorsDelay);
        }

        if (Arr::has($changed, 'customs_trade_unit_id')) {
            ProductHydrateHeathAndSafetyFromTradeUnits::run($product, ProductHydrateHeathAndSafetyFromTradeUnits::CUSTOMS_FIELDS);
        }

        if (Arr::hasAny($changed, ['state', 'status', 'is_for_sale'])) {
            $this->productHydrators($product, hydrateForSale: !Arr::has($modelData, 'is_for_sale'));
        }

        $isInStock = $product->available_quantity > 0;


        $productContentFields = [
            'code',
            'name',
            'description',
            'state',
            'status',
            'price',
        ];



        $fieldsUsedInWebpages = array_merge(
            $productContentFields,
            ['rrp', 'units', 'unit'],
            Product::PRE_ORDER_FIELDS,
            $this->getDangerousGoodsFieldNames(),
            $this->getProductInformationFieldNames()
        );

        if (Arr::has($changed, 'not_follow_master_media')) {

            if (!$product->not_follow_master_media) {
                CloneProductImagesFromTradeUnits::run($product);
            }

            BreakProductInWebpagesCache::dispatch($product)->delay(15);
        }

        if (!$this->bulkPriceUpdate
            && !$this->skipWebpageCacheBreak
            && $product->webpage
            && (Arr::hasAny(
                $changed,
                $fieldsUsedInWebpages
            )
                || $translationsChanged
                || $isInStock != $oldIsInStock)
        ) {
            $stockStatuses        = [ProductStatusEnum::FOR_SALE, ProductStatusEnum::OUT_OF_STOCK, ProductStatusEnum::COMING_SOON];
            $isStockStatusChange  = in_array($oldStatus, $stockStatuses, true) && in_array($product->status, $stockStatuses, true);
            $fieldsShownLoggedOut = array_diff($fieldsUsedInWebpages, $isStockStatusChange ? ['price', 'rrp', 'status'] : ['price', 'rrp']);

            BreakProductInWebpagesCache::dispatch($product, $translationsChanged || Arr::hasAny($changed, $fieldsShownLoggedOut))->delay(15);
        }

        if (($oldUnits != (float) $product->units || $tradeUnitsChanged) && $product->shop->type !== ShopTypeEnum::EXTERNAL) {
            FlagFaireCaseSizeMismatch::make()->flagCopiesOfSeederProduct($product);
        }

        if (Arr::hasAny($changed, ['is_back_order', 'is_made_to_order'])) {
            SyncBasketLinesWithProductStock::dispatch($product);
        }

        if (Arr::hasAny($changed, ['available_quantity', 'available_quantity_elsewhere'])) {
            $product->updateQuietly([
                'available_quantity_updated_at' => now()
            ]);
            if ($product->shop->type === ShopTypeEnum::EXTERNAL && $product->shop->engine === ShopEngineEnum::FAIRE) {
                UpdateFaireProductInventoryQuantity::dispatch($product)->delay(60);
            }
            if ($product->shop->type === ShopTypeEnum::EXTERNAL && $product->shop->engine === ShopEngineEnum::WIX) {
                UpdateWixProductInventoryQuantity::dispatch($product)->delay(60);
            }
            if ($product->shop->type === ShopTypeEnum::EXTERNAL && $product->shop->engine === ShopEngineEnum::SHOPIFY) {
                UpdateShopifyProductInventoryQuantity::dispatch($product)->delay(60);
            }
        }

        if (Arr::has($changed, 'master_product_id')) {
            UpdateAsset::run(
                $product->asset,
                [
                    'master_asset_id' => $product->master_product_id
                ]
            );
            //todo create an action to add this product to a existing variant as minion or a leader (check master product to see id applicable)

        }

        if (Arr::has($changed, 'price')) {
            $product->updateQuietly([
                'price_updated_at' => now()
            ]);

            BreakShopPricesCache::run($product->shop_id);
        }

        if (!$this->bulkPriceUpdate && $oldHistoricProduct != $product->current_historic_asset_id) {
            UpdateHistoricProductInBasketTransactions::dispatch($product);
        }

        if (Arr::has($changed, 'not_follow_master_prices') && !$product->not_follow_master_prices) {
            MasterAssetHydrateMasterPricesRRPtoChild::run($product->masterProduct, $product->shop);
        }

        if (Arr::get($oldData, 'is_for_sale') != $product->is_for_sale || $oldState != $product->state) {
            $product = ProductHydrateAvailableQuantity::run($product);
        }

        if ($oldState != $product->state && $product->webpage) {

            if ($product->state == ProductStateEnum::DISCONTINUED) {
                CloseDiscontinuedWebpage::run($product->webpage);
            }

            if ($product->state == ProductStateEnum::ACTIVE && $oldState == ProductStateEnum::DISCONTINUED && ($product->is_for_sale || $product->is_variant_leader)) {
                ReopenDiscontinuedWebpage::run($product->webpage);
            }


        }

        return $product;
    }

    public function rules(): array
    {
        $codeRule = [
            'sometimes',
            'required',
            'max:64',
            $this->shop->type == ShopTypeEnum::EXTERNAL ? 'string' : new AlphaDashDot(),
            Rule::notIn(['export', 'create', 'upload']),
        ];
        if ($this->shop->type != ShopTypeEnum::EXTERNAL) {
            $codeRule[] = new IUnique(
                table: 'products',
                extraConditions: [
                    ['column' => 'shop_id', 'value' => $this->shop->id],
                    ['column' => 'deleted_at', 'operator' => 'null'],
                    ['column' => 'id', 'value' => $this->product->id, 'operator' => '!=']
                ]
            );
        }

        $rules = [
            'code'                      => $codeRule,
            'name'                      => ['sometimes', 'required', 'max:250', 'string'],
            /**
             * Free of charge is a real price: the gold reward gifts, the bottle caps and the
             * tea samples are all zero, 254 active products in all. StoreProduct, StoreProductVariant
             * and UpdateMasterAsset all allow it, so a product could be created at zero and a
             * master held at zero, but the product itself could never be edited back down to it.
             */
            'price'                     => ['sometimes', 'required', 'numeric', 'min:0'],
            'description'               => ['sometimes', 'required', 'max:1500'],
            'description_title'         => ['sometimes', 'nullable', 'max:255'],
            'description_extra'         => ['sometimes', 'nullable', 'max:65500'],
            'is_name_reviewed'              => ['sometimes', 'boolean'],
            'is_description_title_reviewed' => ['sometimes', 'boolean'],
            'is_description_reviewed'       => ['sometimes', 'boolean'],
            'is_description_extra_reviewed' => ['sometimes', 'boolean'],
            'is_gpsr_warnings_reviewed'     => ['sometimes', 'boolean'],
            'is_gpsr_manual_reviewed'       => ['sometimes', 'boolean'],
            'rrp'                       => ['sometimes', 'nullable', 'numeric', 'min:0.01'],
            'rrp_per_unit'              => ['sometimes', 'nullable', 'numeric', 'min:0.01'],
            'data'                      => ['sometimes', 'array'],
            'settings'                  => ['sometimes', 'array'],
            'status'                    => ['sometimes', 'required', Rule::enum(ProductStatusEnum::class)],
            'state'                     => ['sometimes', 'required', Rule::enum(ProductStateEnum::class)],
            'trade_config'              => ['sometimes', 'required', Rule::enum(ProductTradeConfigEnum::class)],
            'follow_master'             => ['sometimes', 'boolean'],
            'family_id'                 => ['sometimes', 'nullable', Rule::exists('product_categories', 'id')->where('shop_id', $this->shop->id)],
            'master_product_id'         => ['sometimes', 'nullable', 'integer', Rule::exists('master_assets', 'id')->where('master_shop_id', $this->shop->master_shop_id)],
            'barcode'                   => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
                Rule::exists('barcodes', 'number')
                    ->whereNull('deleted_at'),
                /*
                 * Within one shop a barcode belongs to at most one listing: WooCommerce and Wix
                 * refuse the second one outright. The collisions already in the catalogue are
                 * worked through by hand, this only stops new ones being written.
                 */
                Rule::unique('products', 'barcode')
                    ->ignore($this->product->id)
                    ->where(fn ($query) => $query
                        ->where('shop_id', $this->shop->id)
                        ->where('is_main', true)
                        ->whereNull('exclusive_for_customer_id')
                        ->whereNull('deleted_at')
                        ->where('state', '<>', ProductStateEnum::DISCONTINUED->value)),
            ],
            'webpage_id'                => ['sometimes', 'integer', 'nullable', Rule::exists('webpages', 'id')->where('shop_id', $this->shop->id)],
            'url'                       => ['sometimes', 'nullable', 'string', 'max:250'],
            'units'                     => ['sometimes', 'numeric'],

            'has_independent_units'     => ['sometimes', 'boolean'],
            'unit'                      => ['sometimes', 'string'],
            'name_i8n'              => ['sometimes', 'array'],
            'description_title_i8n' => ['sometimes', 'array'],
            'description_i8n'       => ['sometimes', 'array'],
            'description_extra_i8n' => ['sometimes', 'array'],
            'gross_weight'          => ['sometimes', 'integer', 'min:0'],
            'marketing_weight'      => ['sometimes', 'integer', 'min:0'],
            'marketing_dimensions'  => ['sometimes'],

            'cpnp_number'                  => ['sometimes', 'nullable', 'string'],
            'ufi_number'                   => ['sometimes', 'nullable', 'string'],
            'scpn_number'                  => ['sometimes', 'nullable', 'string'],
            'country_of_origin'            => ['sometimes', 'nullable', 'string'],
            'origin_country_id'            => ['sometimes', 'nullable', 'exists:countries,id'],
            'tariff_code'                  => ['sometimes', 'nullable', 'string'],
            'customs_trade_unit_id'        => ['sometimes', 'nullable', 'integer', Rule::exists('model_has_trade_units', 'trade_unit_id')->where('model_type', 'Product')->where('model_id', $this->product->id)],
            'duty_rate'                    => ['sometimes', 'nullable', 'string'],
            'hts_us'                       => ['sometimes', 'nullable', 'string'],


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

            'webpage_title'                 => ['sometimes', 'string'],
            'webpage_description'           => ['sometimes', 'nullable', 'string'],
            'webpage_breadcrumb_label'      => ['sometimes', 'string', 'max:40'],

            // Sale Status & Webpage
            'is_main'                       => ['sometimes', 'boolean'],
            'is_for_sale'                   => ['sometimes', 'boolean'],
            'not_for_sale_from_master'      => ['sometimes', 'boolean'],
            'not_for_sale_from_trade_unit'  => ['sometimes', 'boolean'],
            'has_live_webpage'              => ['sometimes', 'boolean'],
            'marketplace_id'                => ['sometimes'],
            'not_follow_master_trade_units' => ['sometimes', 'boolean'],
            'not_follow_master_prices'      => ['sometimes', 'boolean'],
            'not_follow_master_media'       => ['sometimes', 'boolean'],
            'independent_barcode'           => ['sometimes', 'boolean'],
            'is_golden_product'             => ['sometimes', 'boolean'],
            'is_indivisible'                => ['sometimes', 'boolean'],
            'is_back_order'                 => ['sometimes', 'boolean'],
            'is_made_to_order'              => ['sometimes', 'boolean'],
            'pre_order_deposit_percentage'  => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'pre_order_lead_time_days'      => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'max_quantity_per_order'        => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];


        if (!$this->strict) {
            $rules['marketplace_second_id']     = ['sometimes', 'nullable', 'string'];
            $rules['code']                      = ['sometimes', 'string'];
            $rules['org_stocks']                = ['sometimes', 'nullable', 'array'];
            $rules['gross_weight']              = ['sometimes', 'integer', 'gt:0'];
            $rules['well_formatted_org_stocks'] = ['sometimes', 'present', 'array'];
            $rules['description']               = ['sometimes', 'nullable', 'max:15000'];
            $rules['price']                     = ['sometimes', 'nullable', 'numeric'];


            $rules = $this->noStrictUpdateRules($rules);
        } else {
            $rules['trade_units'] = ['sometimes', 'present', 'array'];
        }

        return $rules;
    }

    public function asController(Product $product, ActionRequest $request): Product
    {
        $this->product = $product;
        $this->initialisationFromShop($product->shop, $request);

        RecordTranslationReview::make()->fromEdit($product, $this->validatedData, $request->user());

        $product = $this->handle($product, $this->markBarcodeAsChosen($this->markWrittenTextAsReviewed($this->validatedData)));
        AskShopkeeperToReviewMasterText::make()->tickReviewed($product);

        return $product;
    }

    /**
     * A person writing the text is what counts as reviewing it, so the flag the master raised
     * comes back down in the same save. This lives on the controller because only here is there
     * a person: every caller of action() is a machine - the Aurora fetch, the bulk edit, and
     * above all TranslateModel, which translates precisely because the flag is false and would
     * otherwise stamp its own output as reviewed and never look at that product again.
     *
     * @param array<string, mixed> $modelData
     *
     * @return array<string, mixed>
     */
    private function markWrittenTextAsReviewed(array $modelData): array
    {
        foreach (array_merge(PropagateMasterContentToProducts::REVIEW_FLAGS, TranslateProductGpsrText::REVIEW_FLAGS) as $field => $reviewFlag) {
            if (Arr::has($modelData, $field)) {
                data_set($modelData, $reviewFlag, true, false);
            }
        }

        return $modelData;
    }

    /**
     * A barcode reaching here was picked by a person, so no hydrator may write over it again.
     * Like markWrittenTextAsReviewed this belongs to the controller: the cascade from the master
     * calls handle() directly and must not raise the flag, or the first cascade would orphan
     * every child from the next one.
     *
     * @param array<string, mixed> $modelData
     *
     * @return array<string, mixed>
     */
    private function markBarcodeAsChosen(array $modelData): array
    {
        if (Arr::has($modelData, 'barcode')) {
            data_set($modelData, 'independent_barcode', true);
        }

        return $modelData;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $this->canEdit           = $request->user()->authTo([
            "products.{$this->shop->id}.edit",
            "web.{$this->shop->id}.edit",
            'group-webmaster.edit',
            'masters.edit',
            ...($this->shop->fulfilment ? ["fulfilment-shop.{$this->shop->fulfilment->id}.edit", "supervisor-fulfilment-shop.{$this->shop->fulfilment->id}"] : []),
        ]);
        $this->canEditCompliance = $request->user()->authTo('compliance.edit');

        return $this->canEdit || $this->canEditCompliance;
    }

    public function afterValidator(Validator $validator): void
    {
        $this->rejectNonComplianceFields($validator);

        if (!$this->asAction
            && Arr::get($validator->getData(), 'is_for_sale')
            && !$this->product->is_main
            && !$this->product->variant_id) {
            $validator->errors()->add(
                'is_for_sale',
                __(':code is a variant option but has no variant in this shop. Add it to a variant first, then it can be put for sale.', ['code' => $this->product->code])
            );
        }

        if ($this->strict && !$this->product->is_bundle) {
            $this->validateTradeUnitQuantities($validator, Arr::get($validator->getData(), 'trade_units') ?? []);
        }
    }

    public function action(Product $product, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): Product
    {
        if (!$audit) {
            Product::disableAuditing();
        }

        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->product        = $product;
        $this->strict         = $strict;

        $this->initialisationFromShop($product->shop, $modelData);

        return $this->handle($product, $this->validatedData);
    }

    public function jsonResponse(Product $product): ProductResource
    {
        return new ProductResource($product);
    }

    /**
     * @return array<int, float>
     */
    public function getTradeUnitQuantities(Product $product): array
    {
        return $product->tradeUnits()->get()
            ->mapWithKeys(fn ($tradeUnit) => [$tradeUnit->id => round((float) $tradeUnit->pivot->quantity, 6)])
            ->sortKeys()
            ->all();
    }

}
