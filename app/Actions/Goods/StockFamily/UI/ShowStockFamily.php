<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 23 Mar 2024 12:24:25 Malaysia Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\StockFamily\UI;

use App\Actions\Catalogue\SalesAnalysis\GetSalesAnalysis;
use App\Actions\Catalogue\SalesAnalysis\SalesAnalysisScope;
use App\Actions\CRM\CustomerClaim\UI\IndexCustomerClaimLinesInStock;
use App\Actions\CRM\CustomerClaim\UI\IndexCustomerClaimsPerStockInStockFamily;
use App\Actions\Goods\Stock\UI\IndexStocks;
use App\Actions\Goods\UI\ShowGoodsDashboard;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithGoodsAuthorisation;
use App\Enums\UI\SupplyChain\StockFamilyTabsEnum;
use App\Http\Resources\CRM\CustomerClaimLinesInStockResource;
use App\Http\Resources\CRM\CustomerClaimsPerStockResource;
use App\Http\Resources\Goods\StockFamilyResource;
use App\Http\Resources\Goods\StocksResource;
use App\Http\Resources\Goods\StockTimeSeriesResource;
use App\Http\Resources\History\HistoryResource;
use App\Actions\Traits\UI\WithBucketNavigation;
use App\Enums\Goods\StockFamily\StockFamilyStateEnum;
use App\Models\Goods\StockFamily;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowStockFamily extends OrgAction
{
    use WithBucketNavigation;

    use WithGoodsAuthorisation;

    public function handle(StockFamily $stockFamily): StockFamily
    {
        return $stockFamily;
    }

    public function asController(StockFamily $stockFamily, ActionRequest $request): StockFamily
    {
        $this->initialisationFromGroup(group(), $request)->withTab(StockFamilyTabsEnum::values());

        return $this->handle($stockFamily);
    }

    public function htmlResponse(StockFamily $stockFamily, ActionRequest $request): Response
    {
        return Inertia::render(
            'Goods/StockFamily',
            [
                'title'       => __('Master SKO family').' '.$stockFamily->code,
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'navigation'  => [
                    'previous' => $this->getPrevious($stockFamily, $request),
                    'next'     => $this->getNext($stockFamily, $request),
                ],
                'pageHead'    => [
                    'icon'    =>
                        [
                            'icon'  => ['fal', 'fa-boxes-alt'],
                            'title' => __('Master SKO family')
                        ],
                    'model'      => __('Master SKO family'),
                    'title'      => $stockFamily->code,
                    'afterTitle' => [
                        'label' => $stockFamily->name
                    ],
                    'actions' => [
                        $this->canEdit ? [
                            'type'  => 'button',
                            'style' => 'edit',
                            'route' => [
                                'name'       => preg_replace('/show$/', 'edit', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ] : false,
                    ],
                ],
                'createStockRoute' => [
                    'name'       => 'grp.goods.stock-families.show.stocks.create',
                    'parameters' => [
                        'stockFamily' => $stockFamily->slug
                    ]
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => StockFamilyTabsEnum::navigation()

                ],

                StockFamilyTabsEnum::SHOWCASE->value => $this->tab == StockFamilyTabsEnum::SHOWCASE->value ?
                    fn () => GetStockFamilyShowcase::run($stockFamily)
                    : Inertia::optional(fn () => GetStockFamilyShowcase::run($stockFamily)),
                'sales_analysis_teaser' => $this->tab == StockFamilyTabsEnum::SHOWCASE->value ?
                    Inertia::defer(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forStockFamily($stockFamily)), 'sales_analysis_teaser')
                    : Inertia::optional(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forStockFamily($stockFamily))),
                StockFamilyTabsEnum::SALES_ANALYSIS->value => $this->tab === StockFamilyTabsEnum::SALES_ANALYSIS->value ?
                    Inertia::defer(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forStockFamily($stockFamily), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners'])), 'sales_analysis')
                    : Inertia::optional(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forStockFamily($stockFamily), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners']))),
                StockFamilyTabsEnum::STOCKS->value    => $this->tab == StockFamilyTabsEnum::STOCKS->value
                    ?
                    fn () => StocksResource::collection(
                        IndexStocks::run(
                            parent: $stockFamily,
                            prefix: StockFamilyTabsEnum::STOCKS->value,
                            bucket: 'all'
                        )
                    )
                    : Inertia::optional(fn () => StocksResource::collection(
                        IndexStocks::run(
                            parent: $stockFamily,
                            prefix: StockFamilyTabsEnum::STOCKS->value,
                            bucket: 'all'
                        )
                    )),
                StockFamilyTabsEnum::SALES->value => $this->tab == StockFamilyTabsEnum::SALES->value ?
                    fn () => StockTimeSeriesResource::collection(IndexStockFamilyTimeSeries::run($stockFamily, StockFamilyTabsEnum::SALES->value))
                    : Inertia::optional(fn () => StockTimeSeriesResource::collection(IndexStockFamilyTimeSeries::run($stockFamily, StockFamilyTabsEnum::SALES->value))),
                StockFamilyTabsEnum::HISTORY->value  => $this->tab == StockFamilyTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($stockFamily, StockFamilyTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($stockFamily, StockFamilyTabsEnum::HISTORY->value))),
                StockFamilyTabsEnum::FEEDBACKS->value => $this->tab == StockFamilyTabsEnum::FEEDBACKS->value ?
                    fn () => CustomerClaimLinesInStockResource::collection(IndexCustomerClaimLinesInStock::run($stockFamily, StockFamilyTabsEnum::FEEDBACKS->value))
                    : Inertia::optional(fn () => CustomerClaimLinesInStockResource::collection(IndexCustomerClaimLinesInStock::run($stockFamily, StockFamilyTabsEnum::FEEDBACKS->value))),
                'feedbacks_by_sko' => $this->tab == StockFamilyTabsEnum::FEEDBACKS->value ?
                    fn () => CustomerClaimsPerStockResource::collection(IndexCustomerClaimsPerStockInStockFamily::run($stockFamily, 'feedbacks_by_sko'))
                    : Inertia::optional(fn () => CustomerClaimsPerStockResource::collection(IndexCustomerClaimsPerStockInStockFamily::run($stockFamily, 'feedbacks_by_sko')))
            ]
        )->table(
            IndexStocks::make()->tableStructure(
                parent: $stockFamily,
                prefix: StockFamilyTabsEnum::STOCKS->value,
            )
        )->table(IndexStockFamilyTimeSeries::make()->tableStructure(prefix: StockFamilyTabsEnum::SALES->value))
            ->table(IndexHistory::make()->tableStructure(prefix: StockFamilyTabsEnum::HISTORY->value, model: $stockFamily))
            ->table(IndexCustomerClaimLinesInStock::make()->tableStructure(prefix: StockFamilyTabsEnum::FEEDBACKS->value, inFamily: true))
            ->table(IndexCustomerClaimsPerStockInStockFamily::make()->tableStructure(prefix: 'feedbacks_by_sko'));
    }


    public function jsonResponse(StockFamily $stockFamily): StockFamilyResource
    {
        return new StockFamilyResource($stockFamily);
    }

    public function getBreadcrumbs(array $routeParameters, $suffix = null): array
    {
        $stockFamily = StockFamily::where('slug', $routeParameters['stockFamily'])->firstOrFail();

        return array_merge(
            ShowGoodsDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => [
                                'name' => 'grp.goods.stock-families.index',
                            ],
                            'label' => __('Master SKOs families'),
                            'icon'  => 'fal fa-bars'
                        ],
                        'model' => [
                            'route' => [
                                'name'       => 'grp.goods.stock-families.show',
                                'parameters' => [$stockFamily->slug]
                            ],
                            'label' => $stockFamily->code,
                            'icon'  => 'fal fa-bars'
                        ],
                    ],
                    'suffix'         => $suffix,

                ],
            ]
        );
    }

    public function getPrevious(StockFamily $stockFamily, ActionRequest $request): ?array
    {
        return $this->getNavigation($this->getStockFamilyNeighbour($stockFamily, $request, forward: false), $request->route()->getName());
    }

    public function getNext(StockFamily $stockFamily, ActionRequest $request): ?array
    {
        return $this->getNavigation($this->getStockFamilyNeighbour($stockFamily, $request, forward: true), $request->route()->getName());
    }

    private function getStockFamilyNeighbour(StockFamily $stockFamily, ActionRequest $request, bool $forward): ?StockFamily
    {
        $query = StockFamily::query()->where('stock_families.group_id', $stockFamily->group_id);

        $state = match ($request->input('bucket')) {
            'active'        => StockFamilyStateEnum::ACTIVE,
            'discontinuing' => StockFamilyStateEnum::DISCONTINUING,
            'discontinued'  => StockFamilyStateEnum::DISCONTINUED,
            'in_process'    => StockFamilyStateEnum::IN_PROCESS,
            default         => null,
        };

        if ($state) {
            $query->where('stock_families.state', $state);
        }

        return $this->getBucketNeighbour(
            query: $query,
            model: $stockFamily,
            sort: $request->input('bucket_sort'),
            sortColumns: [
                'code' => 'stock_families.code',
                'name' => 'stock_families.name',
            ],
            defaultSort: ['stock_families.code', false],
            forward: $forward
        );
    }

    private function getNavigation(?StockFamily $stockFamily, string $routeName): ?array
    {
        if (!$stockFamily) {
            return null;
        }

        return match ($routeName) {
            'grp.goods.stock-families.show' => [
                'label' => $stockFamily->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'stockFamily' => $stockFamily->slug
                    ]

                ]
            ]
        };
    }
}
