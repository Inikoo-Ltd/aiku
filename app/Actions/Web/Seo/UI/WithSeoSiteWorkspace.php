<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Web\SeoSite;
use App\Models\Web\Website;

/**
 * The header, breadcrumbs and workspace tabs of a page of an SEO site's workspace (INI-715).
 */
trait WithSeoSiteWorkspace
{
    /**
     * The website of our own site; the internal-only tabs have no page for an external one.
     */
    protected function internalWebsite(SeoSite $site): Website
    {
        abort_unless($site->ownership === SeoSiteOwnershipEnum::INTERNAL && $site->website, 404);

        return $site->website;
    }

    protected function workspaceProps(SeoSite $site, SeoSiteTabsEnum $tab): array
    {
        return [
            'breadcrumbs' => ShowSeoSiteOverview::make()->getBreadcrumbs($site),
            'title'       => $site->domain.' · '.$tab->blueprint()['title'],
            'pageHead'    => [
                'title' => $site->domain,
                'model' => __('SEO site'),
                'icon'  => ['icon' => ['fal', 'fa-globe'], 'title' => __('SEO site')],
            ],
            'site'        => ShowSeoSiteOverview::make()->siteHeader($site),
            'workspace'   => SeoSiteTabsEnum::workspace($site, $tab),
        ];
    }
}
