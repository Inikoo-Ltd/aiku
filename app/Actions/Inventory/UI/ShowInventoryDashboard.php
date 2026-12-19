<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 28 May 2024 16:54:45 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\UI;

use App\Models\SysAdmin\User;
use App\Actions\Inventory\Location\UI\IndexLocations;
use App\Actions\Inventory\PalletMovement\GetPalletTypes;
use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Actions\Dispatching\ProductionMaterials\IndexProductionMaterialRequestItems;
use App\Actions\Inventory\OrgStock\UI\IndexStockValueFindings;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Actions\Traits\Dashboards\WithLatestStockHistory;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use App\Stubs\Migrations\HasInventoryStats;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowInventoryDashboard extends OrgAction
{
    use HasInventoryStats;
    use WithInventoryAuthorisation;
    use WithLatestStockHistory;


    public function asController(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): ActionRequest
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $request;
    }

    public function htmlResponse(ActionRequest $request): Response
    {
        $routeParameters = $request->route()->originalParameters();


        return Inertia::render(
            'Org/Inventory/InventoryDashboard',
            [
                'breadcrumbs'  => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'        => __('Inventory'),
                'pageHead'     => [
                    'title'     => __('Inventory'),
                    'model'     => __('Warehouse'),
                    'icon'      => [
                        'icon' => 'fal fa-pallet-alt'
                    ],
                    'iconRight' => [
                        'icon'  => ['fal', 'fa-chart-network'],
                        'title' => __('Inventory')
                    ],
                    'actions'   => [
                        [
                            'type'  => 'button',
                            'style' => 'tertiary',
                            'icon'  => 'fal fa-barcode-read',
                            'label' => __('Manage barcodes'),
                            'route' => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stocks.barcode_scanner',
                                'parameters' => $routeParameters
                            ],
                        ],
                    ],
                ],
                'flatTreeMaps' => [
                    [
                        [
                            'name'  => __('SKOs Families'),
                            'icon'  => ['fal', 'fa-boxes-alt'],
                            'route' => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.index',
                                'parameters' => $routeParameters
                            ],
                            'index' => [
                                'number' => $this->organisation->inventoryStats->number_current_org_stock_families
                            ]

                        ],
                        [
                            'name'        => 'SKOs',
                            'icon'        => ['fal', 'fa-box'],
                            'description' => __('current'),
                            'route'       => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.index',
                                'parameters' => $routeParameters
                            ],
                            'index'       => [
                                'number' => $this->organisation->inventoryStats->number_current_org_stocks
                            ],
                            'sub_data'    => $this->getDashboardStats()['stock']['cases']
                        ]
                    ]
                ],
                'actionGauges' => $this->getActionGauges($routeParameters),
                'statsBox' => [
                    [
                        'label' => __('Replenishments'),
                        'route' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stocks.replenishments.index',
                            'parameters' => $routeParameters
                        ],
                        'icon'  => 'fas fa-dolly-flatbed-empty',
                        'backgroundColor' => '#0ea5e911',
                        'color'           => '#0284c7ff',
                        'value' => $this->warehouse->stats->number_org_stocks_replenishments_wholesale,
                        'metaRight' => [
                            'tooltip' => __('Dropshipping replenishments'),
                            'icon'    => ['icon' => 'fas fa-shopping-basket', 'class' => 'mr-1'],
                            'count'   => $this->warehouse->stats->number_org_stocks_replenishments_dropshipping,
                            'route'   => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stocks.replenishments.dropshipping',
                                'parameters' => $routeParameters
                            ],
                        ],
                    ],
                    [
                        'label' => __('Low Stock Audits'),
                        'route' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stocks.low_stock_audits.index',
                            'parameters' => $routeParameters
                        ],
                        'icon'  => 'fal fa-clipboard-list-check',
                        'backgroundColor' => '#f59e0b11',
                        'color'           => '#d97706ff',
                        'value' => $this->warehouse->stats->number_org_stocks_low_stock_audits,
                        'editable' => [
                            'label'    => __('Threshold'),
                            'icon'     => 'fal fa-less-than-equal',
                            'field'    => 'low_stock_threshold',
                            'value'    => $this->warehouse->getLowStockThreshold(),
                            'title'    => __('Low stock threshold'),
                            'tooltip'  => __('SKOs with total stock in all locations below this threshold'),
                            'readonly' => !$this->canEdit,
                            'route'    => [
                                'name'       => 'grp.models.warehouse.low_stock_threshold.update',
                                'parameters' => ['warehouse' => $this->warehouse->id]
                            ],
                        ],
                    ],
                    [
                        'key'             => 'below_minimum_stock',
                        'label'           => __('Below Minimum Stock'),
                        'route'           => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stocks.below_minimum_stock.index',
                            'parameters' => $routeParameters
                        ],
                        'icon'            => 'fal fa-arrow-to-bottom',
                        'backgroundColor' => '#e11d4811',
                        'color'           => '#be123cff',
                        'value'           => $this->warehouse->stats->number_org_stocks_below_minimum_stock,
                        'metaRight'       => [
                            'tooltip' => __('Set minimum stock levels'),
                            'icon'    => ['icon' => 'fal fa-sliders-h', 'class' => 'mr-1'],
                            'count'   => self::numberOrgStocksWithMinimumStock($this->organisation),
                            'route'   => [
                                'name'       => 'grp.org.warehouses.show.inventory.org_stocks.below_minimum_stock.levels',
                                'parameters' => $routeParameters
                            ],
                        ],
                    ],
                ],
                'additionalStatBox' => [
                    [
                        'label' => __('Pallet ledger'),
                        'route' => [
                            'name'       => 'grp.org.warehouses.show.inventory.pallet_ledger',
                            'parameters' => $routeParameters
                        ],
                        'icon'  => 'fal fa-pallet',
                        'value' => (int) round((float) GetPalletTypes::run($this->organisation)->sum('quantity_in_locations')),
                    ],
                    [
                        'label' => __('Suspicious stock values'),
                        'route' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stocks.suspicious_values.index',
                            'parameters' => $routeParameters
                        ],
                        'icon'  => 'fal fa-search-dollar',
                        'value' => IndexStockValueFindings::numberOpen($this->organisation),
                    ],
                    [
                        'label' => __('Negative Stocks'),
                        'route' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stocks.negative_stocks.index',
                            'parameters' => $routeParameters
                        ],
                        'icon'  => 'fal fa-exclamation-triangle',
                        'value' => self::numberNegativeStocks($this->warehouse),
                    ],
                    [
                        'label' => __('Wrong Weights'),
                        'route' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stocks.wrong_weights.index',
                            'parameters' => $routeParameters
                        ],
                        'icon'  => 'fal fa-weight-hanging',
                        'value' => self::numberWrongWeights($this->organisation),
                    ],
                    [
                        'label' => __('SKOs Without Product'),
                        'route' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stocks.orphan-product.current',
                            'parameters' => $routeParameters
                        ],
                        'icon'  => 'fal fa-box',
                        'value' => $this->warehouse->stats->number_org_stocks_without_products,
                    ],
                ],
                // 'dashboardStats' => $this->getDashboardStats(),
                'dashboard'          => $this->getDashboard(),
                'stockHistoryToday'  => $this->getOrganisationStockHistoryData($this->organisation, $routeParameters),

            ]
        );
    }

    /**
     * The daily to-do counts, laid out like the old Aurora warehouse gauges so warehouse staff spot what needs doing first.
     *
     * @return array<int, array{key: string, label: string, hint: string, value: int, percentage: float, total: int, color: string, route: array{name: string, parameters: array}, secondary?: array}>
     */
    public function getActionGauges(array $routeParameters): array
    {
        $stats           = $this->warehouse->stats;
        $numberOrgStocks = $this->organisation->inventoryStats->number_current_org_stocks;
        $percentageOf    = fn (int $count): float => $numberOrgStocks ? round($count / $numberOrgStocks * 100, 1) : 0;

        return array_values(array_filter([
            [
                'key'        => 'urgent_audit',
                'label'      => __('Urgent audit'),
                'hint'       => __('SKOs with :threshold or fewer left in all locations. Count them to confirm the stock.', ['threshold' => $this->warehouse->getLowStockThreshold()]),
                'value'      => $stats->number_org_stocks_low_stock_audits,
                'percentage' => $percentageOf($stats->number_org_stocks_low_stock_audits),
                'total'      => $numberOrgStocks,
                'color'      => '#d97706',
                'route'      => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.low_stock_audits.index',
                    'parameters' => $routeParameters
                ],
            ],
            $this->getFulfilmentPickingReplenishGauge($routeParameters),
            [
                'key'        => 'to_replenish',
                'label'      => __('To replenish'),
                'hint'       => __('Picking locations below their minimum while other locations still hold stock. Move stock into them.'),
                'value'      => $stats->number_org_stocks_replenishments_wholesale,
                'percentage' => $percentageOf($stats->number_org_stocks_replenishments_wholesale),
                'total'      => $numberOrgStocks,
                'color'      => '#e11d48',
                'route'      => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.replenishments.index',
                    'parameters' => $routeParameters
                ],
                'secondary'  => [
                    'tooltip' => __('Dropshipping replenishments'),
                    'icon'    => 'fas fa-shopping-basket',
                    'value'   => $stats->number_org_stocks_replenishments_dropshipping,
                    'route'   => [
                        'name'       => 'grp.org.warehouses.show.inventory.org_stocks.replenishments.dropshipping',
                        'parameters' => $routeParameters
                    ],
                ],
            ],
            $this->getProductionMaterialsGauge($routeParameters),
            $this->getWarehouseTasksGauge($routeParameters),
            $this->getPhoneSyncIssuesGauge($routeParameters),
        ]));
    }

    /**
     * Fulfilment picking locations to fill from the pallets kept elsewhere, shown only where the warehouse has
     * fulfilment picking locations. The ring is the share of the picking locations holding pallets.
     *
     * @return array<string, mixed>|null
     */
    public function getFulfilmentPickingReplenishGauge(array $routeParameters): ?array
    {
        if (!$this->warehouse->locations()->where('is_fulfilment_picking', true)->exists()) {
            return null;
        }

        $toReplenish = DB::query()->fromSub(IndexLocations::fulfilmentPickingLocationsToReplenish($this->warehouse), 'to_replenish')->distinct()->count('location_id');
        $inUse       = $this->warehouse->locations()
            ->where('is_fulfilment_picking', true)
            ->whereHas('pallets', fn ($query) => $query->where('state', PalletStateEnum::STORING))
            ->count();

        return [
            'key'          => 'fulfilment_to_replenish',
            'label'        => __('Fulfilment to replenish'),
            'hint'         => __('Fulfilment picking locations where a customer item has run out while pallets in other locations still hold it. Bring it from there.'),
            'value'        => $toReplenish,
            'percentage'   => $inUse ? round($toReplenish / $inUse * 100, 1) : 0,
            'total'        => $inUse,
            'ring_tooltip' => __(':value of :total fulfilment picking locations with pallets', ['value' => $toReplenish, 'total' => $inUse]),
            'color'        => '#e11d48',
            'route'        => ['name' => 'grp.org.warehouses.show.infrastructure.locations.fulfilment_to_replenish', 'parameters' => $routeParameters],
        ];
    }

    /**
     * What the staff app did offline here that could not be recorded as done, for the stock supervisors who may
     * resolve it. The ring is the share still needing someone out of those plus those done in the last 30 days.
     *
     * @return array<string, mixed>|null
     */
    public function getPhoneSyncIssuesGauge(array $routeParameters): ?array
    {
        $user = request()->user();
        if (!$user instanceof User || !IndexWarehousePhoneSyncIssues::canView($user, $this->warehouse)) {
            return null;
        }

        $summary = IndexWarehousePhoneSyncIssues::summary($this->warehouse);
        $total   = $summary['open'] + $summary['closed_last_30_days'];

        return [
            'key'          => 'phone_sync_issues',
            'label'        => __('Phone sync issues'),
            'hint'         => __('Actions done on a phone without a connection that could not be recorded exactly as done. Each needs a check.'),
            'value'        => $summary['open'],
            'percentage'   => $total ? round($summary['open'] / $total * 100, 1) : 0,
            'total'        => $total,
            'ring_tooltip' => __(':open need someone. :done done in the last 30 days', ['open' => $summary['open'], 'done' => $summary['closed_last_30_days']]),
            'color'        => '#d97706',
            'route'        => ['name' => 'grp.org.warehouses.show.inventory.phone_sync_issues.index', 'parameters' => $routeParameters],
        ];
    }

    /**
     * Materials the factory asked for and the warehouse has still to bring, shown only where a
     * production has its factory location in this warehouse. The ring is the share of today's
     * lines still open, so it empties as they are brought.
     *
     * @return array<string, mixed>|null
     */
    public function getProductionMaterialsGauge(array $routeParameters): ?array
    {
        $hasFactory = $this->organisation->productions()->whereRelation('factoryLocation', 'warehouse_id', $this->warehouse->id)->exists();
        if (!$hasFactory) {
            return null;
        }

        $pending   = IndexProductionMaterialRequestItems::pendingItems($this->warehouse)->toBase()
            ->selectRaw('count(*) as open, count(*) filter (where production_material_request_items.is_urgent) as urgent')
            ->first();
        $open      = (int) $pending->open;
        $urgent    = (int) $pending->urgent;
        $doneToday = IndexProductionMaterialRequestItems::doneItems($this->warehouse)
            ->where(fn ($query) => $query
                ->where('production_material_request_items.delivered_at', '>=', today())
                ->orWhere('production_material_request_items.short_at', '>=', today()))
            ->count();
        $total     = $open + $doneToday;

        return [
            'key'          => 'production_materials',
            'label'        => __('For production'),
            'hint'         => __('Materials the factory asked for. Take them to the drop point and mark them delivered.'),
            'value'        => $open,
            'percentage'   => $total ? round($open / $total * 100, 1) : 0,
            'total'        => $total,
            'ring_tooltip' => __(':open still to bring, :done done today', ['open' => $open, 'done' => $doneToday]),
            'color'        => '#0d9488',
            'route'        => [
                'name'       => 'grp.org.warehouses.show.inventory.production_materials.index',
                'parameters' => $routeParameters
            ],
            'secondary'    => $urgent ? [
                'tooltip' => __('Urgent'),
                'icon'    => 'fas fa-bolt',
                'value'   => $urgent,
                'route'   => [
                    'name'       => 'grp.org.warehouses.show.inventory.production_materials.index',
                    'parameters' => $routeParameters
                ],
            ] : null,
        ];
    }

    /**
     * Tasks asked of the warehouse about its locations and SKOs, kept in sight with the age of
     * the oldest so nobody can say they were never asked (HELP-4868). The ring is the share
     * still waiting out of those waiting plus those done in the last 30 days.
     *
     * @return array<string, mixed>
     */
    public function getWarehouseTasksGauge(array $routeParameters): array
    {
        $summary = IndexWarehouseStaffTasks::openSummary($this->warehouse);
        $total   = $summary['open'] + $summary['done_last_30_days'];
        $route   = ['name' => 'grp.org.warehouses.show.inventory.staff_tasks.index', 'parameters' => $routeParameters];

        return [
            'key'          => 'warehouse_tasks',
            'label'        => __('Important tasks'),
            'hint'         => __('Things the warehouse was asked to do, like counting a location. They stay here until someone does them.'),
            'value'        => $summary['open'],
            'percentage'   => $total ? round($summary['open'] / $total * 100, 1) : 0,
            'total'        => $total,
            'ring_tooltip' => $summary['open']
                ? __(':open waiting, the oldest for :days days. :done done in the last 30 days', ['open' => $summary['open'], 'days' => $summary['oldest_days'], 'done' => $summary['done_last_30_days']])
                : __('Nothing waiting. :done done in the last 30 days', ['done' => $summary['done_last_30_days']]),
            'color'        => '#ea580c',
            'route'        => $route,
            'secondary'    => $summary['overdue'] ? [
                'tooltip' => __('Past their due date'),
                'icon'    => 'fas fa-clock',
                'value'   => $summary['overdue'],
                'route'   => $route,
            ] : null,
        ];
    }

    public function getDashboard(): array
    {
        $dashboard = [];
        foreach ($this->organisation->warehouses as $warehouse) {
            $utilization = (self::locationUtilisation($warehouse) ?? 0) * 100;
            $dashboard['columns'][] = [
                'widgets' => [
                    [
                        'label' => __($warehouse->name),
                        'type'  => 'stat_progress_card',
                        'data'  => [
                            'stockValue'  => $warehouse->stats->stock_value,
                            'utilization' => $utilization
                        ]
                    ]
                ]
            ];
        }

        return $dashboard;
    }

    public static function numberOrgStocksWithMinimumStock(Organisation $organisation): int
    {
        return OrgStock::where('organisation_id', $organisation->id)->where('state', OrgStockStateEnum::ACTIVE)->whereNotNull('minimum_stock')->count();
    }

    public static function numberNegativeStocks(Warehouse $warehouse): int
    {
        return LocationOrgStock::where('warehouse_id', $warehouse->id)->where('quantity', '<', 0)->count();
    }

    public static function numberWrongWeights(Organisation $organisation): int
    {
        return OrgStock::where('organisation_id', $organisation->id)->where('has_wrong_weight', true)->count();
    }

    public static function locationUtilisation(Warehouse $warehouse): int|float|null
    {
        $stats = $warehouse->stats;

        if (!$stats?->number_locations) {
            return null;
        }

        return ($stats->number_locations - $stats->number_empty_locations) / $stats->number_locations;
    }

    public function getDashboardStats(): array
    {
        $stats = [];

        $stats['stock'] = [
            'label' => __('Stocks'),
            'count' => $this->organisation->inventoryStats->number_current_org_stocks
        ];

        foreach (OrgStockStateEnum::cases() as $case) {
            $count = OrgStockStateEnum::count($this->organisation)[$case->value];

            if ($case == OrgStockStateEnum::SUSPENDED && $count == 0) {
                continue;
            }


            $stats['stock']['cases'][] = [
                'value' => $case->value,
                'icon'  => OrgStockStateEnum::stateIcon()[$case->value],
                'count' => $count,
                'label' => OrgStockStateEnum::labels()[$case->value],
                'route' => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.index',
                    'parameters' => [
                        'organisation' => $this->organisation->slug,
                        'warehouse'    => request()->route()->originalParameters()['warehouse'],
                        'elements[state]'        => $case->value
                    ]
                ]
            ];
        }

        return $stats;
    }


    public function getBreadcrumbs(array $routeParameters): array
    {
        return
            array_merge(
                ShowGroupDashboard::make()->getBreadcrumbs(),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'grp.org.warehouses.show.inventory.dashboard',
                                'parameters' => $routeParameters
                            ],
                            'label' => __('Inventory'),
                        ]
                    ]
                ]
            );
    }
}
