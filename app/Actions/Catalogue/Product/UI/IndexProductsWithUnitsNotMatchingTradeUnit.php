<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 00:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product\UI;

use App\Actions\Catalogue\Shop\UI\ShowCatalogue;
use App\Actions\OrgAction;
use App\Actions\Traits\WithUnitsNotMatchingTradeUnit;
use App\Enums\UI\Catalogue\ProductsTabsEnum;
use App\Http\Resources\Catalogue\ProductsWithMismatchFamilyResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexProductsWithUnitsNotMatchingTradeUnit extends OrgAction
{
    use WithUnitsNotMatchingTradeUnit;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            "products.{$this->shop->id}.view",
            "web.{$this->shop->id}.view",
            'group-webmaster.view',
            "accounting.{$this->shop->organisation_id}.view"
        ]);
    }

    public function count(Shop $shop): int
    {
        return $this->productsWithUnitsNotMatchingTradeUnit(Product::query(), $shop)->count();
    }

    public function handle(Shop $parent, ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereAnyWordStartWith('products.name', $value)
                    ->orWhereStartWith('products.code', $value)
                    ->orWhereStartWith('shops.code', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for($this->productsWithUnitsNotMatchingTradeUnit(Product::query(), $parent));

        $queryBuilder
            ->leftJoin('organisations', 'organisations.id', 'products.organisation_id')
            ->leftJoin('shops', 'shops.id', 'products.shop_id')
            ->defaultSort(['products.code', 'products.shop_id'])
            ->select([
                'products.id',
                'products.slug',
                'products.code',
                'products.name',
                'products.state',
                'products.is_for_sale',
                'products.web_images',
                'products.unit',
                'products.units',
                'products.asset_id',
                'products.master_product_id',
                'organisations.slug as organisation_slug',
                'shops.slug as shop_slug',
                'shops.code as shop_code',
            ])
            ->selectRaw('single_trade_unit_model.code as trade_units_label')
            ->selectRaw('trim_scale(products_trade_unit.quantity) as trade_unit_quantity')
            ->selectRaw('single_trade_unit_model.name as trade_unit_name');

        return $queryBuilder
            ->allowedSorts(['code', 'shop_code', 'name', 'units'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState(['title' => __('No products found'), 'count' => 0])
                ->column(key: 'state', label: ['fal', 'fa-yin-yang'], type: 'icon')
                ->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'shop_code', label: __('Shop'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'units', label: __('Units'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'trade_unit_quantity', label: __('Units in trade unit'), canBeHidden: false, align: 'right')
                ->column(key: 'trade_units_label', label: __('Trade unit'), canBeHidden: false)
                ->column(key: 'trade_unit_name', label: __('Trade unit name'), canBeHidden: false);
        };
    }

    public function jsonResponse(LengthAwarePaginator $products): AnonymousResourceCollection
    {
        return ProductsWithMismatchFamilyResource::collection($products);
    }

    public function htmlResponse(LengthAwarePaginator $products, ActionRequest $request): Response
    {
        $title = __('Products with units not matching their trade unit');

        return Inertia::render(
            'Org/Catalogue/Products',
            [
                'breadcrumbs'                  => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'                        => $title,
                'pageHead'                     => [
                    'title'       => $title,
                    'is_negative' => true,
                    'icon'        => [
                        'icon'  => ['fal', 'fa-cube'],
                        'title' => $title
                    ],
                ],
                'data'                         => ProductsWithMismatchFamilyResource::collection($products),
                'tabs'                         => [
                    'current'    => $this->tab,
                    'navigation' => ProductsTabsEnum::navigationExcept([ProductsTabsEnum::INDEX_ORDERING, ProductsTabsEnum::SALES]),
                ],
                ProductsTabsEnum::INDEX->value => fn () => ProductsWithMismatchFamilyResource::collection($products),
            ]
        )->table($this->tableStructure(prefix: ProductsTabsEnum::INDEX->value));
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request)->withTab(ProductsTabsEnum::values());

        return $this->handle($shop, ProductsTabsEnum::INDEX->value);
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowCatalogue::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.shops.show.catalogue.products.units_not_matching_trade_unit.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop']),
                        ],
                        'label' => __('Products'),
                        'icon'  => 'fal fa-bars'
                    ],
                    'suffix' => '('.__('Units not matching trade unit').')'
                ]
            ]
        );
    }
}
