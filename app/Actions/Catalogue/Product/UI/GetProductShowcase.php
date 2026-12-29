<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 10 Jun 2024 11:53:47 Central European Summer Time, Plane Abu Dhabi - Kuala Lumpur
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product\UI;

use App\Actions\SupplyChain\SupplierProduct\UI\GetSupplierProductsShowcaseData;
use App\Actions\Catalogue\Product\GetProductIncomingStock;
use App\Actions\Dispatching\CrossDispatch\ResolveCrossDispatch;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Traits\HasBucketImages;
use App\Actions\Traits\WithSearchInWebsiteAvailabilityChecklist;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Actions\Goods\TradeUnit\GetLabelInfoLanguages;
use App\Enums\Goods\TradeUnit\TradeUnitLabelPresenceEnum;
use App\Enums\Goods\TradeUnit\TradeUnitBestBeforeEnum;
use App\Enums\Goods\TradeUnit\TradeUnitMarketEnum;
use App\Enums\Goods\TradeUnit\TradeUnitPackagingMaterialEnum;
use App\Enums\UI\Catalogue\ProductTabsEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Http\Resources\Catalogue\ProductResource;
use App\Http\Resources\Catalogue\TagsResource;
use App\Models\Catalogue\Product;
use App\Models\SysAdmin\Organisation;
use App\Actions\Masters\MasterAsset\UI\GetMasterProductShowcase;
use Lorisleiva\Actions\Concerns\AsObject;
use App\Actions\Inventory\OrgStock\Json\GetOrgStocksInProduct;
use App\Actions\Traits\HasBucketAttachment;
use App\Helpers\NaturalLanguage;
use App\Http\Resources\Inventory\OrgStocksResource;
use Illuminate\Support\Facades\DB;

class GetProductShowcase
{
    use AsObject;
    use HasBucketImages;
    use HasBucketAttachment;
    use WithSearchInWebsiteAvailabilityChecklist;
    use WithShopPpcPermissions;

    public function handle(Product $product): array
    {
        $webpageUrl = null;
        if ($product->webpage && $product->webpage->state == WebpageStateEnum::LIVE) {
            $webpageUrl = $product->webpage->canonical_url;
        }


        $countryOrigins = [];
        $countries      = array_filter(array_map('trim', explode(',', $product->country_of_origin ?? '')));
        foreach ($countries as $country) {
            $countryOrigins[] = NaturalLanguage::make()->country($country);
        }


        $properties = [
            'countries_of_origin' => $countryOrigins,
            'ingredients'        => $product->marketing_ingredients ? explode(', ', $product->marketing_ingredients) : [],
            'tariff_code'        => $product->tariff_code,
            'duty_rate'          => $product->duty_rate,
            'hts_us'             => $product->hts_us,
        ];

        $gpsr = [
            'manufacturer'               => $product->gpsr_manufacturer,
            'eu_responsible'             => $product->getEffectiveGpsrEuResponsible(),
            'warnings'                   => $product->gpsr_warnings,
            'how_to_use'                 => $product->gpsr_manual,
            'gpsr_class_category_danger' => $product->gpsr_class_category_danger,
            'product_languages'          => $product->gpsr_class_languages,
            'acute_toxicity'             => $product->pictogram_toxic,
            'corrosive'                  => $product->pictogram_corrosive,
            'explosive'                  => $product->pictogram_explosive,
            'flammable'                  => $product->pictogram_flammable,
            'gas_under_pressure'         => $product->pictogram_gas,
            'hazard_environment'         => $product->pictogram_environment,
            'health_hazard'              => $product->pictogram_health,
            'oxidising'                  => $product->pictogram_oxidising,
        ];


        $parentLink = null;
        if ($product->not_for_sale_from_master || $product->not_for_sale_from_trade_unit) {
            if ($product->not_for_sale_from_master) {
                $parentLink = [
                    'url'    => "grp.masters.master_shops.show.master_products.edit",
                    'params' => [
                        'masterShop'    => $product->masterProduct->masterShop->slug,
                        'masterProduct' => $product->masterProduct->slug,
                    ]
                ];
            } elseif (request()->user()?->authTo(['goods.edit', 'compliance.edit'])) {
                $parentLink = [
                    'url'    => "grp.trade_units.units.edit",
                    'params' => [
                        'tradeUnit' => $product->tradeUnits->where('is_for_sale', false)->first()->slug,
                    ]
                ];
            }
        }


        return [
            'product'                      => ProductResource::make($product),
            'is_external'                  => $product->shop->type == ShopTypeEnum::EXTERNAL,
            'is_dropship'                  => $product->shop->type == ShopTypeEnum::DROPSHIPPING,
            'properties'                   => $properties,
            'gpsr'                         => $gpsr,
            'label_info'                   => [
                ...TradeUnitLabelPresenceEnum::presenceFromLabelInfo($product->label_info),
                'label_info_approved' => ['show' => data_get($product->label_info, 'label_info_approved', false) === true],
                'markets'   => TradeUnitMarketEnum::marketsFromLabelInfo($product->label_info),
                'languages' => GetLabelInfoLanguages::run($product->label_info),
                'best_before' => TradeUnitBestBeforeEnum::bestBeforeFromLabelInfo($product->label_info),
                'packaging_material_codes' => TradeUnitPackagingMaterialEnum::packagingMaterialCodesFromLabelInfo($product->label_info),
            ],
            'parts'                        => // todo: delete this asap use org_stocks
                OrgStocksResource::collection(GetOrgStocksInProduct::run($product))->resolve(),
            'org_stocks'                   => OrgStocksResource::collection(GetOrgStocksInProduct::run($product))->resolve(),
            'stock_locations'              => $this->getStockLocations($product),
            'incoming_stock'               => GetProductIncomingStock::run($product),
            'supplier_products'            => GetSupplierProductsShowcaseData::make()->forOrgSupplierProducts($product->orgStocks->load('orgSupplierProducts')->flatMap->orgSupplierProducts->unique('id')),
            'stats'                        => $product->stats,
            'images'                       => $this->getImagesData($product, true),
            'brand'                        => $product->brand(),
            'tags'                         => TagsResource::collection($product->tags)->toArray(request()),
            'main_image'                   => $product->imageSources(),
            'attachment_box'               => $this->getAttachmentData($product),
            'webpage_url'                  => $webpageUrl,
            'availability_status'          => [
                'is_for_sale'        => $product->is_for_sale,
                'from_master'        => $product->not_for_sale_from_master,
                'from_trade_unit'    => $product->not_for_sale_from_trade_unit,
                'product_state'      => $product->state->labels()[$product->state->value],
                'product_state_icon' => $product->state->stateIcon()[$product->state->value],
                'parentLink'         => $parentLink,
            ],
            'search_in_website_availability' => $product->webpage ? $this->getSearchInWebsiteAvailabilityChecklist($product) : null,
            'completeness'                 => $product->shop->type == ShopTypeEnum::EXTERNAL ? null : $this->getCompleteness($product),
            'aromaPricing'                 => $this->getAromaPricing($product),
        ];
    }

    /**
     * Aromatics only: the master's cost and partner cards, with this product's own price and RRP, a link to the
     * master's Pricing section for those who can edit masters and to its competitors.
     *
     * @return array<string, mixed>|null
     */
    private function getAromaPricing(Product $product): ?array
    {
        $masterProduct = $product->masterProduct;
        if (!$masterProduct) {
            return null;
        }

        $cards = GetMasterProductShowcase::make()->aromaPricingCards($masterProduct);
        if (!$cards) {
            return null;
        }

        $masterParameters = [
            'masterShop'    => $masterProduct->masterShop->slug,
            'masterProduct' => $masterProduct->slug,
        ];

        return [
            ...$cards,
            'editPricingRoute' => request()->user()?->authTo('masters.edit') ? [
                'name'       => 'grp.masters.master_shops.show.master_products.edit',
                'parameters' => [...$masterParameters, 'section' => 3],
            ] : null,
            'competitorsRoute' => [
                'name'       => 'grp.masters.master_shops.show.master_products.show',
                'parameters' => [...$masterParameters, 'tab' => 'competitors'],
            ],
            'product'          => [
                'currency_code' => $product->currency->code,
                'price'         => $product->price !== null ? (float) $product->price : null,
                'rrp'           => $product->rrp !== null ? (float) $product->rrp : null,
                'units'         => (float) $product->units,
            ],
        ];
    }

    /**
     * The page score of the product webpage, with where the product is in its SEO workflow.
     *
     * @return array<string, mixed>
     */
    private function getCompleteness(Product $product): array
    {
        $webpage = $product->webpage;
        $audit   = $webpage ? GetProductWebpageAudit::run($webpage) : null;
        $user    = request()->user();

        $editPageRoute = fn (string $section) => [
            'name'       => 'grp.org.shops.show.catalogue.products.all_products.show',
            'parameters' => [
                'organisation' => $product->organisation->slug,
                'shop'         => $product->shop->slug,
                'product'      => $product->slug,
                'tab'          => ProductTabsEnum::EDIT_PAGE->value,
                'section'      => $section,
            ],
        ];

        return [
            'workflow'      => GetProductWorkflow::run($product),
            'page_score'    => GetProductPageScore::run($product, $audit),
            'setting_route' => $editPageRoute('page_setting'),
            'issues_route'  => $editPageRoute('issues'),
            'workflow_routes' => [
                'seo_review'              => $editPageRoute('seo_review'),
                'suggestions_implemented' => $editPageRoute('webmaster_validation'),
            ],
            'last_crawl_at' => $audit['last_crawl_at'] ?? null,
            'links_check'   => $audit['links_check'] ?? null,
            'crawl_route'   => $webpage?->website && $user && $this->canEditSeo($user, $product->shop) ? [
                'name'       => 'grp.models.product.webpage_check.store',
                'parameters' => ['product' => $product->id],
                'method'     => 'post',
            ] : null,
            'break_cache_route' => $webpage && $this->canBreakWebpageCache($user, $product->shop) ? [
                'name'       => 'grp.models.webpage.break_cache',
                'parameters' => ['webpage' => $webpage->id],
                'method'     => 'post',
            ] : null,
        ];
    }

    /**
     * INI-485. What each warehouse the shop sells from could ship of the product as one whole line, after its margin.
     * The product's available figure is the best of them, never their sum. Empty when the shop lists no other warehouse.
     * Staff only: ShowProduct adds it, never handle(), which the customer's catalogue page also sends.
     *
     * @return array<int, array{name: string, is_home: bool, quantity: ?int, safety_margin: int}>
     */
    public function getStockByWarehouse(Product $product): array
    {
        $otherWarehouses = $product->shop->stockFromOtherWarehouses();
        if (!$otherWarehouses) {
            return [];
        }

        $resolver   = ResolveCrossDispatch::make();
        $warehouses = [[
            'name'          => $product->organisation->name,
            'is_home'       => true,
            'quantity'      => $product->homeAvailableQuantity(),
            'safety_margin' => 0,
        ]];
        foreach ($otherWarehouses as $entry) {
            if ($organisation = Organisation::find($entry['organisation_id'])) {
                $warehouses[] = [
                    'name'          => $organisation->name,
                    'is_home'       => false,
                    'quantity'      => $resolver->wholeProductsIn($product, $organisation, $entry['safety_margin']),
                    'safety_margin' => $entry['safety_margin'],
                ];
            }
        }

        return $warehouses;
    }

    /**
     * Where the product's org stocks physically sit, most stock first.
     *
     * @return array<int, array{location_code: string, warehouse_code: string, org_stock_code: string, quantity: float}>
     */
    private function getStockLocations(Product $product): array
    {
        $orgStockIds = $product->orgStocks->pluck('id')->all();

        if (!$orgStockIds) {
            return [];
        }

        return DB::table('location_org_stocks')
            ->join('locations', 'locations.id', 'location_org_stocks.location_id')
            ->join('warehouses', 'warehouses.id', 'location_org_stocks.warehouse_id')
            ->join('org_stocks', 'org_stocks.id', 'location_org_stocks.org_stock_id')
            ->whereIn('location_org_stocks.org_stock_id', $orgStockIds)
            ->where('location_org_stocks.quantity', '!=', 0)
            ->orderByDesc('location_org_stocks.quantity')
            ->select([
                'locations.code as location_code',
                'warehouses.code as warehouse_code',
                'org_stocks.code as org_stock_code',
                'location_org_stocks.quantity',
            ])
            ->get()
            ->map(fn ($row) => [
                'location_code'  => $row->location_code,
                'warehouse_code' => $row->warehouse_code,
                'org_stock_code' => $row->org_stock_code,
                'quantity'       => (float) $row->quantity,
            ])
            ->all();
    }
}
