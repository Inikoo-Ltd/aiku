<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * An old shop SEO page opens the same tab of the shop's SEO site (INI-710 to INI-719): SEO is a
 * group tool now. The tab comes from the route's `tab` default.
 */
class RedirectShopSeoToSiteTab extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        return true;
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): RedirectResponse
    {
        $tab = SeoSiteTabsEnum::from((string) $request->route('tab'));

        abort_unless((bool) $shop->seoSite, 404);

        return redirect()->route($tab->routeName(), [$shop->seoSite->id, ...$request->query()], 301);
    }
}
