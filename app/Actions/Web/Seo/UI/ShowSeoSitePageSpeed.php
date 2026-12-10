<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\WebVital\GetWebsitePageSpeedSummary;
use App\Actions\Web\WebVital\UI\IndexWebpagesPageSpeed;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Http\Resources\Web\WebpagePageSpeedResource;
use App\Models\Web\SeoSite;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Page speed tab of our own SEO site: Core Web Vitals from Google and from our visitors, and
 * each webpage's, worst first (INI-715).
 */
class ShowSeoSitePageSpeed extends OrgAction
{
    use WithSeoSiteWorkspace;
    use WithWebAuthorisation;

    private const string TABLE = 'page_speed';

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->internalWebsite($seoSite);
        $this->initialisationFromGroup(group(), $request);

        return $seoSite;
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $website = $this->internalWebsite($site);

        return Inertia::render(
            'Org/Web/SeoSitePageSpeed',
            [
                ...$this->workspaceProps($site, SeoSiteTabsEnum::PAGE_SPEED),
                'summary'      => GetWebsitePageSpeedSummary::run($website),
                'historyRoute' => $site->shop ? [
                    'name'       => 'grp.org.shops.show.web.websites.show',
                    'parameters' => [$site->shop->organisation->slug, $site->shop->slug, $website->slug],
                ] : null,
                'data'         => WebpagePageSpeedResource::collection(IndexWebpagesPageSpeed::run($website, self::TABLE)),
            ]
        )->table(IndexWebpagesPageSpeed::make()->tableStructure($website, prefix: self::TABLE));
    }
}
