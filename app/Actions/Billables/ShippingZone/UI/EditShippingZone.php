<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Sept 2025 11:59:04 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Billables\ShippingZone\UI;

use App\Actions\Helpers\Country\UI\GetCountriesOptions;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithBillablesEditAuthorisation;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\UI\Catalogue\ShippingZoneSchemaTabsEnum;
use App\Models\Billables\ShippingZone;
use App\Models\Billables\ShippingZoneSchema;
use App\Models\Catalogue\Shop;
use App\Models\Dispatching\Shipper;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditShippingZone extends OrgAction
{
    use WithBillablesEditAuthorisation;

    public function handle(ShippingZone $shippingZone): ShippingZone
    {
        return $shippingZone;
    }

    public function asController(Organisation $organisation, Shop $shop, ShippingZoneSchema $shippingZoneSchema, ShippingZone $shippingZone, ActionRequest $request): ShippingZone
    {
        $this->initialisationFromShop($shop, $request);
        return $this->handle($shippingZone);
    }


    public function htmlResponse(ShippingZone $shippingZone, ActionRequest $request): Response
    {

        return Inertia::render(
            'EditModel',
            [
                'title'       => __('Shipping Zone Schema'),
                'breadcrumbs' => $this->getBreadcrumbs(
                    $shippingZone,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'                            => [
                    'previous' => $this->getPrevious($shippingZone, $request),
                    'next'     => $this->getNext($shippingZone, $request),
                ],
                'pageHead' => [
                    'title'    => $shippingZone->name,
                    'icon'     => [
                        'title' => __('Shipping Zone'),
                        'icon'  => 'fal fa-atom'
                    ],
                    'actions'  => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => [
                                // 'name'       => preg_replace('/edit$/', 'index', $request->route()->getName()),
                                'name'  => $shippingZone->schema->is_current ? 'grp.org.shops.show.billables.shipping.current.show' : 'grp.org.shops.show.billables.shipping.discount.show',
                                'parameters' => [
                                    'organisation' => $shippingZone->organisation->slug,
                                    'shop' => $shippingZone->shop->slug,
                                    'shippingZoneSchema' => $shippingZone->schema->slug,
                                    'tab' => ShippingZoneSchemaTabsEnum::ZONES->value
                                ]
                            ]
                        ]
                    ]
                ],

                'formData' => [
                    'blueprint' => [
                        [
                            'label'  => __('Territory & Price'),
                            'icon'   => 'fa-light fa-shipping-fast',
                            'fields' => [
                                'name' => [
                                    'type'  => 'input',
                                    'label' => __('Name'),
                                    'value' => $shippingZone->name
                                ],
                                'status' => [
                                    'type'        => 'toggle',
                                    'label'       => __('Active'),
                                    'value'       => $shippingZone->status,
                                    'information' => __('Switched off zones are not used at checkout. Open baskets keep their shipping until they are recalculated.'),
                                ],
                                'territories' => [
                                    'type'  => 'territory_zone',
                                    'label' => __('Territory'),
                                    'value' => $shippingZone->territories,
                                    'country_list' => GetCountriesOptions::run(),
                                ],
                                'pricing' => [
                                    'type'     => 'pricing_zone_mode',
                                    'label'    => __('Price'),
                                    'value'    => [
                                        'price'          => $shippingZone->price,
                                        'shippers_price' => $shippingZone->shippers_price ?? [],
                                    ],
                                    'currency' => $shippingZone->shop->currency,
                                    'options'  => [
                                        'hide_per_shipper' => $shippingZone->shop->type == ShopTypeEnum::DROPSHIPPING,
                                        'shippers' => Shipper::where('organisation_id', $shippingZone->organisation_id)
                                            ->where('status', true)
                                            ->orderBy('name')
                                            ->get(['id', 'name', 'code']),
                                    ],
                                ],
                            ],
                        ]
                    ],

                    'args' => [
                        'updateRoute' => [
                            'name'       => 'grp.models.shipping_zone.update',
                            'parameters' => $shippingZone->id
                        ],
                    ]
                ]
            ]
        );
    }

    public function getBreadcrumbs(ShippingZone $shippingZone, string $routeName, array $routeParameters): array
    {
        return ShowShippingZone::make()->getBreadcrumbs(
            shippingZone: $shippingZone,
            routeName: preg_replace('/edit$/', 'show', $routeName),
            routeParameters: $routeParameters,
            suffix: '(' . __('Editing') . ')'
        );
    }

    public function getPrevious(ShippingZone $shippingZone, ActionRequest $request): ?array
    {
        $previous = ShippingZone::where('slug', '<', $shippingZone->slug)->orderBy('slug', 'desc')->first();
        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(ShippingZone $shippingZone, ActionRequest $request): ?array
    {
        $next = ShippingZone::where('slug', '>', $shippingZone->slug)->orderBy('slug')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?ShippingZone $shippingZone, string $routeName): ?array
    {
        if (!$shippingZone) {
            return null;
        }


        return match ($routeName) {
            'grp.org.shops.show.billables.shipping.current.show.shipping-zone.edit',
            'grp.org.shops.show.billables.shipping.discount.show.shipping-zone.edit' => [
                'label' => $shippingZone->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'       => $shippingZone->organisation->slug,
                        'shop'               => $shippingZone->shop->slug,
                        'shippingZoneSchema' => $shippingZone->schema->slug,
                        'shippingZone'       => $shippingZone->slug
                    ]
                ]
            ],
            default => [],
        };
    }
}
