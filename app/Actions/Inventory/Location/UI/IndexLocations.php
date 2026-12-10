<?php

/*
 * Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
 * Created: Wed, 15 Mar 2023 11:34:32 Central European Standard Time, Malaga, Spain
 * Copyright (c) 2023, Inikoo LTD
 */

namespace App\Actions\Inventory\Location\UI;

use App\Actions\Inventory\Warehouse\UI\ShowWarehouse;
use App\Actions\Inventory\WarehouseArea\UI\ShowWarehouseArea;
use App\Actions\OrgAction;
use App\Actions\Overview\ShowGroupOverviewHub;
use App\Actions\Traits\Authorisations\Inventory\WithWarehouseAuthorisation;
use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Enums\UI\Inventory\WarehouseAreaTabsEnum;
use App\Enums\UI\Inventory\WarehouseTabsEnum;
use App\Http\Resources\Inventory\LocationsResource;
use App\InertiaTable\InertiaTable;
use App\Models\Inventory\Location;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\Inventory\WarehouseArea;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use UnexpectedValueException;

class IndexLocations extends OrgAction
{
    use WithWarehouseAuthorisation;

    private Group|Warehouse|WarehouseArea|Organisation $parent;
    private OrgStock|null $orgStock = null;
    private string $mode = 'exclude';
    private ?string $emptyStockFilter = null;

    public function inGroup(ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = group();
        $this->initialisationFromGroup(group(), $request)->withTab(WarehouseAreaTabsEnum::values());

        return $this->handle($this->parent);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouse(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $warehouse;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(WarehouseTabsEnum::values());

        return $this->handle(parent: $warehouse);
    }

    public function asController(Organisation $organisation, Warehouse $warehouse, WarehouseArea $warehouseArea, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $warehouseArea;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(WarehouseAreaTabsEnum::values());

        return $this->handle(parent: $warehouseArea);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouseAllEmpty(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent           = $warehouse;
        $this->emptyStockFilter = 'all_empty';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(WarehouseTabsEnum::values());

        return $this->handle(parent: $warehouse);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehousePartialEmpty(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent           = $warehouse;
        $this->emptyStockFilter = 'partial_empty';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(WarehouseTabsEnum::values());

        return $this->handle(parent: $warehouse);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouseFulfilmentToReplenish(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent           = $warehouse;
        $this->emptyStockFilter = 'fulfilment_to_replenish';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(WarehouseTabsEnum::values());

        return $this->handle(parent: $warehouse);
    }

    /**
     * Fulfilment picking locations where a stored item is down to nothing while a pallet in a location that
     * is not for fulfilment picking still holds it, so it can be brought from there.
     */
    public static function fulfilmentPickingLocationsToReplenish(Warehouse $warehouse): Builder
    {
        return DB::table('pallets')
            ->join('locations', 'locations.id', '=', 'pallets.location_id')
            ->join('pallet_stored_items', 'pallet_stored_items.pallet_id', '=', 'pallets.id')
            ->where('locations.warehouse_id', $warehouse->id)
            ->where('locations.is_fulfilment_picking', true)
            ->where('pallets.state', PalletStateEnum::STORING)
            ->whereExists(fn (Builder $query) => $query
                ->from('pallet_stored_items as bulk_items')
                ->join('pallets as bulk_pallets', 'bulk_pallets.id', '=', 'bulk_items.pallet_id')
                ->join('locations as bulk_locations', 'bulk_locations.id', '=', 'bulk_pallets.location_id')
                ->whereColumn('bulk_items.stored_item_id', 'pallet_stored_items.stored_item_id')
                ->where('bulk_items.quantity', '>', 0)
                ->where('bulk_pallets.state', PalletStateEnum::STORING)
                ->where('bulk_locations.warehouse_id', $warehouse->id)
                ->where('bulk_locations.is_fulfilment_picking', false))
            ->groupBy('pallets.location_id', 'pallet_stored_items.stored_item_id')
            ->havingRaw('sum(pallet_stored_items.quantity) <= 0')
            ->select('pallets.location_id');
    }

    public function excludeOrgStockLocs(Organisation $organisation, Warehouse $warehouse, OrgStock $orgStock, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $warehouse;
        $this->orgStock = $orgStock;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(WarehouseAreaTabsEnum::values());

        return $this->handle(parent: $warehouse);
    }

    public function onlyOrgStockLocs(Organisation $organisation, Warehouse $warehouse, OrgStock $orgStock, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $warehouse;
        $this->orgStock = $orgStock;
        $this->mode = 'only';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(WarehouseAreaTabsEnum::values());

        return $this->handle(parent: $warehouse);
    }

    public function handle(Group|Warehouse|WarehouseArea|Organisation $parent, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('locations.code', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(Location::class);

        if ($parent instanceof Group) {
            $queryBuilder->where('locations.group_id', $parent->id);
        } elseif ($parent instanceof Organisation) {
            $queryBuilder->where('locations.organisation_id', $parent->id);
        } elseif ($parent instanceof WarehouseArea) {
            $queryBuilder->where('locations.warehouse_area_id', $parent->id);
        } else {
            $queryBuilder->where('locations.warehouse_id', $parent->id);
        }

        return $queryBuilder
            ->defaultSort('locations.code')
            ->select(
                [
                    'locations.id',
                    'locations.code',
                    'locations.slug',
                    'locations.stock_value',
                    'locations.stock_commercial_value',
                    'locations.allow_stocks',
                    'locations.allow_fulfilment',
                    'locations.allow_dropshipping',
                    'locations.has_stock_slots',
                    'locations.has_fulfilment',
                    'locations.has_dropshipping_slots',
                    'locations.max_weight',
                    'locations.max_volume',
                    'warehouses.slug as warehouse_slug',
                    'warehouse_areas.slug as warehouse_area_slug',
                    'warehouse_area_id',
                    'number_org_stock_slots',
                    'number_empty_stock_slots',
                    'organisations.slug as organisation_slug',
                    'organisations.name as organisation_name'
                ]
            )
            ->leftJoin('organisations', 'locations.organisation_id', 'organisations.id')
            ->leftJoin('location_stats', 'location_stats.location_id', 'locations.id')
            ->leftJoin('warehouses', 'locations.warehouse_id', 'warehouses.id')
            ->leftJoin('warehouse_areas', 'locations.warehouse_area_id', 'warehouse_areas.id')
            ->when($this->orgStock, function ($q) {
                if ($this->mode == 'exclude') {
                    $q->whereNotIn('locations.code', $this->orgStock->locations->pluck('code'));
                } elseif ($this->mode == 'only') {
                    $q->whereIn('locations.code', $this->orgStock->locations->pluck('code'));
                }
            })
            ->when($this->emptyStockFilter == 'all_empty', function ($q) {
                $q->where('location_stats.number_org_stock_slots', '>', 0)
                    ->whereColumn('location_stats.number_empty_stock_slots', '>=', 'location_stats.number_org_stock_slots');
            })
            ->when($this->emptyStockFilter == 'partial_empty', function ($q) {
                $q->where('location_stats.number_empty_stock_slots', '>', 0)
                    ->whereColumn('location_stats.number_empty_stock_slots', '<', 'location_stats.number_org_stock_slots');
            })
            ->when($this->emptyStockFilter == 'fulfilment_to_replenish' && $parent instanceof Warehouse, function ($q) use ($parent) {
                $q->whereIn('locations.id', self::fulfilmentPickingLocationsToReplenish($parent));
            })
            ->allowedSorts(['code', 'organisation_name', 'max_weight', 'max_volume', 'number_org_stock_slots', 'number_empty_stock_slots'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }


    public function tableStructure(Group|Warehouse|WarehouseArea|Organisation $parent, ?array $modelOperations = null, $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($parent, $modelOperations, $prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }
            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('location'),__('locations')])
                ->withModelOperations($modelOperations)
                ->withEmptyState(
                    match (class_basename($parent)) {
                        'Warehouse' => [
                            'title'       => __("No locations found"),
                            'description' => $this->canEdit ? __('Get started by creating a new location. ✨')
                                : null,
                            'count'       => $parent->stats->number_locations,
                        ],
                        'WarehouseArea' => [
                            'title'       => __("No locations found"),
                            'description' => $this->canEdit ? __('Get started by creating a new location. ✨')
                                : null,
                            'count'       => $parent->stats->number_locations,
                            'action'      => $this->canEdit ? [
                                'type'    => 'button',
                                'style'   => 'create',
                                'tooltip' => __('New location'),
                                'label'   => __('location'),
                                'route'   => [
                                    'name'       => 'grp.org.warehouses.show.infrastructure.warehouse_areas.show.locations.create',
                                    'parameters' => [
                                        'organisation'  => $parent->organisation->slug,
                                        'warehouse'     => $parent->warehouse->slug,
                                        'warehouseArea' => $parent->slug
                                    ]
                                ]
                            ] : null
                        ],
                        default => null
                    }
                )
                ->column(key: 'scope', label: __('scope'), canBeHidden: false, type: 'icon')
                ->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true);
            if ($parent instanceof Group) {
                $table->column(key: 'organisation_name', label: __('organisation'), canBeHidden: false, sortable: true, searchable: true);
            }
            $table->column(key: 'max_weight', label: __('Weight'), canBeHidden: false, sortable: true, align: 'right');
            $table->column(key: 'max_volume', label: __("CBM (Cubic meter)"), canBeHidden: false, sortable: true, align: 'right');
            $table->column(key: 'number_org_stock_slots', label: __("Slots"), canBeHidden: false, sortable: true, align: 'right');
            $table->column(key: 'number_empty_stock_slots', label: __("Empty slots"), canBeHidden: false, sortable: true, align: 'right');


            //   $table->column(key: 'stock_value', label: __('Stock value'), canBeHidden: false, align: 'right');
            $table->defaultSort('code');
        };
    }


    public function jsonResponse(LengthAwarePaginator $locations): AnonymousResourceCollection
    {
        return LocationsResource::collection($locations);
    }


    /**
     * @throws \Exception
     */
    public function htmlResponse(LengthAwarePaginator $locations, ActionRequest $request): Response
    {
        $scope     = $this->parent;
        $container = null;
        $export    = [];
        $columns   = collect([
            'code',
            'status',
            'stock_value',
            'stock_commercial_value',
            'max_weight',
            'max_volume',
            'barcode'
        ])->map(fn ($col) => [
            'label' => __(str_replace('_', ' ', ucfirst($col))),
            'value' => $col
        ])->toArray();

        $label = Str::possessive($scope->code ?? '');


        if (class_basename($scope) == 'Warehouse') {
            $container = [
                'icon'    => ['fal', 'fa-warehouse'],
                'tooltip' => __('Warehouse'),
                'label'   => $label
            ];
            $export    = [
                'route'   => [
                    'name'       => 'grp.org.warehouses.locations.download',
                    'parameters' => [
                        'organisation' => $scope->organisation->slug,
                        'warehouse'    => $scope->slug
                    ],
                    'method'     => 'get'
                ],
                'columns' => $columns
            ];
        } elseif (class_basename($scope) == 'WarehouseArea') {
            $container = [
                'icon'    => ['fal', 'fa-map-signs'],
                'tooltip' => __('Warehouse Area'),
                'label'   => $label
            ];
        }

        $icon = [
            'icon'  => ['fal', 'fa-inventory'],
            'title' => __('Locations')
        ];

        if ($scope instanceof Group) {
            $icon = [
                'icon'  => ['fal', 'fa-location-arrow'],
                'title' => __('Locations')
            ];
        }

        $title = match ($this->emptyStockFilter) {
            'all_empty'     => __('Empty locations'),
            'partial_empty' => __('Partially empty locations'),
            'fulfilment_to_replenish' => __('Fulfilment picking locations to replenish'),
            default         => __('Locations')
        };

        $subNavigation = $scope instanceof Warehouse ? $this->getLocationsSubNavigation($scope) : null;

        return Inertia::render(
            'Org/Warehouse/Locations',
            [
                'breadcrumbs'      => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'            => $title,
                'pageHead'         => [
                    'title'         => $title,
                    'container'     => $container,
                    'icon'          => $icon,
                    'subNavigation' => $subNavigation,
                    'actions'       => $this->getActions($request)
                ],
                'upload_locations' => [
                    'title'               => [
                        'label'       => __('Upload locations'),
                        'information' => __('The list of column file:')
                    ],
                    'progressDescription' => __('Importing locations'),
                    'preview_template'    => [
                        'header' => ['code', 'max weight', 'max volume'],
                        'rows'   => [
                            [
                                'code'       => 'CD',
                                'max_weight' => 10,
                                'max_volume' => 20,
                            ],
                        ]
                    ],
                    'upload_spreadsheet'  => [
                        'event'           => 'action-progress',
                        'channel'         => 'grp.personal.'.$this->organisation->id,
                        'required_fields' => ['code', 'max_weight', 'max_volume'],
                        'template'        => [
                            'label' => 'Download template (.xlsx)',
                        ],
                        'route'           => [
                            'upload' => match ($this->parent::class) {
                                Warehouse::class => [
                                    'name'       => 'grp.models.warehouse.location.upload',
                                    'parameters' => [
                                        $this->parent->id
                                    ]
                                ],
                                WarehouseArea::class => [
                                    'name'       => 'grp.models.warehouse_area.location.upload',
                                    'parameters' => [
                                        $this->parent->id
                                    ]
                                ],
                                default => throw new UnexpectedValueException('Unexpected match value')
                            }
                        ],
                    ]
                ],
                'export'           => $export,
                'bulk_delete_route' => $scope instanceof Warehouse && $request->user()->authTo([
                    'supervisor-locations.'.$scope->id,
                    'org-supervisor.'.$scope->organisation_id
                ]) ? [
                    'name'       => 'grp.models.warehouse.locations.bulk_delete',
                    'parameters' => ['warehouse' => $scope->id],
                    'method'     => 'delete'
                ] : null,
                'data'             => LocationsResource::collection($locations),

            ]
        )->table($this->tableStructure($this->parent));
    }

    protected function getActions(ActionRequest $request): array
    {
        return [
            $this->canEdit
            && (
                $request->route()->getName() == 'grp.org.warehouses.show.infrastructure.locations.index' || $request->route()->getName() == 'grp.org.warehouses.show.infrastructure.warehouse_areas.show.locations.index'
            )
                ? [
                'type'   => 'buttonGroup',
                'key'    => 'upload-add',
                'button' => [
                    [
                        'type'  => 'button',
                        'style' => 'primary',
                        'icon'  => ['fal', 'fa-upload'],
                        'label' => 'upload',
                        'route' => match ($this->parent::class) {
                            Warehouse::class => [
                                'name'       => 'grp.models.warehouse.location.upload',
                                'parameters' => [
                                    $this->parent->id
                                ]
                            ],
                            WarehouseArea::class => [
                                'name'       => 'grp.models.warehouse_area.location.upload',
                                'parameters' => [
                                    $this->parent->id
                                ]
                            ],
                            default => throw new UnexpectedValueException('Unexpected match value')
                        }
                    ],
                    [
                        'type'  => 'button',
                        'style' => 'create',
                        'label' => __('Location'),
                        'route' => match ($request->route()->getName()) {
                            'grp.org.warehouses.show.infrastructure.locations.index' => [
                                'name'       => 'grp.org.warehouses.show.infrastructure.locations.create',
                                'parameters' => array_values($request->route()->originalParameters())
                            ],
                            default => [
                                'name'       => 'grp.org.warehouses.show.infrastructure.warehouse_areas.show.locations.create',
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        }
                    ]
                ]
            ] : null
        ];
    }

    public function getLocationsSubNavigation(Warehouse $warehouse): array
    {
        $parameters = [$warehouse->organisation->slug, $warehouse->slug];

        return [
            [
                'label'  => __('All'),
                'root'   => 'grp.org.warehouses.show.infrastructure.locations.index',
                'route'  => [
                    'name'       => 'grp.org.warehouses.show.infrastructure.locations.index',
                    'parameters' => $parameters,
                ],
                'number' => $warehouse->stats->number_locations,
            ],
            [
                'label'  => __('Empty'),
                'root'   => 'grp.org.warehouses.show.infrastructure.locations.all_empty',
                'route'  => [
                    'name'       => 'grp.org.warehouses.show.infrastructure.locations.all_empty',
                    'parameters' => $parameters,
                ],
                'align'  => 'right',
                'number' => $warehouse->stats->number_locations_stock_slots_all_empty,
            ],
            [
                'label'  => __('Partially empty'),
                'root'   => 'grp.org.warehouses.show.infrastructure.locations.partial_empty',
                'route'  => [
                    'name'       => 'grp.org.warehouses.show.infrastructure.locations.partial_empty',
                    'parameters' => $parameters,
                ],
                'align'  => 'right',
                'number' => $warehouse->stats->number_locations_stock_slots_partial_empty,
            ],
        ];
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        $headCrumb = function (array $routeParameters = []) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Locations'),
                        'icon'  => 'fal fa-bars'
                    ],
                ],
            ];
        };

        return match ($routeName) {
            'grp.overview.inventory.locations.index' =>
            array_merge(
                ShowGroupOverviewHub::make()->getBreadcrumbs(),
                $headCrumb(
                    [
                        'name'       => $routeName,
                        'parameters' => $routeParameters
                    ]
                )
            ),
            'grp.org.warehouses.show.infrastructure.locations.index',
            'grp.org.warehouses.show.infrastructure.locations.all_empty',
            'grp.org.warehouses.show.infrastructure.locations.partial_empty',
            'grp.org.warehouses.show.infrastructure.locations.fulfilment_to_replenish' =>
            array_merge(
                (new ShowWarehouse())->getBreadcrumbs(Arr::only($routeParameters, ['organisation', 'warehouse'])),
                $headCrumb([
                    'name'       => $routeName,
                    'parameters' => Arr::only($routeParameters, ['organisation', 'warehouse'])
                ])
            ),
            'grp.org.warehouses.show.infrastructure.warehouse_areas.show.locations.index' =>
            array_merge(
                (new ShowWarehouseArea())->getBreadcrumbs(
                    Arr::only($routeParameters, ['organisation', 'warehouse', 'warehouseArea'])
                ),
                $headCrumb([
                    'name'       => 'grp.org.warehouses.show.infrastructure.warehouse_areas.show.locations.index',
                    'parameters' => Arr::only($routeParameters, ['organisation', 'warehouse', 'warehouseArea'])
                ])
            ),

            default => []
        };
    }
}
