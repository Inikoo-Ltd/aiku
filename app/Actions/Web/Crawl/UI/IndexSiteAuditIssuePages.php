<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 07 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Crawl\UI;

use App\Actions\OrgAction;
use App\Actions\Web\Crawl\AskWebmastersToFixSiteAuditIssue;
use App\Models\Tasks\StaffTask;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Enums\Web\Crawl\CrawlIssueTypeEnum;
use App\Enums\Web\Crawl\CrawlStateEnum;
use App\Http\Resources\Web\SiteAuditIssuePageResource;
use App\InertiaTable\InertiaTable;
use App\Models\Web\Crawl;
use App\Models\Web\CrawlIssue;
use App\Models\Web\SeoSite;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;

class IndexSiteAuditIssuePages extends OrgAction
{
    use WithWebAuthorisation;

    private CrawlIssueTypeEnum $issueType;

    private ?Crawl $audit = null;

    private SeoSite $site;

    public function handle(Crawl $audit, CrawlIssueTypeEnum $issueType, ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where('crawl_pages.url', 'ilike', '%'.addcslashes(strip_tags($value), '%_\\').'%');
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        return QueryBuilder::for(CrawlIssue::class)
            ->join('crawl_pages', 'crawl_pages.id', '=', 'crawl_issues.crawl_page_id')
            ->leftJoin('webpages', 'webpages.id', '=', 'crawl_pages.webpage_id')
            ->where('crawl_issues.crawl_id', $audit->id)
            ->where('crawl_issues.type', $issueType->value)
            ->defaultSort(AllowedSort::field('-inlinks', 'crawl_pages.inlinks'))
            ->select([
                'crawl_issues.id',
                'crawl_issues.details',
                'crawl_pages.url',
                'crawl_pages.status_code',
                'crawl_pages.inlinks',
                'crawl_pages.response_ms',
                'crawl_pages.title',
                'crawl_pages.is_in_sitemap',
                'webpages.slug as webpage_slug',
                'webpages.code as webpage_code',
            ])
            ->allowedSorts([
                AllowedSort::field('url', 'crawl_pages.url'),
                AllowedSort::field('status_code', 'crawl_pages.status_code'),
                AllowedSort::field('inlinks', 'crawl_pages.inlinks'),
                AllowedSort::field('response_ms', 'crawl_pages.response_ms'),
            ])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('page'), __('pages')])
                ->withEmptyState([
                    'title' => __('No page has this issue in the latest audit'),
                ])
                ->column(key: 'url', label: __('URL'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'webpage_code', label: __('Webpage'))
                ->column(key: 'status_code', label: __('Status'), sortable: true, align: 'right')
                ->column(key: 'inlinks', label: __('Internal links in'), tooltip: __('Links from other crawled pages of this website'), sortable: true, align: 'right')
                ->column(key: 'details', label: __('Details'))
                ->defaultSort('-inlinks');
        };
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function asController(SeoSite $seoSite, string $issueType, ActionRequest $request): LengthAwarePaginator
    {
        $this->issueType = CrawlIssueTypeEnum::tryFrom($issueType) ?? abort(404);
        $this->site      = $seoSite;
        $this->initialisationFromGroup(group(), $request);

        $this->audit = $this->latestAudit($seoSite);
        abort_unless($this->audit, 404);

        return $this->handle($this->audit, $this->issueType);
    }

    public function latestAudit(SeoSite $site): ?Crawl
    {
        return ShowSiteAudit::auditCrawls($site)
            ->where('state', CrawlStateEnum::FINISH)
            ->whereNotNull('health_score')
            ->latest('id')
            ->first();
    }

    public function htmlResponse(LengthAwarePaginator $issuePages, ActionRequest $request): Response
    {
        $title = CrawlIssueTypeEnum::labels()[$this->issueType->value];

        return Inertia::render(
            'Org/Web/SiteAuditIssuePages',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => $title,
                'pageHead'    => [
                    'icon'  => [
                        'icon'  => ['fal', 'fa-clipboard-check'],
                        'title' => __('Site audit'),
                    ],
                    'title' => $title,
                    'meta'  => [
                        [
                            'key'   => 'audited_at',
                            'label' => __('Audit finished :date', ['date' => $this->audit->end_at?->diffForHumans()]),
                        ],
                    ],
                ],
                'issueType'   => $this->issueType->value,
                // Only our own websites have webmasters to ask
                'askToFixRoute' => $this->canEdit && $this->audit->website_id ? [
                    'name'       => 'grp.models.website.site_audit.ask_to_fix',
                    'parameters' => [$this->audit->website_id, $this->issueType->value],
                    'method'     => 'post',
                ] : null,
                'openTask'    => $this->audit->website_id ? StaffTask::open()->where('data->kind', AskWebmastersToFixSiteAuditIssue::TASK_KIND)->where('data->website_id', $this->audit->website_id)->where('data->issue_type', $this->issueType->value)->value('id') : null,
                'webpageParameters' => self::webpageParameters($this->site),
                'severity'    => $this->issueType->severity()->value,
                'description' => CrawlIssueTypeEnum::descriptions()[$this->issueType->value],
                'data'        => SiteAuditIssuePageResource::collection($issuePages),
            ]
        )->table($this->tableStructure());
    }

    /**
     * Organisation, shop and website of our own site, for the links to its webpages; none for an external site.
     *
     * @return array<int, string>|null
     */
    public static function webpageParameters(SeoSite $site): ?array
    {
        $website = $site->website;

        return $website && $site->shop ? [$site->shop->organisation->slug, $site->shop->slug, $website->slug] : null;
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            ShowSiteAudit::make()->getBreadcrumbs($this->site),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.seo.sites.site_audit.issue',
                            'parameters' => [$this->site->id, $this->issueType->value],
                        ],
                        'label' => CrawlIssueTypeEnum::labels()[$this->issueType->value],
                    ],
                ],
            ]
        );
    }
}
