<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 07 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Crawl\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Crawl\AuditWebsite;
use App\Actions\Web\Seo\UI\ShowSeoSiteOverview;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Enums\Web\Crawl\CrawlIssueSeverityEnum;
use App\Enums\Web\Crawl\CrawlIssueTypeEnum;
use App\Enums\Web\Crawl\CrawlStateEnum;
use App\Enums\Web\Crawl\CrawlTypeEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Web\Crawl;
use App\Models\Web\CrawlPage;
use App\Models\Web\SeoSite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowSiteAudit extends OrgAction
{
    use WithWebAuthorisation;

    /**
     * The audit crawls of an SEO site: full audits of our websites, every audit crawl of an external
     * site (a Free one is capped, so never "full").
     *
     * @return Builder<Crawl>
     */
    public static function auditCrawls(SeoSite $site): Builder
    {
        return Crawl::where('seo_site_id', $site->id)
            ->where('type', CrawlTypeEnum::AUDIT)
            ->when($site->ownership === SeoSiteOwnershipEnum::INTERNAL, fn (Builder $query) => $query->where('is_full_audit', true));
    }

    public function handle(SeoSite $site): array
    {
        $audits = self::auditCrawls($site)
            ->orderByDesc('id')
            ->limit(AuditWebsite::AUDITS_KEPT)
            ->get();

        $finishedAudits = $audits->filter(fn (Crawl $crawl) => $crawl->state === CrawlStateEnum::FINISH && $crawl->health_score !== null)->values();
        $latestAudit    = $finishedAudits->first();
        $previousAudit  = $finishedAudits->get(1);
        $runningAudit   = $audits->first(fn (Crawl $crawl) => $crawl->state !== CrawlStateEnum::FINISH);
        $stoppedAudit   = $audits->first(fn (Crawl $crawl) => $crawl->state === CrawlStateEnum::FINISH && ($latestAudit === null || $crawl->id > $latestAudit->id) && $crawl->finish_reason !== 'completed');

        return [
            'running'  => $runningAudit ? [
                'state'          => $runningAudit->state->value,
                'start_at'       => $runningAudit->start_at,
                'urls_processed' => $runningAudit->urls_processed,
                'urls_found'     => $runningAudit->urls_found,
            ] : null,
            'stopped'  => $stoppedAudit ? [
                'end_at'         => $stoppedAudit->end_at,
                'finish_reason'  => $stoppedAudit->finish_reason,
                'urls_processed' => $stoppedAudit->urls_processed,
                'urls_found'     => $stoppedAudit->urls_found,
            ] : null,
            'latest'   => $latestAudit ? $this->auditSummary($latestAudit) : null,
            'previous' => $previousAudit ? $this->auditSummary($previousAudit) : null,
            'history'  => $finishedAudits->reverse()->values()->map(fn (Crawl $crawl) => [
                'end_at'       => $crawl->end_at,
                'health_score' => (float) $crawl->health_score,
                'errors'       => $crawl->number_errors,
                'warnings'     => $crawl->number_warnings,
                'notices'      => $crawl->number_notices,
            ])->all(),
            'issues'   => $latestAudit ? $this->issueSummary($latestAudit, $previousAudit) : [],
            'reviews'  => $latestAudit ? $this->aiReviews($latestAudit) : [],
        ];
    }

    private function auditSummary(Crawl $crawl): array
    {
        return [
            'id'                => $crawl->id,
            'end_at'            => $crawl->end_at,
            'finish_reason'     => $crawl->finish_reason,
            'health_score'      => (float) $crawl->health_score,
            'pages'             => $crawl->urls_processed,
            'urls_found'        => $crawl->urls_found,
            'pages_with_errors' => $crawl->pages_with_errors,
            'errors'            => $crawl->number_errors,
            'warnings'          => $crawl->number_warnings,
            'notices'           => $crawl->number_notices,
        ];
    }

    /**
     * The pages that matter most, as the AI read them after the audit (ReviewSiteAuditPagesWithAi),
     * weakest first.
     */
    private function aiReviews(Crawl $crawl): array
    {
        return CrawlPage::where('crawl_id', $crawl->id)
            ->whereNotNull('ai_review')
            ->get(['id', 'url', 'title', 'ai_review'])
            ->sortBy(fn (CrawlPage $page) => $page->ai_review['score'] ?? 0)
            ->map(fn (CrawlPage $page) => [
                'id'       => $page->id,
                'url'      => $page->url,
                'title'    => $page->title,
                'score'    => $page->ai_review['score'] ?? null,
                'summary'  => $page->ai_review['summary'] ?? '',
                'findings' => $page->ai_review['findings'] ?? [],
            ])
            ->values()
            ->all();
    }

    private function issueSummary(Crawl $latestAudit, ?Crawl $previousAudit): array
    {
        $countsByType = fn (Crawl $crawl) => DB::table('crawl_issues')
            ->where('crawl_id', $crawl->id)
            ->groupBy('type')
            ->selectRaw('type, COUNT(*) as pages')
            ->pluck('pages', 'type');

        $latestCounts   = $countsByType($latestAudit);
        $previousCounts = $previousAudit ? $countsByType($previousAudit) : collect();
        $labels         = CrawlIssueTypeEnum::labels();
        $descriptions   = CrawlIssueTypeEnum::descriptions();

        return collect(CrawlIssueTypeEnum::cases())
            ->filter(fn (CrawlIssueTypeEnum $type) => $latestCounts->has($type->value) || $previousCounts->has($type->value))
            ->map(fn (CrawlIssueTypeEnum $type) => [
                'type'           => $type->value,
                'label'          => $labels[$type->value],
                'description'    => $descriptions[$type->value],
                'severity'       => $type->severity()->value,
                'severity_rank'  => $type->severity()->rank(),
                'pages'          => (int) $latestCounts->get($type->value, 0),
                'previous_pages' => $previousAudit ? (int) $previousCounts->get($type->value, 0) : null,
            ])
            ->sortBy([['severity_rank', 'asc'], ['pages', 'desc']])
            ->values()
            ->all();
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request);

        return $seoSite;
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $title = __('Site audit');

        return Inertia::render(
            'Org/Web/SiteAudit',
            [
                'breadcrumbs' => ShowSeoSiteOverview::make()->getBreadcrumbs($site),
                'title'       => $site->domain.' · '.$title,
                'pageHead'    => [
                    'title' => $site->domain,
                    'model' => __('SEO site'),
                    'icon'  => ['icon' => ['fal', 'fa-globe'], 'title' => __('SEO site')],
                ],
                'site'        => ShowSeoSiteOverview::make()->siteHeader($site),
                'workspace'   => SeoSiteTabsEnum::workspace($site, SeoSiteTabsEnum::SITE_AUDIT),
                'website'     => [
                    'domain' => $site->domain,
                ],
                'canRunAudit' => $this->canEdit,
                'runRoute'    => [
                    'name'       => 'grp.models.group.seo_site.site_audit.store',
                    'parameters' => [$site->id],
                    'method'     => 'post',
                ],
                'routes'      => [
                    'pages'  => ['name' => 'grp.seo.sites.site_audit.pages', 'parameters' => [$site->id]],
                    'issue'  => ['name' => 'grp.seo.sites.site_audit.issue', 'parameters' => [$site->id]],
                    'export' => ['name' => 'grp.seo.sites.site_audit.export', 'parameters' => [$site->id]],
                    'crawls' => ['name' => 'grp.seo.crawler.index', 'parameters' => ['site' => $site->id]],
                ],
                'severities'  => CrawlIssueSeverityEnum::labels(),
                'audit'       => fn () => $this->handle($site),
            ]
        );
    }

    /**
     * Breadcrumbs of the site audit sub-pages: the site, then the Site audit tab.
     */
    public function getBreadcrumbs(SeoSite $site): array
    {
        return array_merge(
            ShowSeoSiteOverview::make()->getBreadcrumbs($site),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.seo.sites.site_audit',
                            'parameters' => [$site->id],
                        ],
                        'label' => __('Site audit'),
                    ],
                ],
            ]
        );
    }
}
