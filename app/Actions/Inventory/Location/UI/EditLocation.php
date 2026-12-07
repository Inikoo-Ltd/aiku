<?php

/*
 * Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
 * Created: Tue, 14 Mar 2023 09:31:03 Central European Standard Time, Malaga, Spain
 * Copyright (c) 2023, Inikoo LTD
 */

namespace App\Actions\Inventory\Location\UI;

use App\Actions\Inventory\WarehouseArea\UI\GetWarehouseAreaOptions;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithWarehouseEditAuthorisation;
use App\Models\Inventory\Location;
use App\Models\Inventory\Warehouse;
use App\Models\Inventory\WarehouseArea;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditLocation extends OrgAction
{
    use WithWarehouseEditAuthorisation;
    use WithLocationNavigation;

    public function handle(Location $location): Location
    {
        return $location;
    }


    public function asController(Organisation $organisation, Warehouse $warehouse, Location $location, ActionRequest $request): Location
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($location);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouseArea(Organisation $organisation, Warehouse $warehouse, WarehouseArea $warehouseArea, Location $location, ActionRequest $request): Location
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($location);
    }

    public function htmlResponse(Location $location, ActionRequest $request): Response
    {
        $sections               = [];
        $sections['properties'] = [
            'label'  => __('Properties'),
            'icon'   => 'fal fa-sliders-h',
            'fields' => [
                'code' => [
                    'type'  => 'input',
                    'label' => __('Code'),
                    'value' => $location->code
                ],
                'warehouse_area_id' => [
                    'type'    => 'select',
                    'label'   => __('Area'),
                    'value'   => $location->warehouse_area_id ?? '',
                    'options' => GetWarehouseAreaOptions::run($location->warehouse)
                ],
                'keep_empty_org_stocks' => [
                    'type'        => 'toggle',
                    'label'       => __('Never remove empty SKOs'),
                    'information' => __('When the warehouse removes empty locations automatically, SKOs that run out here keep this location'),
                    'value'       => $location->keep_empty_org_stocks,
                ],
                'is_fulfilment_picking' => [
                    'type'        => 'toggle',
                    'label'       => __('Fulfilment picking location'),
                    'submitOnConfirm' => true,
                    'noSaveButton'    => true,
                    'information' => __('Fulfilment orders take stock from pallets here before pallets in storage'),
                    'value'       => $location->is_fulfilment_picking,
                ],
            ],
        ];

        $sections['capacity'] = [
            'label'  => __('Capacity'),
            'icon'   => 'fal fa-sliders-h',
            'fields' => [
                'max_weight' => [
                    'type'  => 'input',
                    'label' => __('max weight'),
                    'value' => $location->max_weight
                ],
                'max_volume' => [
                    'type'  => 'input',
                    'label' => __('max volume'),
                    'value' => $location->max_volume
                ],
            ],
        ];

        $currentSection = 'properties';
        if ($request->has('section') && Arr::has($sections, $request->input('section'))) {
            $currentSection = $request->input('section');
        }

        return Inertia::render(
            'EditModel',
            [
                'title'       => __('location'),
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => [
                    'previous' => $this->getPreviousModel($location, $request),
                    'next'     => $this->getNextModel($location, $request),
                ],
                'pageHead'    => [
                    'title'   => $location->code,
                    'icon'    => [
                        'title' => __('Locations'),
                        'icon'  => 'fal fa-inventory'
                    ],
                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'cancel',
                            'route' => [
                                'name'       => preg_replace('/edit$/', 'show', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ]
                    ]
                ],

                'formData' => [
                    'current'   => $currentSection,
                    'blueprint' => $sections,
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.models.location.update',
                            'parameters' => $location->id
                        ],
                    ]
                ]
            ]
        );
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return ShowLocation::make()->getBreadcrumbs(
            routeName: preg_replace('/edit$/', 'show', $routeName),
            routeParameters: $routeParameters,
            suffix: '('.__('Editing').')'
        );
    }

}
