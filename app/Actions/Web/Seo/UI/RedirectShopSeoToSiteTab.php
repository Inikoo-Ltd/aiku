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
use Illuminate\Support\Arr;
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

    /**
     * To the tab (route default `tab`), or to a page under it (route default `target`, a route name),
     * keeping the other route parameters such as an issue type.
     */
    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): RedirectResponse
    {
        $target = $request->route('target') ?? SeoSiteTabsEnum::from((string) $request->route('tab'))->routeName();

        abort_unless((bool) $shop->seoSite, 404);

        $parameters = Arr::except($request->route()->parameters(), ['organisation', 'shop', 'tab', 'target']);

        return redirect()->route($target, [$shop->seoSite->id, ...array_values($parameters), ...$request->query()], 301);
    }
}
