<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 18 Feb 2024 07:12:46 Central Standard Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Grp\Layout;

use App\Actions\UI\Dispatch\ShowDispatchHub;
use App\Actions\Inventory\WarehouseTeam\UI\ShowWarehouseTeam;
use App\Models\Dispatching\PrintStation;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

class GetWarehouseNavigation
{
    use AsAction;
    use WithLayoutNavigation;

    public function handle(Warehouse $warehouse, User $user): array
    {
        $navigation = [];


        if ($user->hasAnyPermission([
            "inventory.{$warehouse->organisation->id}.view",
            "stocks.$warehouse->id.view",
            "fulfilment.$warehouse->id.view",
        ])) {

            $navigation['skus_families'] = [
                'label'   => __('SKOs Families'),
                'icon'    => ['fal', 'fa-boxes-alt'],
                'route'   => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stock_families.index',
                    'parameters' => [
                        'organisation' => $warehouse->organisation->slug,
                        'warehouse'    => $warehouse->slug,
                        'tab'          => 'sales',
                    ],
                ],
                'topMenu' => [],
            ];

            $navigation["inventory"] = [
                "root"    => "grp.org.warehouses.show.inventory.",
                "label"   => __("Inventory"),
                "icon"    => ["fal", "fa-pallet-alt"],
                "route"   => [
                    "name"       => "grp.org.warehouses.show.inventory.dashboard",
                    "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            "label" => __("Dashboard"),
                            "icon"  => ["fal", "fa-chart-network"],
                            'root'  => 'grp.org.warehouses.show.inventory.dashboard',
                            "route" => [
                                "name"       => "grp.org.warehouses.show.inventory.dashboard",
                                "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                            ],
                        ],
                        $user->hasAnyPermission([
                            "inventory.{$warehouse->organisation->id}.view",
                            "stocks.$warehouse->id.view",
                        ])
                            ? [
                            "label"   => __("SKOs Families"),
                            "tooltip" => __("SKOs families"),
                            "icon"    => ["fal", "fa-boxes-alt"],
                            'root'    => 'grp.org.warehouses.show.inventory.org_stock_families.',
                            "route"   => [
                                "name"       => "grp.org.warehouses.show.inventory.org_stock_families.index",
                                "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                            ],
                        ] : null,
                        $user->hasAnyPermission([
                            "inventory.{$warehouse->organisation->id}.view",
                            "stocks.$warehouse->id.view",
                        ])
                            ? [
                            "label" => __("SKOs"),
                            "icon"  => ["fal", "fa-box"],
                            'root'  => 'grp.org.warehouses.show.inventory.org_stocks.',
                            "route" => [
                                "name"       => "grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.index",
                                "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                            ],
                        ] : null,


                        $user->hasPermissionTo("fulfilment.$warehouse->id.view") ?
                            [
                                "label"   => __("Stored pallets"),
                                "tooltip" => __("Fulfilment: Stored pallets"),
                                "icon"    => ["fal", "fa-pallet"],
                                "root"    => "grp.org.warehouses.show.inventory.pallets.",
                                "route"   => [
                                    "name"       => "grp.org.warehouses.show.inventory.pallets.current.index",
                                    "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                                ],
                            ] : null,

                        $user->hasPermissionTo("fulfilment.$warehouse->id.view") ?
                            [
                                "label"   => __("Stored items"),
                                "tooltip" => __("Fulfilment: Stored items"),
                                "icon"    => ["fal", "fa-narwhal"],
                                "root"    => "grp.org.warehouses.show.inventory.stored_items.current",
                                "route"   => [
                                    "name"       => "grp.org.warehouses.show.inventory.stored_items.current.index",
                                    "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                                ],
                            ] : null,

                        [
                            "label" => __("Stock History"),
                            "icon"  => ["fal", "fa-history"],
                            'root'  => 'grp.org.warehouses.show.inventory.org_stock_histories.',
                            "route" => [
                                "name"       => "grp.org.warehouses.show.inventory.org_stock_histories.index",
                                "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                            ],
                        ],

                        [
                            "label" => __("Batch Codes"),
                            "icon"  => ["fal", "fa-barcode"],
                            'root'  => 'grp.org.warehouses.show.inventory.batch_codes.',
                            "route" => [
                                "name"       => "grp.org.warehouses.show.inventory.batch_codes.index",
                                "parameters" => [$warehouse->organisation->slug, $warehouse->slug],
                            ],
                        ]
                    ],
                ],
            ];





        }




        $navigation = $this->getLocationsNavs($user, $warehouse, $navigation);

        $canViewIncoming = $user->hasAnyPermission([
            "incoming.$warehouse->id.view",
            "fulfilment.$warehouse->id.view",
        ]);
        $canHandleReturns = $user->hasAnyPermission([
            "incoming.$warehouse->id.view",
            "returns.$warehouse->id",
        ]);

        if ($canViewIncoming || $canHandleReturns) {
            $navigation["incoming"] = [
                "root"    => "grp.org.warehouses.show.incoming.",
                "label"   => __("Goods in"),
                "icon"    => ["fal", "fa-arrow-to-bottom"],
                "route"   => [
                    "name"       => $canViewIncoming ? "grp.org.warehouses.show.incoming.backlog" : 'grp.org.warehouses.show.incoming.return_delivery_notes.state.received',
                    "parameters" => [
                        $warehouse->organisation->slug,
                        $warehouse->slug
                    ],
                ],
                "topMenu" => [
                    'subSections' => [
                        $canViewIncoming ? [
                            'label' => __('Backlog'),
                            'icon'  => ['fal', 'fa-tasks-alt'],
                            'root'  => 'grp.org.warehouses.show.incoming.backlog',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.incoming.backlog",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null,
                        $user->hasPermissionTo("incoming.$warehouse->id.view") ?
                        [
                            'label' => __('Stock deliveries'),
                            'icon'  => ['fal', 'fa-truck-container'],
                            'root'  => 'grp.org.warehouses.show.incoming.stock_deliveries.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.incoming.stock_deliveries.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null,
                        $canViewIncoming && $warehouse->organisation->productions()->exists() ? [
                            'label' => __('From production'),
                            'icon'  => ['fal', 'fa-industry'],
                            'root'  => 'grp.org.warehouses.show.incoming.production_output.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.incoming.production_output.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null,
                        $user->hasPermissionTo("fulfilment.$warehouse->id.view") ?
                        [
                            'label' => __('Fulfilment deliveries'),
                            'icon'  => ['fal', 'fa-truck-couch'],
                            'root'  => 'grp.org.warehouses.show.incoming.pallet_deliveries.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.incoming.pallet_deliveries.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null,
                        $canHandleReturns ? [
                            'label' => __('Returns'),
                            'icon'  => ['fal', 'fa-exchange'],
                            'root'  => 'grp.org.warehouses.show.incoming.return_delivery_notes.',
                            'route' => [
                                "name"       => 'grp.org.warehouses.show.incoming.return_delivery_notes.state.received',
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null
                    ]
                ],
            ];
        }

        if ($user->hasAnyPermission(["dispatching.$warehouse->id.view", "fulfilment.$warehouse->id.view"])) {
            $navigation["dispatching"] = [
                "root"    => "grp.org.warehouses.show.dispatching.",
                "label"   => __("Goods out"),
                "icon"    => ["fal", "fa-arrow-from-left"],
                "route"   => [
                    "name"       => "grp.org.warehouses.show.dispatching.backlog",
                    "parameters" => [
                        $warehouse->organisation->slug,
                        $warehouse->slug
                    ],
                ],
                "topMenu" => [
                    'subSections' => [
                        [
                            'label' => __('Backlog'),
                            'icon'  => ['fal', 'fa-tasks-alt'],
                            'root'  => 'grp.org.warehouses.show.dispatching.backlog',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.backlog",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ],
                        $user->hasPermissionTo("dispatching.$warehouse->id.view") ?
                        [
                            'label' => __('Delivery Notes'),
                            'icon'  => ['fal', 'fa-truck'],
                            'root'  => 'grp.org.warehouses.show.dispatching.delivery-notes',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.delivery-notes",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null,
                        $user->hasPermissionTo("fulfilment.$warehouse->id.view") ?
                        [
                            'label'   => __('Fulfilment Returns'),
                            'tooltip' => __('Fulfilment returns'),
                            'icon'    => 'fal fa-sign-out',
                            "root"    => "grp.org.warehouses.show.dispatching.pallet-returns.",
                            'route'   => [
                                'name'       => 'grp.org.warehouses.show.dispatching.pallet-returns.index',
                                'parameters' => [$warehouse->organisation->slug, $warehouse->slug]
                            ],
                        ] : null,
                        $user->hasPermissionTo("dispatching.$warehouse->id.view") ?
                        [
                            'label' => __('P. Sessions'),
                            'tooltip' => __('Picking sessions'),
                            'icon'  => ['fab', 'fa-stack-overflow'],
                            'root'  => 'grp.org.warehouses.show.dispatching.picking_sessions.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.picking_sessions.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null,
                        [
                            'label' => __('Shippers'),
                            'tooltip' => __('Shippers'),
                            'icon'  => ['fal', 'fa-shipping-fast'],
                            'root'  => 'grp.org.warehouses.show.dispatching.shippers.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.shippers.current.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ],
                        [
                            'label'   => __('Boxes'),
                            'tooltip' => __('Packing boxes'),
                            'icon'    => ['fal', 'fa-box'],
                            'root'    => 'grp.org.warehouses.show.dispatching.boxes.',
                            'route'   => [
                                'name'       => 'grp.org.warehouses.show.dispatching.boxes.index',
                                'parameters' => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ],
                        [
                            'label' => __('Trolleys'),
                            'tooltip' => __('Picking Trolleys'),
                            'icon'  => ['fal', 'fa-dolly-flatbed-alt'],
                            'root'  => 'grp.org.warehouses.show.dispatching.trolleys.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.trolleys.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ],
                        [
                            'label' => __('P. Bays'),
                            'tooltip' => __('Picked bays'),
                            'icon'  => ['fal', 'fa-monument'],
                            'root'  => 'grp.org.warehouses.show.dispatching.picked_bays.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.picked_bays.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ],
                        [
                            'label' => __('P. Benches'),
                            'tooltip' => __('Packing benches'),
                            'icon'  => ['fal', 'fa-video'],
                            'root'  => 'grp.org.warehouses.show.dispatching.packing_benches.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.packing_benches.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ],
                        PrintStation::areAvailable() ?
                        [
                            'label' => __('Print stations'),
                            'tooltip' => __('Computers that print for aiku'),
                            'icon'  => ['fal', 'fa-print'],
                            'root'  => 'grp.org.warehouses.show.dispatching.print_stations.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.print_stations.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null,
                        ShowDispatchHub::suppliesPartners($warehouse) ?
                        [
                            'label' => __('Consolidated'),
                            'tooltip' => __('Consolidated delivery notes to partners and their customs invoices'),
                            'icon'  => ['fal', 'fa-layer-group'],
                            'root'  => 'grp.org.warehouses.show.dispatching.partner_shipments.',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.partner_shipments.index",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ] : null,
                        [
                            'label' => __('Reports'),
                            'tooltip' => __('Pickers and packers performance reports'),
                            'icon'  => ['fal', 'fa-chart-line'],
                            'root'  => 'grp.org.warehouses.show.dispatching.reports',
                            'route' => [
                                "name"       => "grp.org.warehouses.show.dispatching.reports",
                                "parameters" => [
                                    $warehouse->organisation->slug,
                                    $warehouse->slug
                                ],
                            ]
                        ],


                    ]
                ],
            ];
        }

        if (ShowWarehouseTeam::canManageWarehouseTeam($user, $warehouse)) {
            $navigation['team'] = [
                'root'    => 'grp.org.warehouses.show.team.',
                'label'   => __('Team'),
                'icon'    => ['fal', 'fa-user-hard-hat'],
                'route'   => [
                    'name'       => 'grp.org.warehouses.show.team.dashboard',
                    'parameters' => [$warehouse->organisation->slug, $warehouse->slug],
                ],
                'topMenu' => [],
            ];
        }

        return $navigation;
    }
}
