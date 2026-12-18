<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Box\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithOrganisationDispatchingEditAuthorisation;
use App\Models\Dispatching\Box;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditBox extends OrgAction
{
    use WithOrganisationDispatchingEditAuthorisation;

    public function asController(Organisation $organisation, Warehouse $warehouse, Box $box, ActionRequest $request): Response
    {
        abort_unless($warehouse->organisation_id === $organisation->id && $box->organisation_id === $organisation->id, 404);
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($box, $request);
    }

    public function handle(Box $box, ActionRequest $request): Response
    {
        $indexRoute = [
            'name'       => 'grp.org.warehouses.show.dispatching.boxes.index',
            'parameters' => [$this->organisation->slug, $this->warehouse->slug],
        ];

        return Inertia::render(
            'EditModel',
            [
                'breadcrumbs' => $this->getBreadcrumbs($box, $request->route()->originalParameters()),
                'title'       => __('Edit box').' '.$box->name,
                'pageHead'    => [
                    'title'   => $box->name,
                    'icon'    => [
                        'icon'  => ['fal', 'fa-box'],
                        'title' => __('Box'),
                    ],
                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => $indexRoute,
                        ],
                    ],
                ],
                'formData'    => [
                    'blueprint' => [
                        [
                            'label'  => __('Box'),
                            'icon'   => 'fal fa-box',
                            'title'  => __('Box'),
                            'fields' => BoxFormFields::fields($box),
                        ],
                    ],
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.models.org.boxes.update',
                            'parameters' => [
                                'organisation' => $box->organisation_id,
                                'box'          => $box->id,
                            ],
                        ],
                    ],
                ],
            ]
        );
    }

    public function getBreadcrumbs(Box $box, array $routeParameters): array
    {
        return array_merge(
            IndexBoxes::make()->getBreadcrumbs(
                routeName: 'grp.org.warehouses.show.dispatching.boxes.index',
                routeParameters: $routeParameters,
            ),
            [
                [
                    'type'          => 'creatingModel',
                    'creatingModel' => [
                        'label' => $box->name,
                    ],
                ],
            ]
        );
    }
}
