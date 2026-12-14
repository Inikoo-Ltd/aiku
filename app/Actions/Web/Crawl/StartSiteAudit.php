<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 07 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Crawl;

use App\Actions\OrgAction;
use App\Actions\Web\Seo\WithSeoSiteAuthorisation;
use App\Enums\Web\Crawl\CrawlStateEnum;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Enums\Web\Crawl\CrawlTypeEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Web\Crawl;
use App\Models\Web\SeoSite;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

class StartSiteAudit extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * A full audit crawl of our website, or the audit crawl of an external site (capped on Free).
     */
    public function handle(SeoSite $site): Crawl
    {
        $unfinishedAudit = Crawl::where('seo_site_id', $site->id)
            ->where('type', CrawlTypeEnum::AUDIT)
            ->where('state', '!=', CrawlStateEnum::FINISH)
            ->latest('id')
            ->first();

        if ($unfinishedAudit && !AuditWebsite::closeIfAbandoned($unfinishedAudit)) {
            return $unfinishedAudit;
        }

        $crawl = $site->website && $site->ownership === SeoSiteOwnershipEnum::INTERNAL
            ? AuditWebsite::startFor($site->website, CrawlTriggerEnum::USER)
            : AuditWebsite::startForSeoSite($site, CrawlTriggerEnum::USER, request()->user());

        AuditWebsite::dispatch($crawl);

        return $crawl;
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): Crawl
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
