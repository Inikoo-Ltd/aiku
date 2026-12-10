<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 07 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Seo\GenerateSeoContentBrief;
use App\Actions\Web\Seo\GetKeywordIdeas;
use App\Actions\Web\Seo\GetSeoRankingsOverview;
use App\Actions\Web\Seo\PostSerpTasks;
use App\Enums\UI\Web\SeoKeywordsTabsEnum;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Enums\Web\Seo\SeoContentBriefStateEnum;
use App\Enums\Web\Seo\SeoKeywordFrequencyEnum;
use App\Enums\Web\Seo\SeoResearchScopeEnum;
use App\Http\Resources\Web\SeoRankingResource;
use App\Http\Resources\Web\SeoTrackedKeywordResource;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Country;
use App\Models\Helpers\Language;
use App\Models\Web\SeoContentBrief;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Keywords tab of an SEO site's workspace (INI-711): keyword research, tracked keywords with
 * their tags, and for our own sites the rankings and content briefs, which move with INI-711 step 2
 * and INI-715.
 */
class ShowSeoSiteKeywords extends OrgAction
{
    use WithWebAuthorisation;

    private const int SEARCH_CONSOLE_DAYS = 90;

    private const int SEARCH_CONSOLE_ROWS = 50;

    private const int CONTENT_BRIEFS = 50;

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request)->withTab(array_keys($this->subTabs($seoSite)));

        return $seoSite;
    }

    /**
     * Content briefs still read a shop, so only our own sites have them for now (INI-715).
     */
    private function subTabs(SeoSite $site): array
    {
        return $site->shop ? SeoKeywordsTabsEnum::navigation() : SeoKeywordsTabsEnum::navigationOnly([SeoKeywordsTabsEnum::RESEARCH->value, SeoKeywordsTabsEnum::TRACKED_KEYWORDS->value, SeoKeywordsTabsEnum::RANKINGS->value]);
    }

    /**
     * @return array{seed: string, url: string, scope: string, country_code: string, language_code: string}
     */
    public function researchQuery(SeoSite $site, ActionRequest $request): array
    {
        $url = Str::limit((string) $request->query('url', ''), 2048, '');

        return [
            'seed'          => Str::limit((string) $request->query('seed', ''), 1000, ''),
            'url'           => $url,
            'scope'         => (SeoResearchScopeEnum::tryFrom((string) $request->query('scope')) ?? SeoResearchScopeEnum::guess($url))->value,
            'country_code'  => strtoupper((string) $request->query('country_code', $site->country_code ?? '')),
            'language_code' => strtolower((string) $request->query('language_code', $site->language_code ?? '')),
        ];
    }

    public function research(SeoSite $site, array $query): ?array
    {
        $seedKeywords = array_values(array_filter(array_map('trim', preg_split('/[,\n]+/', $query['seed']))));

        if ($seedKeywords === [] && $query['url'] === '') {
            return null;
        }

        $keywordData = ['ideas' => [], 'error' => null];

        try {
            $keywordData = [...GetKeywordIdeas::run($site, $seedKeywords, $query['url'] ?: null, $query['country_code'], $query['language_code'], SeoResearchScopeEnum::from($query['scope'])), 'error' => null];
        } catch (ValidationException $e) {
            $keywordData['error'] = Arr::first(Arr::flatten($e->errors()));
        }

        $trackedKeys = $site->trackedKeywords()
            ->where('country_code', $query['country_code'])
            ->where('language_code', $query['language_code'])
            ->pluck('keyword')
            ->flip();

        return [
            'keyword_data'   => [
                ...$keywordData,
                'ideas' => array_map(fn (array $idea) => [...$idea, 'is_tracked' => $trackedKeys->has($idea['keyword'])], $keywordData['ideas']),
            ],
            'search_console' => $this->searchConsoleQueries($site, $seedKeywords, $trackedKeys->all()),
        ];
    }

    private function searchConsoleQueries(SeoSite $site, array $seedKeywords, array $trackedKeys): array
    {
        if (!$site->website || $seedKeywords === []) {
            return [];
        }

        return DB::connection('aiku_no_sticky')->table('search_console_page_queries')
            ->where('website_id', $site->website->id)
            ->where('date', '>=', now()->subDays(self::SEARCH_CONSOLE_DAYS)->toDateString())
            ->where(function ($query) use ($seedKeywords) {
                foreach ($seedKeywords as $seedKeyword) {
                    $query->orWhere('query', 'ilike', '%'.addcslashes(Str::lower($seedKeyword), '%_\\').'%');
                }
            })
            ->groupBy('query')
            ->select('query')
            ->selectRaw('SUM(clicks) as clicks')
            ->selectRaw('SUM(impressions) as impressions')
            ->selectRaw('ROUND(SUM(position * impressions) / NULLIF(SUM(impressions), 0), 1) as position')
            ->orderByDesc('impressions')
            ->limit(self::SEARCH_CONSOLE_ROWS)
            ->get()
            ->map(fn ($row) => [
                'keyword'     => $row->query,
                'clicks'      => (int) $row->clicks,
                'impressions' => (int) $row->impressions,
                'position'    => $row->position !== null ? (float) $row->position : null,
                'is_tracked'  => array_key_exists($row->query, $trackedKeys),
            ])
            ->all();
    }

    /**
     * Rank tracking is a DataForSEO cost per keyword, so an external site has it on the Paid plan only (INI-676).
     */
    private function rankings(SeoSite $site): array
    {
        if (!$site->hasPaidFeatures()) {
            return ['paid_only' => true];
        }

        return [
            ...GetSeoRankingsOverview::run($site),
            'domain'       => $site->domain,
            'isConfigured' => DataForSeoClient::make() !== null,
            'depths'       => [
                'weekly' => PostSerpTasks::WEEKLY_DEPTH,
                'daily'  => PostSerpTasks::DAILY_DEPTH,
            ],
            'costPerPage'  => PostSerpTasks::COST_PER_PAGE,
            'checkNow'     => $this->checkNow($site),
            'table'        => SeoRankingResource::collection(IndexSeoRankings::run($site, SeoKeywordsTabsEnum::RANKINGS->value)),
        ];
    }

    /**
     * @return array{keywords: int, cost: float, route: array{name: string, parameters: array<int, int>}}|null
     */
    private function checkNow(SeoSite $site): ?array
    {
        if (!$this->canEdit) {
            return null;
        }

        return [
            ...PostSerpTasks::make()->requestable($site),
            'route' => [
                'name'       => 'grp.models.group.seo_site.keyword_checks.store',
                'parameters' => [$site->id],
            ],
        ];
    }

    private function contentBriefs(Shop $shop): array
    {
        return [
            'results'      => GenerateSeoContentBrief::RESULTS,
            'isConfigured' => DataForSeoClient::make() !== null,
            'storeRoute'   => $this->canEdit ? [
                'name'       => 'grp.models.shop.seo.content_brief.store',
                'parameters' => [$shop->id],
            ] : null,
            'briefs'       => $shop->seoContentBriefs()
                ->with('requestedBy:id,contact_name,username')
                ->latest('created_at')
                ->limit(self::CONTENT_BRIEFS)
                ->get()
                ->map(fn (SeoContentBrief $brief) => [
                    'id'            => $brief->id,
                    'keyword'       => $brief->keyword,
                    'country_code'  => $brief->country_code,
                    'language_code' => $brief->language_code,
                    'state'         => $brief->state === SeoContentBriefStateEnum::PENDING && !$brief->isBeingWritten() ? SeoContentBriefStateEnum::FAILED->value : $brief->state->value,
                    'error'         => $brief->state === SeoContentBriefStateEnum::PENDING && !$brief->isBeingWritten() ? __('The brief was not finished. Write it again.') : $brief->error,
                    'title'         => Arr::get($brief->brief ?? [], 'title'),
                    'pages_read'    => Arr::get($brief->stats ?? [], 'pages_read'),
                    'median_words'  => Arr::get($brief->stats ?? [], 'median_words'),
                    'requested_by'  => $brief->requestedBy?->contact_name ?? $brief->requestedBy?->username,
                    'created_at'    => $brief->created_at?->toIso8601String(),
                    'show_route'    => ['name' => 'grp.json.seo_content_brief.show', 'parameters' => [$brief->id]],
                    'retry_route'   => $this->canEdit ? ['name' => 'grp.models.seo_content_brief.retry', 'parameters' => [$brief->id]] : null,
                    'delete_route'  => $this->canEdit ? ['name' => 'grp.models.seo_content_brief.delete', 'parameters' => [$brief->id]] : null,
                ])
                ->all(),
        ];
    }

    /**
     * The shop's tags with how many keywords carry each, and the result-page features seen in the
     * latest checks with how many keywords show them and how many show our website in them.
     *
     * @return array{tags: array<int, array<string, mixed>>, serp_features: array<int, array{value: string, keywords: int, ours: int}>}
     */
    private function keywordFilterOptions(SeoSite $site): array
    {
        $tags = $site->keywordTags()
            ->leftJoin('seo_keyword_tag_keyword', 'seo_keyword_tag_keyword.tag_id', '=', 'seo_keyword_tags.id')
            ->groupBy('seo_keyword_tags.id', 'seo_keyword_tags.name')
            ->orderBy('seo_keyword_tags.name')
            ->select('seo_keyword_tags.id', 'seo_keyword_tags.name')
            ->selectRaw('COUNT(seo_keyword_tag_keyword.keyword) as keywords')
            ->get()
            ->map(fn ($tag) => [
                'id'           => $tag->id,
                'name'         => $tag->name,
                'keywords'     => (int) $tag->keywords,
                'update_route' => ['name' => 'grp.models.seo_keyword_tag.update', 'parameters' => [$tag->id], 'method' => 'patch'],
                'delete_route' => ['name' => 'grp.models.seo_keyword_tag.delete', 'parameters' => [$tag->id], 'method' => 'delete'],
            ])
            ->all();

        $serpFeatures = DB::table('seo_tracked_keywords')
            ->crossJoin(DB::raw("jsonb_array_elements_text(COALESCE(seo_tracked_keywords.serp_features, '[]'::jsonb)) as feature"))
            ->where('seo_tracked_keywords.seo_site_id', $site->id)
            ->where('seo_tracked_keywords.is_active', true)
            ->groupBy('feature')
            ->select('feature')
            ->selectRaw('COUNT(DISTINCT seo_tracked_keywords.keyword) as keywords')
            ->selectRaw("COUNT(DISTINCT seo_tracked_keywords.keyword) FILTER (WHERE jsonb_exists(COALESCE(seo_tracked_keywords.serp_features_owned, '[]'::jsonb), feature)) as ours")
            ->orderByDesc('keywords')
            ->get()
            ->map(fn ($row) => ['value' => $row->feature, 'keywords' => (int) $row->keywords, 'ours' => (int) $row->ours])
            ->all();

        return ['tags' => $tags, 'serp_features' => $serpFeatures];
    }

    private function tabProp(SeoKeywordsTabsEnum $tab, Closure $resolver): mixed
    {
        return $this->tab === $tab->value ? $resolver : Inertia::optional($resolver);
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $title = __('Keywords');
        $query = $this->researchQuery($site, $request);
        $shop  = $site->shop;

        return Inertia::render(
            'Org/Web/SeoSiteKeywords',
            [
                'breadcrumbs' => ShowSeoSiteOverview::make()->getBreadcrumbs($site),
                'title'       => $site->domain.' · '.$title,
                'pageHead'    => [
                    'title' => $site->domain,
                    'model' => __('SEO site'),
                    'icon'  => ['icon' => ['fal', 'fa-globe'], 'title' => __('SEO site')],
                ],
                'site'        => ShowSeoSiteOverview::make()->siteHeader($site),
                'workspace'   => SeoSiteTabsEnum::workspace($site, SeoSiteTabsEnum::KEYWORDS),
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => $this->subTabs($site),
                ],
                'canEdit'     => $this->canEdit,
                'routes'      => [
                    'track'          => [
                        'name'       => 'grp.models.group.seo_site.tracked_keyword.store',
                        'parameters' => [$site->id],
                        'method'     => 'post',
                    ],
                    'bulkTrack'      => [
                        'name'       => 'grp.models.group.seo_site.tracked_keywords.bulk_store',
                        'parameters' => [$site->id],
                        'method'     => 'post',
                    ],
                    'bulkDelete'     => [
                        'name'       => 'grp.models.group.seo_site.tracked_keywords.delete',
                        'parameters' => [$site->id],
                        'method'     => 'delete',
                    ],
                    'storeTag'       => [
                        'name'       => 'grp.models.group.seo_site.keyword_tag.store',
                        'parameters' => [$site->id],
                        'method'     => 'post',
                    ],
                    'assignTags'     => [
                        'name'       => 'grp.models.group.seo_site.keyword_tags.assign',
                        'parameters' => [$site->id],
                        'method'     => 'post',
                    ],
                ],
                'keywordFilters' => fn () => $this->keywordFilterOptions($site),
                'options'     => [
                    'countries'   => Country::orderBy('name')->get(['code', 'name'])->map(fn (Country $country) => ['value' => $country->code, 'label' => $country->name])->all(),
                    'languages'   => Language::orderBy('name')->get(['code', 'name'])->map(fn (Language $language) => ['value' => $language->code, 'label' => $language->name])->all(),
                    'frequencies' => collect(SeoKeywordFrequencyEnum::labels())->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
                    'scopes'      => collect(SeoResearchScopeEnum::labels())->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
                ],
                'query'       => $query,

                SeoKeywordsTabsEnum::RESEARCH->value => $this->tabProp(
                    SeoKeywordsTabsEnum::RESEARCH,
                    fn () => $this->research($site, $query)
                ),

                SeoKeywordsTabsEnum::TRACKED_KEYWORDS->value => $this->tabProp(
                    SeoKeywordsTabsEnum::TRACKED_KEYWORDS,
                    fn () => SeoTrackedKeywordResource::collection(IndexSeoTrackedKeywords::run($site, SeoKeywordsTabsEnum::TRACKED_KEYWORDS->value))
                ),

                SeoKeywordsTabsEnum::RANKINGS->value => $this->tabProp(
                    SeoKeywordsTabsEnum::RANKINGS,
                    fn () => $this->rankings($site)
                ),

                SeoKeywordsTabsEnum::CONTENT_BRIEFS->value => $this->tabProp(
                    SeoKeywordsTabsEnum::CONTENT_BRIEFS,
                    fn () => $shop ? $this->contentBriefs($shop) : null
                ),
            ]
        )->table(IndexSeoTrackedKeywords::make()->tableStructure(prefix: SeoKeywordsTabsEnum::TRACKED_KEYWORDS->value))
            ->table(IndexSeoRankings::make()->tableStructure(prefix: SeoKeywordsTabsEnum::RANKINGS->value));
    }
}
