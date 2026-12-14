<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Website\UI;

use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\SeoSite;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * The shop SEO dashboard is gone (INI-717): its traffic opens Website analytics > Traffic, its
 * Missing pages, Search Console and Page speed open the tabs of the shop's SEO site (INI-715).
 * Old addresses, bookmarks and e-mail links keep working. The route default `to` names the page.
 */
class RedirectShopSeoDashboard
{
    use AsController;

    private const array SEARCH_CONSOLE_TABLES = ['search_queries', 'search_opportunities'];

    /** @noinspection PhpUnusedParameterInspection */
    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): RedirectResponse
    {
        $website = $shop->website ?? abort(404);
        $query   = $request->query();
        $traffic = [$shop->organisation->slug, $shop->slug, $website->slug];

        return match ((string) $request->route('to')) {
            'visitors'      => redirect()->route('grp.org.shops.show.web.analytics.traffic', [...$traffic, 'tab' => 'visitors', ...$query], 301),
            'page_views'    => redirect()->route('grp.org.shops.show.web.analytics.traffic', [...$traffic, 'tab' => 'page_views', ...$query], 301),
            'webpage'       => redirect()->route('grp.org.shops.show.web.analytics.traffic.webpage', [...$traffic, $request->route('webpage'), ...$query], 301),
            'visitor'       => redirect()->route('grp.org.shops.show.web.analytics.traffic.visitor', [...$traffic, $request->route('websiteVisitor'), ...$query], 301),
            'missing_pages' => $this->toSite($shop->seoSite, 'grp.seo.sites.missing_pages', []),
            default         => $this->fromDashboard($shop, $traffic, $query),
        };
    }

    /**
     * The dashboard itself: its tab or table names where it went.
     */
    private function fromDashboard(Shop $shop, array $traffic, array $query): RedirectResponse
    {
        $table = $query['table'] ?? null;

        return match (true) {
            ($query['tab'] ?? null) === 'missing_pages'        => $this->toSite($shop->seoSite, 'grp.seo.sites.missing_pages', []),
            in_array($table, self::SEARCH_CONSOLE_TABLES, true) => $this->toSite($shop->seoSite, 'grp.seo.sites.search_console', ['tab' => $table]),
            $table === 'page_speed'                            => $this->toSite($shop->seoSite, 'grp.seo.sites.page_speed', []),
            default                                            => redirect()->route('grp.org.shops.show.web.analytics.traffic', [...$traffic, ...$query], 301),
        };
    }

    private function toSite(?SeoSite $site, string $route, array $query): RedirectResponse
    {
        abort_unless((bool) $site, 404);

        return redirect()->route($route, [$site->id, ...$query], 301);
    }
}
