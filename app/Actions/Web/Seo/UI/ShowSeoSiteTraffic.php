<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Website\UI\ShowWebsiteTraffic;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Models\Web\SeoSite;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Traffic tab of our own SEO site (INI-752): the website's Traffic page of Website analytics,
 * read from the same data, in the site's workspace.
 */
class ShowSeoSiteTraffic extends OrgAction
{
    use WithSeoSiteWorkspace;
    use WithWebAuthorisation;

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->internalWebsite($seoSite);
        $this->initialisationFromGroup(group(), $request);

        return $seoSite;
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $website = $this->internalWebsite($site);
        $traffic = ShowWebsiteTraffic::make();
        $traffic->asController($website->organisation, $website->shop, $website, $request);

        return $traffic->htmlResponse($website, $request)->with($this->workspaceProps($site, SeoSiteTabsEnum::TRAFFIC));
    }
}
