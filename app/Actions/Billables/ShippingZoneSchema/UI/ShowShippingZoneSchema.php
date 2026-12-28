<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Sept 2025 11:59:13 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Billables\ShippingZoneSchema\UI;

use App\Actions\Billables\ShippingZone\UI\IndexShippingZones;
use App\Actions\Billables\ShippingZoneSchema\WithShippingZoneSchemaSubNavigation;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithBillablesAuthorisation;
use App\Enums\UI\Catalogue\ShippingZoneSchemaTabsEnum;
use App\Http\Resources\Catalogue\ShippingZoneSchemaResource;
use App\Http\Resources\Catalogue\ShippingZonesResource;
use App\Models\Billables\ShippingZoneSchema;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowShippingZoneSchema extends OrgAction
{
    use WithBillablesAuthorisation;
    use WithShippingZoneSchemaSubNavigation;

    public function handle(ShippingZoneSchema $shippingZoneSchema): ShippingZoneSchema
    {
        return $shippingZoneSchema;
    }


    public function asController(Organisation $organisation, Shop $shop, ShippingZoneSchema $shippingZoneSchema, ActionRequest $request): ShippingZoneSchema
    {
        $this->initialisationFromShop($shop, $request)->withTab(ShippingZoneSchemaTabsEnum::values());

        return $this->handle($shippingZoneSchema);
    }

    public function htmlResponse(ShippingZoneSchema $shippingZoneSchema, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Catalogue/ShippingZoneSchema',
            [
                'title'                                  => __('Shipping Zone Schema'),
                'breadcrumbs'                            => $this->getBreadcrumbs(
                    $shippingZoneSchema,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'                             => [
                    'previous' => $this->getPrevious($shippingZoneSchema, $request),
                    'next'     => $this->getNext($shippingZoneSchema, $request),
                ],
                'pageHead'                               => [
                    'icon'          => [
                        'title' => __('Trade unit'),
                        'icon'  => 'fal fa-atom'
                    ],
                    'title'         => $shippingZoneSchema->name,
                    'actions'       => [
                        $this->canEdit ? [
                            'type'  => 'button',
                            'style' => 'create',
                            'label' => __('Create shipping zone'),
                            'route' => [
                                'name'       => $shippingZoneSchema->is_current ? "grp.org.shops.show.billables.shipping.current.show.shipping-zone.create" : "grp.org.shops.show.billables.shipping.discount.show.shipping-zone.create" ,
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ] : false,
                        $this->canEdit ? [
                            'type'  => 'button',
                            'style' => 'edit',
                            'route' => [
                                'name'       => preg_replace('/show$/', 'edit', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ] : false,
                    ],
                    'subNavigation' => $this->getShippingZoneSchemaSubNavigation($shippingZoneSchema->shop),
                ],
                'can_edit'                               => $this->canEdit,
                'tabs'                                   => [
                    'current'    => $this->tab,
                    'navigation' => ShippingZoneSchemaTabsEnum::navigation()

                ],
                ShippingZoneSchemaTabsEnum::ZONES->value => $this->tab == ShippingZoneSchemaTabsEnum::ZONES->value ?
                    fn () => ShippingZonesResource::collection(IndexShippingZones::run($shippingZoneSchema, ShippingZoneSchemaTabsEnum::ZONES->value))
                    : Inertia::optional(fn () => ShippingZonesResource::collection(IndexShippingZones::run($shippingZoneSchema)))
            ]
        );
    }


    public function jsonResponse(ShippingZoneSchema $shippingZoneSchema): ShippingZoneSchemaResource
    {
        return new ShippingZoneSchemaResource($shippingZoneSchema);
    }

    public function getBreadcrumbs(ShippingZoneSchema $shippingZoneSchema, string $routeName, array $routeParameters, $suffix = null): array
    {
        $headCrumb = function (ShippingZoneSchema $shippingZoneSchema, array $routeParameters, $suffix) {
            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route'     => $routeParameters['index'],
                            'label'     => __('Shippings'),
                            'suffix'    => '('. ($shippingZoneSchema->is_current ? __("Current") : __("Discount")) . ')',
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $shippingZoneSchema->slug,
                        ],
                    ],
                    'suffix'         => $suffix,

                ],
            ];
        };

        return match ($routeName) {
            'grp.org.shops.show.billables.shipping.current.show',
            'grp.org.shops.show.billables.shipping.discount.show' =>
            array_merge(
                ShowShop::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    $shippingZoneSchema,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.billables.shipping.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => $routeName,
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

    public function getPrevious(ShippingZoneSchema $shippingZoneSchema, ActionRequest $request): ?array
    {
        $previous = ShippingZoneSchema::where('slug', '<', $shippingZoneSchema->slug)->orderBy('slug', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(ShippingZoneSchema $shippingZoneSchema, ActionRequest $request): ?array
    {
        $next = ShippingZoneSchema::where('slug', '>', $shippingZoneSchema->slug)->orderBy('slug')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?ShippingZoneSchema $shippingZoneSchema, string $routeName): ?array
    {
        if (!$shippingZoneSchema) {
            return null;
        }


        return match ($routeName) {
            'grp.org.shops.show.billables.shipping.current.show',
            'grp.org.shops.show.billables.shipping.discount.show' => [
                'label' => $shippingZoneSchema->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'       => $shippingZoneSchema->organisation->slug,
                        'shop'               => $shippingZoneSchema->shop->slug,
                        'shippingZoneSchema' => $shippingZoneSchema->slug
                    ]
                ]
            ],
        };
    }
}
