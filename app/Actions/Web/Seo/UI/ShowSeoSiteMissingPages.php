<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Crawl\AuditWebsite;
use App\Actions\Web\WebsiteNotFoundPath\PruneWebsiteNotFoundPaths;
use App\Actions\Web\WebsiteNotFoundPath\UI\IndexWebsiteNotFoundPaths;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Http\Resources\Web\WebsiteNotFoundPathResource;
use App\Models\Web\SeoSite;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Missing pages tab of our own SEO site: the paths visitors opened that have no page (INI-715).
 */
class ShowSeoSiteMissingPages extends OrgAction
{
    use WithSeoSiteWorkspace;
    use WithWebAuthorisation;

    private const string TABLE = 'missing_pages';

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->internalWebsite($seoSite);
        $this->initialisationFromGroup(group(), $request);

        return $seoSite;
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $website = $this->internalWebsite($site);
        $index   = IndexWebsiteNotFoundPaths::make();

        return Inertia::render(
            'Org/Web/SeoSiteMissingPages',
            [
                ...$this->workspaceProps($site, SeoSiteTabsEnum::MISSING_PAGES),
                self::TABLE => [
                    'table'          => WebsiteNotFoundPathResource::collection($index->handle($website, self::TABLE)),
                    'website'        => [
                        'id'     => $website->id,
                        'domain' => $website->domain,
                        'url'    => AuditWebsite::publicBaseUrl($website),
                        'shop'   => $site->shop?->slug,
                    ],
                    'retention_days' => PruneWebsiteNotFoundPaths::RETENTION_DAYS,
                    'can_edit'       => $this->canEdit,
                ],
            ]
        )->table($index->tableStructure($website, self::TABLE));
    }
}
