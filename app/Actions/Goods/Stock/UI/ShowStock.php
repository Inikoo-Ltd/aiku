<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 23 Mar 2024 12:56:01 Malaysia Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\Stock\UI;

use App\Actions\Catalogue\SalesAnalysis\GetSalesAnalysis;
use App\Actions\Catalogue\SalesAnalysis\SalesAnalysisScope;
use App\Actions\CRM\CustomerClaim\UI\IndexCustomerClaimLinesInStock;
use App\Actions\Goods\StockFamily\UI\ShowStockFamily;
use App\Actions\Goods\TradeUnit\UI\IndexTradeUnitsInStock;
use App\Actions\Goods\UI\ShowGoodsDashboard;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Inventory\OrgStock\UI\IndexOrgStocksInStock;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithGoodsAuthorisation;
use App\Enums\UI\SupplyChain\StockTabsEnum;
use App\Http\Resources\CRM\CustomerClaimLinesInStockResource;
use App\Http\Resources\Goods\StockSupplierProductsResource;
use App\Http\Resources\Goods\StockTimeSeriesResource;
use App\Http\Resources\Goods\TradeUnitsResource;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Inventory\OrgStockResource;
use App\Http\Resources\Inventory\OrgStocksResource;
use App\Models\Goods\Stock;
use App\Models\Goods\StockFamily;
use App\Models\SysAdmin\Group;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowStock extends OrgAction
{
    use WithGoodsAuthorisation;
    use WithStockNavigation;

    private Group|StockFamily $parent;

    public function handle(Stock $stock): Stock
    {
        return $stock;
    }


    public function asController(Stock $stock, ActionRequest $request): Stock
    {
        $this->parent = group();
        $this->initialisationFromGroup($this->parent, $request)->withTab(StockTabsEnum::values());

        return $this->handle($stock);
    }

    public function inStockFamily(StockFamily $stockFamily, Stock $stock, ActionRequest $request): Stock
    {
        $this->parent = $stockFamily;
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($stock);
    }

    public function htmlResponse(Stock $stock, ActionRequest $request): Response
    {
        return Inertia::render(
            'Goods/Stock',
            [
                'title'                        => __('Master SKO').' '.$stock->code,
                'breadcrumbs'                  => $this->getBreadcrumbs(
                    $stock,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'                   => [
                    'previous' => $this->getPrevious($stock, $request),
                    'next'     => $this->getNext($stock, $request),
                ],
                'pageHead'                     => [
                    'icon'  => [
                        'title' => __('Master SKO'),
                        'icon'  => 'fal fa-cloud-rainbow'
                    ],
                    'model'      => __('Master SKO'),
                    'title'      => $stock->code,
                    'afterTitle' => [
                        'label' => $stock->name
                    ],
                    'actions'    => [
                        $this->canEdit ? [
                            'type'  => 'button',
                            'style' => 'edit',
                            'route' => [
                                'name'       => preg_replace('/show$/', 'edit', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ] : false,
                        $this->canEdit ? [
                            'type'  => 'button',
                            'style' => 'edit',
                            'label' => __('Composition'),
                            'icon'  => ['fal', 'fa-atom'],
                            'route' => [
                                'name'       => 'grp.goods.stocks.composition',
                                'parameters' => [
                                    'stock' => $stock->slug,
                                ]
                            ]
                        ] : false,
                        [
                            'type'  => 'button',
                            'style' => 'secondary',
                            'label' => __('Labels'),
                            'icon'  => ['fal', 'fa-tags'],
                            'route' => [
                                'name'       => 'grp.goods.stocks.show.labels',
                                'parameters' => [
                                    'stock' => $stock->slug,
                                ]
                            ]
                        ],
                        $this->canDelete ? [
                            'type'  => 'button',
                            'style' => 'delete',
                            'route' => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.show.stocks.remove',
                                'parameters' => array_values($request->route()->originalParameters())
                            ]

                        ] : false
                    ]
                ],
                'tabs'                         => [
                    'current'    => $this->tab,
                    'navigation' => StockTabsEnum::navigation()

                ],
                StockTabsEnum::SHOWCASE->value => $this->tab == StockTabsEnum::SHOWCASE->value ?
                    fn () => GetStockShowcase::run($stock)
                    : Inertia::optional(fn () => GetStockShowcase::run($stock)),

                StockTabsEnum::SALES_ANALYSIS->value => $this->tab === StockTabsEnum::SALES_ANALYSIS->value ?
                    Inertia::defer(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forStock($stock), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners'])), 'sales_analysis')
                    : Inertia::optional(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forStock($stock), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners']))),

                'sales_analysis_teaser' => $this->tab === StockTabsEnum::SHOWCASE->value ?
                    Inertia::defer(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forStock($stock)), 'sales_analysis_teaser')
                    : Inertia::optional(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forStock($stock))),

                StockTabsEnum::SALES->value => $this->tab == StockTabsEnum::SALES->value ?
                    fn () => StockTimeSeriesResource::collection(IndexStockTimeSeries::run($stock, StockTabsEnum::SALES->value))
                    : Inertia::optional(fn () => StockTimeSeriesResource::collection(IndexStockTimeSeries::run($stock, StockTabsEnum::SALES->value))),

                StockTabsEnum::ORG_STOCKS->value => $this->tab == StockTabsEnum::ORG_STOCKS->value ?
                    fn () => OrgStocksResource::collection(IndexOrgStocksInStock::run($stock, StockTabsEnum::ORG_STOCKS->value))
                    : Inertia::optional(fn () => OrgStocksResource::collection(IndexOrgStocksInStock::run($stock, StockTabsEnum::ORG_STOCKS->value))),

                StockTabsEnum::SUPPLIER_PRODUCTS->value => $this->tab == StockTabsEnum::SUPPLIER_PRODUCTS->value ?
                    fn () => StockSupplierProductsResource::collection(IndexStockSupplierProducts::run($stock, StockTabsEnum::SUPPLIER_PRODUCTS->value))
                    : Inertia::optional(fn () => StockSupplierProductsResource::collection(IndexStockSupplierProducts::run($stock, StockTabsEnum::SUPPLIER_PRODUCTS->value))),
                'can_set_preferred_supplier'           => $this->canEdit,

                StockTabsEnum::TRADE_UNITS->value => $this->tab == StockTabsEnum::TRADE_UNITS->value ?
                    fn () => TradeUnitsResource::collection(IndexTradeUnitsInStock::run($stock, StockTabsEnum::TRADE_UNITS->value))
                    : Inertia::optional(fn () => TradeUnitsResource::collection(IndexTradeUnitsInStock::run($stock, StockTabsEnum::TRADE_UNITS->value))),

                StockTabsEnum::HISTORY->value => $this->tab == StockTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($stock, StockTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($stock, StockTabsEnum::HISTORY->value))),

                StockTabsEnum::FEEDBACKS->value => $this->tab == StockTabsEnum::FEEDBACKS->value ?
                    fn () => CustomerClaimLinesInStockResource::collection(IndexCustomerClaimLinesInStock::run($stock, StockTabsEnum::FEEDBACKS->value))
                    : Inertia::optional(fn () => CustomerClaimLinesInStockResource::collection(IndexCustomerClaimLinesInStock::run($stock, StockTabsEnum::FEEDBACKS->value)))


            ]
        )->table(IndexTradeUnitsInStock::make()->tableStructure(prefix: StockTabsEnum::TRADE_UNITS->value))
            ->table(IndexOrgStocksInStock::make()->tableStructure(prefix: StockTabsEnum::ORG_STOCKS->value))
            ->table(IndexStockSupplierProducts::make()->tableStructure(prefix: StockTabsEnum::SUPPLIER_PRODUCTS->value))
            ->table(IndexStockTimeSeries::make()->tableStructure(prefix: StockTabsEnum::SALES->value))
            ->table(IndexHistory::make()->tableStructure(prefix: StockTabsEnum::HISTORY->value, model: $stock))
            ->table(IndexCustomerClaimLinesInStock::make()->tableStructure(prefix: StockTabsEnum::FEEDBACKS->value));
    }


    public function jsonResponse(Stock $stock): OrgStockResource
    {
        return new OrgStockResource($stock);
    }

    public function getBreadcrumbs(Stock $stock, string $routeName, array $routeParameters, $suffix = null): array
    {
        $headCrumb = function (Stock $stock, array $routeParameters, $suffix) {
            $label = match ($routeParameters['index']['name']) {
                'grp.goods.stocks.active_stocks.index' => __('Active SKOs'),
                'grp.goods.stocks.in_process_stocks.index' => __('In process SKOs'),
                'grp.goods.stocks.discontinuing_stocks.index' => __('Discontinuing SKOs'),
                'grp.goods.stocks.discontinued_stocks.index' => __('Discontinued SKOs'),
                default => __('SKOs')
            };

            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => $label
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $stock->code,
                        ],
                    ],
                    'suffix'         => $suffix,

                ],
            ];
        };

        return match ($routeName) {
            'grp.goods.stocks.show',
            'grp.goods.stocks.active_stocks.show',
            'grp.goods.stocks.in_process_stocks.show',
            'grp.goods.stocks.discontinuing_stocks.show',
            'grp.goods.stocks.discontinued_stocks.show'
            =>
            array_merge(
                ShowGoodsDashboard::make()->getBreadcrumbs(),
                $headCrumb(
                    $stock,
                    [
                        'index' => [
                            'name'       => preg_replace('/show$/', 'index', $routeName),
                            'parameters' => []
                        ],
                        'model' => [
                            'name'       => $routeName,
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.goods.stock_families.show.stocks.show' =>
            array_merge(
                (new ShowStockFamily())->getBreadcrumbs($routeParameters['stockFamily']),
                $headCrumb(
                    $stock,
                    [
                        'index' => [
                            'name'       => 'grp.goods.stock_families.show.stocks.index',
                            'parameters' => Arr::except($routeParameters, 'stock')
                        ],
                        'model' => [
                            'name'       => 'grp.goods.stock_families.show.stocks.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

}
