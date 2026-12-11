<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 26 Jul 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset\UI;

use App\Actions\Masters\Competitor\UI\WithCompetitorPriceComparison;
use App\Actions\Masters\MasterAsset\GetMasterAssetPriceOutlier;
use App\Actions\Masters\MasterAsset\Json\GetMasterProductsPricingSales;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithMastersAuthorisation;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\Masters\MasterAsset\MasterAssetPriceTipKindEnum;
use App\Enums\Masters\MasterAsset\MasterAssetPriceTipStatusEnum;
use App\InertiaTable\InertiaTable;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use App\Models\Masters\MasterShop;
use App\Models\Masters\MasterVariant;
use App\Services\QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\Sorts\Sort;

/**
 * Pricing tab of the master products index: lean listing scoped to a master product
 * category, feeding the bulk price editing UI.
 */
class IndexMasterProductsPricing extends OrgAction
{
    use AsObject;
    use WithMastersAuthorisation;
    use WithCompetitorPriceComparison;

    public function handle(MasterShop|MasterProductCategory|MasterVariant $parent, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('master_assets.code', $value)
                    ->orWhereStartWith('master_assets.name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $priceTipSort = AllowedSort::custom(
            'price_tip',
            new class () implements Sort {
                public function __invoke(Builder $query, bool $descending, string $property): void
                {
                    $query->orderByRaw('master_asset_price_tips.id '.($descending ? 'desc' : 'asc').' nulls last')
                        ->orderBy('master_assets.code');
                }
            }
        )->defaultDirection('desc');

        $queryBuilder = QueryBuilder::for(MasterAsset::class)
            ->leftJoin('groups', 'master_assets.group_id', '=', 'groups.id')
            ->leftJoin('currencies', 'groups.currency_id', '=', 'currencies.id')
            ->leftJoin('master_asset_stats', 'master_asset_stats.master_asset_id', '=', 'master_assets.id')
            ->leftJoin('master_asset_price_tips', fn ($join) => $join->on('master_asset_price_tips.master_asset_id', '=', 'master_assets.id')
                ->where('master_asset_price_tips.status', MasterAssetPriceTipStatusEnum::OPEN->value))
            ->leftJoin('master_product_categories as master_families', 'master_families.id', '=', 'master_assets.master_family_id')
            ->leftJoin('master_product_categories as master_departments', 'master_departments.id', '=', 'master_assets.master_department_id')
            ->when(
                $parent instanceof MasterShop,
                fn ($query) => $query
                    ->where('master_assets.master_shop_id', $parent->id)
                    ->where('master_assets.status', true)
                    ->where('master_assets.is_main', true)
                    ->whereNotNull('master_asset_price_tips.id')
            )
            ->when(
                $parent instanceof MasterVariant,
                fn ($query) => $query->where('master_assets.master_variant_id', $parent->id)
            )
            ->when(
                $parent instanceof MasterProductCategory,
                fn ($query) => $query
                    ->where('master_assets.status', true)
                    ->where('master_assets.is_main', true)
                    ->where(
                        match ($parent->type) {
                            MasterProductCategoryTypeEnum::FAMILY     => 'master_assets.master_family_id',
                            MasterProductCategoryTypeEnum::DEPARTMENT => 'master_assets.master_department_id',
                            default                                   => 'master_assets.master_sub_department_id',
                        },
                        $parent->id
                    )
            )
            ->select([
                'master_assets.id',
                'master_assets.code',
                'master_assets.name',
                'master_assets.slug',
                'master_assets.units',
                'master_assets.unit',
                'master_assets.web_images',
                'master_assets.price',
                'master_assets.rrp',
                'master_assets.master_prices',
                'master_assets.master_rrps',
                'master_assets.units_review',
                'master_assets.price_review',
                'master_assets.effective_cost',
                DB::raw("master_assets.data->'effective_cost_breakdown' as effective_cost_breakdown"),
                'currencies.code as currency_code',
                'master_asset_stats.number_current_assets as used_in',
                'master_asset_stats.number_customers_who_favourited as favourites',
                'master_asset_stats.total_products_rebel_prices as price_rebels',
                'master_asset_price_tips.id as price_tip_id',
                'master_asset_price_tips.kind as price_tip_kind',
                'master_asset_price_tips.reason as price_tip_reason',
                'master_asset_stats.price_tip_check',
                'master_families.code as master_family_code',
                'master_families.slug as master_family_slug',
                'master_departments.slug as master_department_slug',
            ])
            ->leftJoinLateral(
                DB::query()
                    ->fromSub(
                        DB::table('master_asset_has_stocks')
                            ->join('org_stocks', 'org_stocks.stock_id', '=', 'master_asset_has_stocks.stock_id')
                            ->join('organisations', 'organisations.id', '=', 'org_stocks.organisation_id')
                            ->whereColumn('master_asset_has_stocks.master_asset_id', 'master_assets.id')
                            ->groupBy('org_stocks.organisation_id', 'organisations.code')
                            ->select('org_stocks.organisation_id', 'organisations.code')
                            ->selectRaw('sum(org_stocks.quantity_available) as qty'),
                        'per_org'
                    )
                    ->selectRaw("min(per_org.qty) filter (where per_org.qty > 0) as stock_min, max(per_org.qty) filter (where per_org.qty > 0) as stock_max, count(*) filter (where per_org.qty <= 0) as orgs_out_of_stock, count(*) filter (where per_org.qty > 0) as orgs_with_stock, jsonb_agg(jsonb_build_object('code', per_org.code, 'qty', per_org.qty) order by per_org.qty desc) as stock_by_org"),
                'stock_per_org'
            )
            ->addSelect([
                'stock_per_org.stock_min',
                'stock_per_org.stock_max',
                'stock_per_org.orgs_out_of_stock',
                'stock_per_org.orgs_with_stock',
                'stock_per_org.stock_by_org',
            ])
            ->selectSub(
                "select string_agg(trade_units.code || ' ×' || trim_scale(model_has_trade_units.quantity), ', ' order by trade_units.code)
                 from model_has_trade_units
                 join trade_units on trade_units.id = model_has_trade_units.trade_unit_id
                 where model_has_trade_units.model_type = 'MasterAsset'
                   and model_has_trade_units.model_id = master_assets.id",
                'trade_units_label'
            )
            ->selectSub(GetMasterAssetPriceOutlier::familyUnitPriceMedianSql(), 'family_unit_price_median')
            ->selectSub($this->competitorPricesSql(), 'competitor_prices')
            ->defaultSort($priceTipSort)
            ->allowedSorts([
                'code',
                'name',
                'effective_cost',
                'price',
                'rrp',
                $priceTipSort,
            ])
            ->allowedFilters([$globalSearch]);

        $masterAssets = $queryBuilder
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();

        $salesFigures = GetMasterProductsPricingSales::make()->handle(
            $masterAssets->getCollection()->pluck('id')->all(),
            'year'
        );

        $masterAssets->getCollection()->transform(function (MasterAsset $masterAsset) use ($salesFigures) {
            $figures = $salesFigures[$masterAsset->id] ?? null;

            $masterAsset->sales     = $figures->sales ?? null;
            $masterAsset->sold      = $figures->sold ?? null;
            $masterAsset->customers = $figures->customers ?? null;
            $masterAsset->sales_ly  = $figures->sales_ly ?? null;

            return $masterAsset;
        });

        $masterShop = $parent instanceof MasterShop ? $parent : $parent->masterShop;
        $isDropship = $masterShop->type == ShopTypeEnum::DROPSHIPPING;

        $masterAssets->getCollection()->each(function (MasterAsset $masterAsset) use ($isDropship) {
            $masterAsset->price_tip     = $masterAsset->price_tip_id ? [
                'id'         => $masterAsset->price_tip_id,
                'label'  => MasterAssetPriceTipKindEnum::labels()[$masterAsset->price_tip_kind] ?? __('Worth a look'),
                'reason' => $masterAsset->price_tip_reason,
            ] : null;
            $priceTipCheck               = json_decode($masterAsset->price_tip_check ?? 'null', true);
            $masterAsset->price_tip_note = $masterAsset->price_tip_id || data_get($priceTipCheck, 'outcome') === 'nothing' ? null : data_get($priceTipCheck, 'text');
            $masterAsset->is_dropship   = $isDropship;
            $masterAsset->price_outlier = GetMasterAssetPriceOutlier::run($masterAsset->price, $masterAsset->units, $masterAsset->family_unit_price_median);
        });

        $partnerPricing = GetMasterAssetsPartnerPricing::run($masterShop, $masterAssets->getCollection());
        if ($partnerPricing) {
            $masterAssets->getCollection()->each(function (MasterAsset $masterAsset) use ($partnerPricing) {
                $masterAsset->partner_pricing = $partnerPricing['rows'][$masterAsset->id] ?? null;
            });
        }

        return $masterAssets;
    }

    public function tableStructure(MasterShop|MasterProductCategory|MasterVariant $parent, $prefix = null): \Closure
    {
        $masterShop = $parent instanceof MasterShop ? $parent : $parent->masterShop;

        return function (InertiaTable $table) use ($parent, $prefix, $masterShop) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState(
                    [
                        'title' => __('No master products found'),
                        'count' => $parent instanceof MasterProductCategory ? $parent->stats->number_current_master_assets : null,
                    ],
                )
                ->column(key: 'code', label: __('Code'), sortable: true, searchable: true)
                ->column(key: 'name', label: __('Info'), sortable: true, searchable: true);

            if ($parent instanceof MasterShop) {
                $table->column(key: 'master_family_code', label: __('Family'));
            }

            $table
                ->column(key: 'effective_cost', label: __('Cost price'), tooltip: __('Effective cost of one outer. For each organisation that stocks it: stock value per SKO (FIFO, what the stock on hand cost landed), or the last purchase price, or the current supplier cost when there is none, divided by units per SKO and multiplied by the trade units in the outer. The organisations are then averaged, weighted by the outers each one has available; with no stock anywhere it is a plain average. A value above the price and more than 3 times the cheapest organisation is left out as a packing mix-up; organisations more than 3 times apart are flagged. Hover a cost to see each organisation\'s values and share. Converted to each currency at today\'s rate'), sortable: true, align: 'right', tooltipIcon: true)
                ->column(key: 'price', label: __('Price'), sortable: true, align: 'right')
                ->column(key: 'rrp', label: __('RRP').'/'.($masterShop->type == ShopTypeEnum::DROPSHIPPING ? __('Outer') : __('Unit')), sortable: true, align: 'right');

            if (GetMasterAssetsPartnerPricing::appliesTo($masterShop)) {
                $table
                    ->column(key: 'partner_prices', label: __('Partners pay'))
                    ->column(key: 'sibling_price', label: __('Partners sell at'))
                    ->column(key: 'sibling_rrp', label: __('Partners RRP/Unit'));
            }

            $table
                ->column(key: 'price_tip', label: '', sortable: true, align: 'right')
                ->defaultSort('-price_tip');
        };
    }

    /**
     * What others sell the same item for (HELP-5221): every confirmed same-item competitor price of the row, per unit in
     * group currency, with how far it is from ours, for the price range and its pop-up on the pricing list.
     */
    private function competitorPricesSql(): string
    {
        $sql = $this->competitorPriceSql(group());

        return "select jsonb_agg(jsonb_build_object(
                    'competitor', competitors.name,
                    'competitor_slug', competitors.slug,
                    'retail', competitors.sells_to = 'consumer',
                    'price', {$sql['theirs_in_group']},
                    'difference', {$sql['difference']},
                    'url', competitor_products.url
                ) order by {$sql['theirs_in_group']})
                from master_asset_competitor_products
                join competitor_products on competitor_products.id = master_asset_competitor_products.competitor_product_id
                join competitors on competitors.id = competitor_products.competitor_id
                where master_asset_competitor_products.master_asset_id = master_assets.id
                  and master_asset_competitor_products.status = 'confirmed'
                  and master_asset_competitor_products.is_same_item";
    }
}
