<?php

/*
 * author Arya Permana - Kirin
 * created on 14-05-2025-13h-10m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dispatching\Shipper\UI;

use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithOrganisationDispatchingEditAuthorisation;
use App\Models\Dispatching\Shipper;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditShipper extends OrgAction
{
    use WithOrganisationDispatchingEditAuthorisation;

    public function handle(Shipper $shipper, ActionRequest $request): Response
    {
        return Inertia::render(
            'EditModel',
            [
                'breadcrumbs' => $this->getBreadcrumbs(
                    $shipper,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'       => __('Edit shipper').' '.$shipper->name,
                'pageHead'    => [
                    'title'   => __('Edit shipper').' '.$shipper->name,
                    'icon'    => [
                        'icon'  => ['fal', 'fa-shipping-fast'],
                        'title' => __('Edit shipper').' '.$shipper->name,
                    ],
                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => [
                                'name'       => preg_replace('/edit$/', 'show', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ]
                    ]
                ],
                'formData'    => [
                    'blueprint' => [
                        [
                            'title'  => __('Properties'),
                            'fields' => [
                                'name'         => [
                                    'type'  => 'input',
                                    'label' => __('Name'),
                                    'value' => $shipper->name,
                                ],
                                'trade_as'     => [
                                    'type'  => 'input',
                                    'label' => __('Trade as'),
                                    'value' => $shipper->trade_as,
                                ],
                                'tracking_url' => [
                                    'type'  => 'input',
                                    'label' => __('Tracking url (put {tracking} where the tracking number goes)'),
                                    'value' => $shipper->tracking_url,
                                ],
                                'shop_types'   => [
                                    'type'        => 'multiselect-tags',
                                    'label'       => __('Only for these shop types'),
                                    'placeholder' => __('Every shop'),
                                    'options'     => collect(ShopTypeEnum::labels())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
                                    'labelProp'   => 'label',
                                    'valueProp'   => 'value',
                                    'value'       => (array) data_get($shipper->settings, 'shop_types', []),
                                ],
                                ...($shipper->api_shipper === 'apc-gb' ? [
                                    'safe_place' => [
                                        'type'        => 'toggle',
                                        'label'       => __('Safe place'),
                                        'information' => __('Lets APC leave the parcel in a safe place when nobody is in, on every label booked.'),
                                        'value'       => $shipper->allowsSafePlace(),
                                    ],
                                ] : []),
                            ]
                        ]
                    ],
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.models.shipper.update',
                            'parameters' => [
                                'organisation' => $shipper->organisation->id,
                                'shipper'      => $shipper->slug,
                            ]
                        ],
                    ]
                ],

            ]
        );
    }

    public function asController(Organisation $organisation, Warehouse $warehouse, Shipper $shipper, ActionRequest $request): Response
    {
        $this->initialisationFromWarehouse($warehouse, $request);
        abort_unless($shipper->organisation_id === $warehouse->organisation_id, 404);

        return $this->handle($shipper, $request);
    }

    public function getBreadcrumbs(Shipper $shipper, string $routeName, array $routeParameters): array
    {
        return array_merge(
            ShowShipper::make()->getBreadcrumbs(
                $shipper,
                routeName: $routeName,
                routeParameters: $routeParameters,
            ),
            [
                [
                    'type'          => 'creatingModel',
                    'creatingModel' => [
                        'label' => __('Editing shipper'),
                    ]
                ]
            ]
        );
    }
}
