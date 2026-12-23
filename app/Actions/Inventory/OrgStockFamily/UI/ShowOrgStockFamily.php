<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 06 Aug 2024 10:14:20 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStockFamily\UI;

use App\Actions\Catalogue\SalesAnalysis\GetSalesAnalysis;
use App\Actions\Catalogue\SalesAnalysis\SalesAnalysisScope;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Inventory\OrgStockFamily\UpdateOrgStockFamilyGbPallet;
use App\Actions\Inventory\UI\ShowInventoryDashboard;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Enums\UI\Inventory\OrgStockFamilyTabsEnum;
use App\Http\Resources\Goods\StockFamilyResource;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Inventory\OrgStockFamilyTimeSeriesResource;
use App\Actions\Traits\UI\WithBucketNavigation;
use App\Enums\Inventory\OrgStockFamily\OrgStockFamilyStateEnum;
use App\Models\Inventory\OrgStockFamily;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowOrgStockFamily extends OrgAction
{
    use WithBucketNavigation;

    use WithInventoryAuthorisation;

    public function handle(OrgStockFamily $orgStockFamily): OrgStockFamily
    {
        return $orgStockFamily;
    }

    public function asController(Organisation $organisation, Warehouse $warehouse, OrgStockFamily $orgStockFamily, ActionRequest $request): OrgStockFamily
    {
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(OrgStockFamilyTabsEnum::values());
        abort_unless($orgStockFamily->organisation_id === $warehouse->organisation_id, 404);

        return $this->handle($orgStockFamily);
    }

    private function getSubNavigation(OrgStockFamily $orgStockFamily, ActionRequest $request): array
    {
        $routeParameters = $request->route()->originalParameters();

        return [
            [
                'isAnchor' => true,
                'label'    => __('SKO Family'),
                'route'    => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.show',
                    'parameters' => $routeParameters,
                ],
                'leftIcon' => [
                    'icon'    => ['fal', 'fa-boxes-alt'],
                    'tooltip' => __('SKO Family'),
                ],
            ],
            [
                'label'    => __('SKOs'),
                'number'   => $orgStockFamily->stats->number_org_stocks ?? 0,
                'route'    => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.index',
                    'parameters' => $routeParameters,
                ],
                'leftIcon' => [
                    'icon'    => ['fal', 'fa-box'],
                    'tooltip' => __('SKOs'),
                ],
            ],
            [
                'label'    => __('Invoices'),
                'route'    => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.invoices',
                    'parameters' => $routeParameters,
                ],
                'leftIcon' => [
                    'icon'    => ['fal', 'fa-file-invoice-dollar'],
                    'tooltip' => __('Invoices'),
                ],
            ],
        ];
    }

    private function gbPallet(OrgStockFamily $orgStockFamily, ActionRequest $request): ?array
    {
        if (!$orgStockFamily->organisation->is_manufacturing_hub) {
            return null;
        }

        $gbOrgStocks = $orgStockFamily->orgStocks()
            ->whereIn('state', [OrgStockStateEnum::ACTIVE, OrgStockStateEnum::DISCONTINUING])
            ->whereRelation('stock', 'is_gb_origin', true)
            ->count();
        if (!$gbOrgStocks) {
            return null;
        }

        return [
            'value'         => $orgStockFamily->gb_separate_pallet,
            'can_edit'      => UpdateOrgStockFamilyGbPallet::canEdit($request->user(), $orgStockFamily->organisation),
            'gb_org_stocks' => $gbOrgStocks,
            'route'         => [
                'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.gb_pallet.update',
                'parameters' => $request->route()->originalParameters(),
            ],
        ];
    }

    public function htmlResponse(OrgStockFamily $orgStockFamily, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Inventory/OrgStockFamily',
            [
                'title'       => __('stock family') . ' ' . $orgStockFamily->code,
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'navigation'  => [
                    'previous' => $this->getPrevious($orgStockFamily, $request),
                    'next'     => $this->getNext($orgStockFamily, $request),
                ],
                'pageHead'    => [
                    'icon'          => [
                        'icon'  => ['fal', 'fa-boxes-alt'],
                        'title' => __('Stock family'),
                    ],
                    'title'         => $orgStockFamily->name,
                    'afterTitle'    => [
                        'label'   => $orgStockFamily->code,
                        'tooltip' => __('Reference'),
                    ],
                    'subNavigation' => $this->getSubNavigation($orgStockFamily, $request),
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => OrgStockFamilyTabsEnum::navigation(),
                ],

                'gb_pallet'   => $this->gbPallet($orgStockFamily, $request),

                OrgStockFamilyTabsEnum::SHOWCASE->value => $this->tab == OrgStockFamilyTabsEnum::SHOWCASE->value ?
                    fn () => GetOrgStockFamilyShowcase::run($orgStockFamily)
                    : Inertia::optional(fn () => GetOrgStockFamilyShowcase::run($orgStockFamily)),

                OrgStockFamilyTabsEnum::SALES_ANALYSIS->value => $this->tab == OrgStockFamilyTabsEnum::SALES_ANALYSIS->value ?
                    Inertia::defer(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forOrgStockFamily($orgStockFamily), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners'])), 'sales_analysis')
                    : Inertia::optional(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forOrgStockFamily($orgStockFamily), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners']))),

                'sales_analysis_teaser' => $this->tab == OrgStockFamilyTabsEnum::SHOWCASE->value ?
                    Inertia::defer(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forOrgStockFamily($orgStockFamily)), 'sales_analysis_teaser')
                    : Inertia::optional(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forOrgStockFamily($orgStockFamily))),

                OrgStockFamilyTabsEnum::SALES->value => $this->tab == OrgStockFamilyTabsEnum::SALES->value ?
                    fn () => OrgStockFamilyTimeSeriesResource::collection(IndexOrgStockFamilyTimeSeries::run($orgStockFamily, OrgStockFamilyTabsEnum::SALES->value))
                    : Inertia::optional(fn () => OrgStockFamilyTimeSeriesResource::collection(IndexOrgStockFamilyTimeSeries::run($orgStockFamily, OrgStockFamilyTabsEnum::SALES->value))),

                OrgStockFamilyTabsEnum::HISTORY->value => $this->tab == OrgStockFamilyTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($orgStockFamily->stockFamily, OrgStockFamilyTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($orgStockFamily->stockFamily, OrgStockFamilyTabsEnum::HISTORY->value))),

                'salesData' => $this->tab == OrgStockFamilyTabsEnum::SHOWCASE->value ?
                    fn () => GetOrgStockFamilyTimeSeriesData::run($orgStockFamily)
                    : Inertia::optional(fn () => GetOrgStockFamilyTimeSeriesData::run($orgStockFamily)),
            ]
        )->table(IndexHistory::make()->tableStructure(prefix: OrgStockFamilyTabsEnum::HISTORY->value))
         ->table(IndexOrgStockFamilyTimeSeries::make()->tableStructure(prefix: OrgStockFamilyTabsEnum::SALES->value));
    }

    public function jsonResponse(OrgStockFamily $orgStockFamily): StockFamilyResource
    {
        return new StockFamilyResource($orgStockFamily);
    }

    public function getBreadcrumbs(array $routeParameters, $suffix = null): array
    {
        /** @var OrgStockFamily $orgStockFamily */
        $orgStockFamily = OrgStockFamily::where('slug', $routeParameters['orgStockFamily'])->firstOrFail();

        return array_merge(
            ShowInventoryDashboard::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.index',
                                'parameters' => Arr::except($routeParameters, ['orgStockFamily']),
                            ],
                            'label' => __('SKOs families'),
                            'icon'  => 'fal fa-bars',
                        ],
                        'model' => [
                            'route' => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.show',
                                'parameters' => $routeParameters,
                            ],
                            'label' => $orgStockFamily->code,
                            'icon'  => 'fal fa-bars',
                        ],
                    ],
                    'suffix'         => $suffix,
                ],
            ]
        );
    }

    public function getPrevious(OrgStockFamily $orgStockFamily, ActionRequest $request): ?array
    {
        $previous = $this->getOrgStockFamilyNeighbour($orgStockFamily, $request, forward: false);

        return $this->getNavigation($previous, $request->route()->getName());
    }

    private function getOrgStockFamilyNeighbour(OrgStockFamily $orgStockFamily, ActionRequest $request, bool $forward): ?OrgStockFamily
    {
        $query = OrgStockFamily::query()
            ->where('org_stock_families.organisation_id', $orgStockFamily->organisation_id);

        $state = match ($request->input('bucket')) {
            'active'        => OrgStockFamilyStateEnum::ACTIVE,
            'discontinuing' => OrgStockFamilyStateEnum::DISCONTINUING,
            'discontinued'  => OrgStockFamilyStateEnum::DISCONTINUED,
            'in_process'    => OrgStockFamilyStateEnum::IN_PROCESS,
            default         => null,
        };

        if ($state) {
            $query->where('org_stock_families.state', $state);
        }

        return $this->getBucketNeighbour(
            query: $query,
            model: $orgStockFamily,
            sort: $request->input('bucket_sort'),
            sortColumns: [
                'code' => 'org_stock_families.code',
                'name' => 'org_stock_families.name',
            ],
            defaultSort: ['org_stock_families.code', false],
            forward: $forward
        );
    }

    public function getNext(OrgStockFamily $orgStockFamily, ActionRequest $request): ?array
    {
        $next = $this->getOrgStockFamilyNeighbour($orgStockFamily, $request, forward: true);

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?OrgStockFamily $orgStockFamily, string $routeName): ?array
    {
        if (!$orgStockFamily) {
            return null;
        }

        return match ($routeName) {
            'grp.org.warehouses.show.inventory.org_stock_families.show' => [
                'label' => $orgStockFamily->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'   => $this->organisation->slug,
                        'warehouse'      => $this->warehouse->slug,
                        'orgStockFamily' => $orgStockFamily->slug,
                    ],
                ],
            ],
        };
    }
}
