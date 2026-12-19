<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 06 Aug 2024 16:07:33 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock\UI;

use App\Actions\Catalogue\SalesAnalysis\GetSalesAnalysis;
use App\Actions\CRM\CustomerClaim\UI\IndexCustomerClaimLinesInStock;
use App\Actions\Catalogue\SalesAnalysis\SalesAnalysisScope;
use App\Actions\Goods\StockFamily\UI\ShowStockFamily;
use App\Actions\Goods\TradeUnit\UI\IndexTradeUnitsInOrgStock;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Inventory\OrgStock\DiscontinueOrgStocks;
use App\Actions\Inventory\OrgStockFamily\UI\ShowOrgStockFamily;
use App\Actions\Inventory\UI\ShowInventoryDashboard;
use App\Actions\Inventory\OrgStock\UpdateOrgStockEphemeralNote;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\UI\IndexPurchaseOrders;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\UI\Procurement\OrgStockTabsEnum;
use App\Actions\Production\Artefact\GetOrgStockArtefact;
use App\Actions\Production\Artefact\UI\GetArtefactCompliance;
use App\Actions\Production\Artefact\UI\GetArtefactLabels;
use App\Actions\Production\Artefact\UI\GetArtefactManufactureTasks;
use App\Actions\Production\Artefact\UI\IndexArtefactBatches;
use App\Actions\Production\Artefact\UI\ShowArtefact;
use App\Http\Resources\Production\ArtefactBatchesResource;
use App\Models\Production\Artefact;
use App\Http\Resources\CRM\CustomerClaimLinesInStockResource;
use App\Http\Resources\Goods\TradeUnitsResource;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Inventory\OrgStockResource;
use App\Http\Resources\Inventory\OrgStockSupplierProductsResource;
use App\Http\Resources\Procurement\PurchaseOrdersResource;
use App\Models\Inventory\OrgStock;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Closure;
use Lorisleiva\Actions\ActionRequest;

class ShowOrgStock extends OrgAction
{
    use WithInventoryAuthorisation;
    use WithOrgStock;
    use WithOrgStockNavigation;
    use WithOrgStockSubNavigation;

    private string $tabsEnum = OrgStockTabsEnum::class;

    public function handle(OrgStock $orgStock): OrgStock
    {
        return $orgStock;
    }

    public function getParent(OrgStock $orgStock): ?array
    {
        if (!$orgStock->orgStockFamily) {
            return null;
        }

        $organisation = $orgStock->orgStockFamily->organisation;

        return [
            'label' => $orgStock->orgStockFamily->name,
            'route' => [
                'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.show',
                'parameters' => [
                    'organisation'   => $organisation->slug,
                    'warehouse'      => $this->warehouse->slug,
                    'orgStockFamily' => $orgStock->orgStockFamily->slug
                ]
            ]
        ];
    }

    public function htmlResponse(OrgStock $orgStock, ActionRequest $request): Response
    {
        $canDiscontinue = DiscontinueOrgStocks::canChangeStatus($request->user(), $this->organisation);
        $canRevalue     = $request->user()->authTo("accounting.{$orgStock->organisation_id}.edit");
        $hasMaster     = $orgStock->stock;
        $subNavigation = $this->getOrgStockSubNavigation($orgStock, $request);
        $artefact      = GetOrgStockArtefact::run($orgStock, $request->user());

        $miniBreadcrumbs = [];
        if ($orgStock->orgStockFamily) {
            $organisation = $orgStock->orgStockFamily->organisation;

            $miniBreadcrumbs[] = [
                'label'   => $orgStock->orgStockFamily->code,
                'to'      => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.show',
                    'parameters' => [
                        'organisation'   => $organisation->slug,
                        'warehouse'      => $this->warehouse->slug,
                        'orgStockFamily' => $orgStock->orgStockFamily->slug
                    ]
                ],
                'tooltip' => __('Org Stock Family'),
                'icon'    => ['fal', 'fa-boxes-alt']
            ];
        }

        $miniBreadcrumbs[] = [
            'label'   => $orgStock->code,
            'to'      => null,
            'tooltip' => __('Org Stock'),
            'icon'    => ['fal', 'fa-box']
        ];


        $inertiaResponse = Inertia::render(
            'Org/Inventory/OrgStock',
            [
                'title'       => __('SKO') . ' (' . $orgStock->code . ')',
                'breadcrumbs' => $this->getBreadcrumbs(
                    $orgStock,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => [
                    'previous' => $this->getPreviousModel($orgStock, $request),
                    'up'       => $this->getParent($orgStock),
                    'next'     => $this->getNextModel($orgStock, $request),
                ],
                'mini_breadcrumbs'  => $miniBreadcrumbs,
                'pageHead'    => [
                    'icon'          => [
                        'title' => __('SKO'),
                        'icon'  => 'fal fa-box'
                    ],
                    'model'         => __('SKO'),
                    'title'         => $orgStock->code,
                    'afterTitle'    => $orgStock->is_on_demand ? [
                        'label'   => __('On Demand'),
                        'tooltip' => __('Stock figure is not tracked, products advertise a fixed quantity')
                    ] : ($orgStock->is_excluded_from_auto_ordering ? [
                        'label'   => __('No auto order'),
                        'tooltip' => __('Procurement auto-fill proposals skip this SKO')
                    ] : null),
                    'iconRight'          => $orgStock->state->stateIcon()[$orgStock->state->value],
                    'actions'       => [
                        [
                            'type'  => 'button',
                            'style' => 'edit',
                            'label' => __('Edit SKO'),
                            'route' => [
                                'name'       => preg_replace('/\.show$/', '.edit', $request->route()->getName()),
                                'parameters' => $request->route()->originalParameters(),
                            ]
                        ],
                        [
                            'type'  => 'button',
                            'style' => 'edit',
                            'label' => __('Packing composition'),
                            'icon'  => ['fal', 'fa-atom'],
                            'route' => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.composition',
                                'parameters' => [
                                    'organisation' => $orgStock->organisation->slug,
                                    'warehouse'    => $this->warehouse->slug,
                                    'orgStock'     => $orgStock->slug,
                                ]
                            ]
                        ],
                        ...($canRevalue ? [[
                            'type'  => 'button',
                            'style' => 'edit',
                            'key'   => 'revalue',
                            'label' => __('Revalue'),
                            'icon'  => ['fal', 'fa-balance-scale'],
                        ]] : []),
                        ...($canDiscontinue ? [[
                            'type'  => 'button',
                            'style' => 'negative',
                            'key'   => 'discontinue',
                            'label' => __('Discontinue'),
                            'icon'  => ['fal', 'fa-ban'],
                        ]] : [])
                    ],
                    'subNavigation' => $subNavigation
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => $this->getTabsNavigation($artefact)
                ],
                'master'      => (bool) $hasMaster,
                'masterRoute' => $hasMaster ? [
                    'name'       => 'grp.goods.stocks.show',
                    'parameters' => [
                        'stock' => $orgStock->stock->slug
                    ]
                ] : null,
                'reasons'     => [
                    'increase'  => OrgStockMovementReasonEnum::withLabels(OrgStockMovementReasonEnum::increaseReason()),
                    'decrease'  => OrgStockMovementReasonEnum::withLabels(OrgStockMovementReasonEnum::decreaseReason()),
                    'transfer'  => OrgStockMovementReasonEnum::withLabels(OrgStockMovementReasonEnum::transferReason()),
                ],
                'org_stock_id'  => $orgStock->id,
                'revalue'       => $canRevalue ? [
                    'route'         => [
                        'name'       => 'grp.models.org_stock.revalue',
                        'parameters' => ['orgStock' => $orgStock->id],
                        'method'     => 'post',
                    ],
                    'code'          => $orgStock->code,
                    'cost_per_sku'  => (float) $orgStock->sku_value,
                    'quantity'      => (float) $orgStock->quantity_in_locations,
                    'value'         => (float) $orgStock->value_in_locations,
                    'currency_code' => $orgStock->organisation->currency->code,
                ] : null,
                'ephemeral_note' => UpdateOrgStockEphemeralNote::present($orgStock),
                'ephemeral_note_route' => $this->canEdit ? [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.ephemeral_note',
                    'parameters' => [
                        'organisation' => $orgStock->organisation->slug,
                        'warehouse'    => $this->warehouse->slug,
                        'orgStock'     => $orgStock->slug,
                    ],
                    'method'     => 'patch',
                ] : null,
                'can_link_supplier_products'   => $request->user()->authTo("inventory.{$orgStock->organisation_id}.edit"),
                'can_create_supplier_products' => $request->user()->authTo("procurement.{$orgStock->organisation_id}.edit"),
                'can_set_preferred_supplier'   => $request->user()->authTo('goods.edit'),
                'discontinue_preview_route' => $canDiscontinue ? [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.discontinue_preview',
                    'parameters' => [
                        'organisation' => $orgStock->organisation->slug,
                        'warehouse'    => $this->warehouse->slug,
                    ]
                ] : null,
                'discontinue_route' => $canDiscontinue ? [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.discontinue',
                    'parameters' => [
                        'organisation' => $orgStock->organisation->slug,
                        'warehouse'    => $this->warehouse->slug,
                    ],
                    'method'     => 'post',
                ] : null,

                OrgStockTabsEnum::SHOWCASE->value => $this->tab == OrgStockTabsEnum::SHOWCASE->value ?
                    fn () => GetOrgStockShowcase::run($this->warehouse, $orgStock)
                    : Inertia::optional(fn () => GetOrgStockShowcase::run($this->warehouse, $orgStock)),

                OrgStockTabsEnum::SALES_ANALYSIS->value => $this->tab == OrgStockTabsEnum::SALES_ANALYSIS->value ?
                    Inertia::defer(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forOrgStock($orgStock), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners'])), 'sales_analysis')
                    : Inertia::optional(fn () => GetSalesAnalysis::run(SalesAnalysisScope::forOrgStock($orgStock), $request->only(['from', 'to', 'compareFrom', 'compareTo', 'organisations', 'shops', 'partners']))),

                'sales_analysis_teaser' => $this->tab == OrgStockTabsEnum::SHOWCASE->value ?
                    Inertia::defer(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forOrgStock($orgStock)), 'sales_analysis_teaser')
                    : Inertia::optional(fn () => GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forOrgStock($orgStock))),

                OrgStockTabsEnum::TRADE_UNITS->value => $this->tab == OrgStockTabsEnum::TRADE_UNITS->value ?
                    fn () => TradeUnitsResource::collection(IndexTradeUnitsInOrgStock::run($orgStock, OrgStockTabsEnum::TRADE_UNITS->value))
                    : Inertia::optional(fn () => TradeUnitsResource::collection(IndexTradeUnitsInOrgStock::run($orgStock, OrgStockTabsEnum::TRADE_UNITS->value))),

                OrgStockTabsEnum::HISTORY->value => $this->tab == OrgStockTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($orgStock, OrgStockTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($orgStock, OrgStockTabsEnum::HISTORY->value))),

                OrgStockTabsEnum::FEEDBACKS->value => $this->tab == OrgStockTabsEnum::FEEDBACKS->value ?
                    fn () => CustomerClaimLinesInStockResource::collection(IndexCustomerClaimLinesInStock::run($orgStock, OrgStockTabsEnum::FEEDBACKS->value))
                    : Inertia::optional(fn () => CustomerClaimLinesInStockResource::collection(IndexCustomerClaimLinesInStock::run($orgStock, OrgStockTabsEnum::FEEDBACKS->value))),

                OrgStockTabsEnum::PURCHASE_ORDERS->value => $this->tab == OrgStockTabsEnum::PURCHASE_ORDERS->value ?
                    fn () => PurchaseOrdersResource::collection(IndexPurchaseOrders::make()->inOrgStock($this->organisation, $orgStock, $request, OrgStockTabsEnum::PURCHASE_ORDERS->value))
                    : Inertia::optional(fn () => PurchaseOrdersResource::collection(IndexPurchaseOrders::make()->inOrgStock($this->organisation, $orgStock, $request, OrgStockTabsEnum::PURCHASE_ORDERS->value))),

                OrgStockTabsEnum::ARTEFACT_CURRENT_ORDERS->value => $this->artefactTab($artefact, OrgStockTabsEnum::ARTEFACT_CURRENT_ORDERS, fn () => ArtefactBatchesResource::collection(IndexArtefactBatches::run($artefact, OrgStockTabsEnum::ARTEFACT_CURRENT_ORDERS->value, true))),
                OrgStockTabsEnum::ARTEFACT_BATCHES->value => $this->artefactTab($artefact, OrgStockTabsEnum::ARTEFACT_BATCHES, fn () => IndexArtefactBatches::make()->jobsDone($artefact, OrgStockTabsEnum::ARTEFACT_BATCHES->value)),
                OrgStockTabsEnum::ARTEFACT_MANUFACTURE_TASKS->value => $this->artefactTab($artefact, OrgStockTabsEnum::ARTEFACT_MANUFACTURE_TASKS, fn () => GetArtefactManufactureTasks::run($artefact)),
                OrgStockTabsEnum::ARTEFACT_LABELS->value => $this->artefactTab($artefact, OrgStockTabsEnum::ARTEFACT_LABELS, fn () => GetArtefactLabels::run($artefact)),
                OrgStockTabsEnum::ARTEFACT_COMPLIANCE->value => $this->artefactTab($artefact, OrgStockTabsEnum::ARTEFACT_COMPLIANCE, fn () => GetArtefactCompliance::run($artefact)),

                OrgStockTabsEnum::SUPPLIER_PRODUCTS->value => $this->tab == OrgStockTabsEnum::SUPPLIER_PRODUCTS->value ?
                    fn () => OrgStockSupplierProductsResource::collection(IndexOrgStockSupplierProducts::make()->inOrgStock($this->organisation, $orgStock, $request, OrgStockTabsEnum::SUPPLIER_PRODUCTS->value))
                    : Inertia::optional(fn () => OrgStockSupplierProductsResource::collection(IndexOrgStockSupplierProducts::make()->inOrgStock($this->organisation, $orgStock, $request, OrgStockTabsEnum::SUPPLIER_PRODUCTS->value)))
            ]
        );

        $tableStructure = $this->tableStructure($orgStock, $artefact);

        return $tableStructure ? $inertiaResponse->table($tableStructure) : $inertiaResponse;
    }

    /**
     * Only the open tab's table is built (the other six were 22 KB on every load); a tab change asks
     * for `queryBuilderProps` along with the tab.
     */
    private function tableStructure(OrgStock $orgStock, ?Artefact $artefact): ?Closure
    {
        return match (OrgStockTabsEnum::tryFrom((string) $this->tab)) {
            OrgStockTabsEnum::TRADE_UNITS             => IndexTradeUnitsInOrgStock::make()->tableStructure(prefix: OrgStockTabsEnum::TRADE_UNITS->value),
            OrgStockTabsEnum::HISTORY                 => IndexHistory::make()->tableStructure(prefix: OrgStockTabsEnum::HISTORY->value, model: $orgStock),
            OrgStockTabsEnum::FEEDBACKS               => IndexCustomerClaimLinesInStock::make()->tableStructure(prefix: OrgStockTabsEnum::FEEDBACKS->value),
            OrgStockTabsEnum::PURCHASE_ORDERS         => IndexPurchaseOrders::make()->tableStructure(parent: $orgStock, prefix: OrgStockTabsEnum::PURCHASE_ORDERS->value),
            OrgStockTabsEnum::SUPPLIER_PRODUCTS       => IndexOrgStockSupplierProducts::make()->tableStructure(prefix: OrgStockTabsEnum::SUPPLIER_PRODUCTS->value),
            OrgStockTabsEnum::ARTEFACT_CURRENT_ORDERS => IndexArtefactBatches::make()->tableStructure(prefix: OrgStockTabsEnum::ARTEFACT_CURRENT_ORDERS->value, open: true),
            OrgStockTabsEnum::ARTEFACT_BATCHES        => IndexArtefactBatches::make()->tableStructure(artefact: $artefact, prefix: OrgStockTabsEnum::ARTEFACT_BATCHES->value),
            default                                   => null,
        };
    }

    private function artefactTab(?Artefact $artefact, OrgStockTabsEnum $tab, Closure $data): mixed
    {
        if (!$artefact) {
            return null;
        }

        return $this->tab == $tab->value ? $data : Inertia::optional($data);
    }

    private function getTabsNavigation(?Artefact $artefact): array
    {
        if (!$artefact) {
            return OrgStockTabsEnum::navigationExcept(OrgStockTabsEnum::artefactTabs());
        }

        $navigation = OrgStockTabsEnum::navigation();

        foreach (ShowArtefact::make()->getTabNumbers($artefact) as $tab => $number) {
            $navigation['artefact_'.$tab]['number'] = $number;
        }

        return $navigation;
    }


    public function jsonResponse(OrgStock $orgStock): OrgStockResource
    {
        return new OrgStockResource($orgStock);
    }

    public function getBreadcrumbs(OrgStock $orgStock, string $routeName, array $routeParameters, $suffix = null): array
    {
        $headCrumb = function (OrgStock $orgStock, array $routeParameters, $suffix) {
            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('SKOs')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $orgStock->code,
                        ],
                    ],
                    'suffix'         => $suffix,

                ],
            ];
        };


        return match ($routeName) {
            'grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.show' =>
            array_merge(
                (new ShowOrgStockFamily())->getBreadcrumbs(
                    Arr::except($routeParameters, ['orgStock'])
                ),
                $headCrumb(
                    $orgStock,
                    [
                        'index' => [
                            'name'       => preg_replace('/\.show$/', '.index', $routeName),
                            'parameters' => Arr::except($routeParameters, ['orgStock'])
                        ],
                        'model' => [
                            'name'       => $routeName,
                            'parameters' => $routeParameters

                        ]
                    ],
                    $suffix
                )
            ),


            'grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.show',
            'grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show',
            'grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.active_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.in_process_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.discontinuing_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.discontinued_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.abnormality_org_stocks.edit' =>
            array_merge(
                (new ShowInventoryDashboard())->getBreadcrumbs($routeParameters),
                $headCrumb(
                    $orgStock,
                    [
                        'index' => [
                            'name'       => preg_replace('/\.show$/', '.index', $routeName),
                            'parameters' => Arr::except($routeParameters, ['orgStock'])
                        ],
                        'model' => [
                            'name'       => $routeName,
                            'parameters' => $routeParameters

                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.warehouses.show.inventory.org_stock_families.show.stocks.show' =>
            array_merge(
                (new ShowStockFamily())->getBreadcrumbs($routeParameters['stockFamily']),
                $headCrumb(
                    $orgStock,
                    [
                        'index' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.index',
                            'parameters' => [
                                $routeParameters['orgStockFamily']->slug
                            ]
                        ],
                        'model' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.show.stocks.show',
                            'parameters' => [
                                $routeParameters['orgStockFamily']->slug,
                                $routeParameters['orgStock']->slug
                            ]
                        ]
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

}
