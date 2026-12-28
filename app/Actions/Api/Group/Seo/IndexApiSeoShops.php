<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Fri, 04 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Api\Group\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Catalogue\Shop;
use Lorisleiva\Actions\ActionRequest;

/**
 * The shops whose SEO the user can see, for the shop list of the Looker Studio connector; a 200
 * also tells the connector the key works.
 */
class IndexApiSeoShops extends OrgAction
{
    use WithShopPpcPermissions;

    public function handle(ActionRequest $request): array
    {
        return Shop::where('group_id', $this->group->id)
            ->with('organisation:id,name')
            ->orderBy('name')
            ->get(['id', 'organisation_id', 'code', 'name'])
            ->filter(fn (Shop $shop) => $this->canViewSeo($request->user(), $shop))
            ->map(fn (Shop $shop) => ['id' => $shop->id, 'code' => $shop->code, 'name' => $shop->name, 'organisation_id' => $shop->organisation_id, 'organisation' => $shop->organisation->name])
            ->values()
            ->all();
    }

    public function asController(ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($request);
    }
}
