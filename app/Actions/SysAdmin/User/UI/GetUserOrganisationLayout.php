<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 01 May 2026 14:34:14 Nepal Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User\UI;

use App\Actions\UI\Grp\Layout\GetProductionNavigation;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Inventory\Warehouse;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

class GetUserOrganisationLayout
{
    use AsObject;

    public function handle(User $user, Organisation $organisation): array
    {
        // $primaryWarehouse = DB::table('warehouses')->select('slug')->whereNull('deleted_at')->where('organisation_id', $organisation->id)->first();

        return [
            'id'                     => $organisation->id,
            'slug'                   => $organisation->slug,
            'code'                   => $organisation->code,
            'label'                  => Arr::get($organisation->settings, 'ui.name') ?: $organisation->name,
            'type'                   => $organisation->type,
            'country_code'           => $organisation->country?->code,
            'currency'               => $organisation->currency,
            'logo'                   => $organisation->imageSources(48, 48),
            'route'                  => [
                'name'       => 'grp.org.dashboard.show',
                'parameters' => [
                    $organisation->slug
                ]
            ],
            // 'primary_warehouse_slug' => $primaryWarehouse?->slug,
            'authorised_shops'       => $this->getShops($user, $organisation),
            'authorised_fulfilments' => $this->getFulfilments($user, $organisation),
            'authorised_warehouses'  => $this->getAuthorisedWarehouses($user, $organisation),
            'authorised_productions' => $this->getAuthorisedProductions($user, $organisation),
        ];
    }

    public function getAuthorisedProductions(User $user, Organisation $organisation): array
    {
        $productions = [];

        $authorisedProductions = $user->authorisedProductions()
            ->where('productions.organisation_id', $organisation->id)
            ->leftJoin('production_stats', 'production_stats.production_id', '=', 'productions.id')
            ->orderByDesc(DB::raw('coalesce(production_stats.number_job_orders, 0)'))
            ->select('productions.*')
            ->get();

        /** @var Production $production */
        foreach ($authorisedProductions as $production) {
            $productions[] = [
                'id'    => $production->id,
                'slug'  => $production->slug,
                'code'  => $production->code,
                'label' => $production->name,
                'route' => Arr::first(GetProductionNavigation::run($production, $user))['route'] ?? null,
            ];
        }

        return $productions;
    }

    public function getAuthorisedWarehouses(User $user, Organisation $organisation): array
    {
        $warehouses = [];

        $authorisedWarehouses = $user->authorisedWarehouses()->where('organisation_id', $organisation->id)->get();

        /** @var Warehouse $warehouse */
        foreach ($authorisedWarehouses as $warehouse) {
            $warehouses[] = [
                'id'    => $warehouse->id,
                'slug'  => $warehouse->slug,
                'code'  => $warehouse->code,
                'label' => $warehouse->name,
                'org_slug'          => $organisation->slug,
                'route' => [
                    'name'       => 'grp.org.warehouses.show.infrastructure.dashboard',
                    'parameters' => [
                        $warehouse->organisation->slug,
                        $warehouse->slug
                    ]
                ],
                'goods_out_route' => $user->hasAnyPermission(["dispatching.$warehouse->id.view", "fulfilment.$warehouse->id.view"]) ? [
                    'name'       => 'grp.org.warehouses.show.dispatching.backlog',
                    'parameters' => [
                        $warehouse->organisation->slug,
                        $warehouse->slug
                    ]
                ] : null,
            ];
        }

        return $warehouses;
    }

    public function getFulfilments(User $user, Organisation $organisation): array
    {
        $fulfilments = [];

        $authorisedFulfilments = $user->authorisedFulfilments()->where('organisation_id', $organisation->id)->get();

        /** @var Fulfilment $fulfilment */
        foreach ($authorisedFulfilments as $fulfilment) {
            $fulfilments[] = [
                'id'    => $fulfilment->id,
                'slug'  => $fulfilment->slug,
                'code'  => $fulfilment->shop->code,
                'label' => $fulfilment->shop->name,
                'state' => $fulfilment->shop->state,
                'org_slug'             => $organisation->slug,
                'website_slug'         => $fulfilment->shop->website?->slug ?? null,
                'type'  => $fulfilment->shop->type,
                'route' => [
                    'name'       => 'grp.org.fulfilments.show.operations.dashboard',
                    'parameters' => [
                        $fulfilment->organisation->slug,
                        $fulfilment->slug
                    ]
                ]
            ];
        }

        return $fulfilments;
    }

    public function getShops(User $user, Organisation $organisation): array
    {
        $shopsData = [];

        $authorisedShops = $user->authorisedShops()->with('language')->where('organisation_id', $organisation->id)->where('shops.type', '!=', ShopTypeEnum::FULFILMENT)->get();

        /** @var Shop $shop */
        foreach ($authorisedShops as $shop) {
            $shopsData[] = [
                'id'                   => $shop->id,
                'slug'                 => $shop->slug,
                'code'                 => $shop->code,
                'label'                => $shop->name,
                'state'                => $shop->state,
                'language'             => $shop->language?->code,
                'org_slug'             => $organisation->slug,
                'website_slug'         => $shop->website?->slug ?? null,
                'type'                 => $shop->type,
                'website_domain'       => $shop->website?->domain
                    ?? Arr::get($shop->data, 'external_domain')
                    ?? ($shop->type == ShopTypeEnum::EXTERNAL ? __(':engine external shop', ['engine' => $shop->engine->label()]) : null),
                'route'                => [
                    'name'       => 'grp.org.shops.show.dashboard.show',
                    'parameters' => [
                        $shop->organisation->slug,
                        $shop->slug
                    ]
                ],
                'is_external'          => $shop->type == ShopTypeEnum::EXTERNAL,
                'external_api_problem' => !$shop->external_shop_platform_status && !is_null($shop->external_shop_connection_failed_at) // true if connection fails & fail timestamp exists
            ];
        }

        return $shopsData;
    }

    public function getOrganisations(User $user): array
    {
        $organisationLayoutData = [];
        /** @var Organisation $organisation */
        foreach ($user->authorisedShopOrganisations->load('country:id,code') as $organisation) {
            $organisationLayoutData[] = $this->handle($user, $organisation);
        }

        return ['data' => $organisationLayoutData];
    }

    public function getAgents(User $user): array
    {
        $organisationLayoutData = [];
        /** @var Organisation $organisation */
        foreach ($user->authorisedAgentsOrganisations()->whereHas('agent', fn ($query) => $query->where('status', true))->with('country:id,code')->get() as $organisation) {
            $organisationLayoutData[] = $this->handle($user, $organisation);
        }

        return ['data' => $organisationLayoutData];
    }

    public function getDigitalAgencies(User $user): array
    {
        $organisationLayoutData = [];
        /** @var Organisation $organisation */
        foreach ($user->authorisedDigitalAgencyOrganisations->load('country:id,code') as $organisation) {
            $organisationLayoutData[] = $this->handle($user, $organisation);
        }

        return ['data' => $organisationLayoutData];
    }

}
