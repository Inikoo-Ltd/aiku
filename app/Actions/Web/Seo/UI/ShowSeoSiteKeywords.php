<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 07 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Seo\GetKeywordIdeas;
use App\Actions\Web\Seo\GetSeoCannibalisation;
use App\Actions\Web\Seo\GetSeoRankingsOverview;
use App\Actions\Web\Seo\PostSerpTasks;
use App\Enums\UI\Web\SeoKeywordsTabsEnum;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Enums\Web\Seo\SeoKeywordFrequencyEnum;
use App\Enums\Web\Seo\SeoResearchScopeEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Http\Resources\Web\SeoRankingResource;
use App\Http\Resources\Web\SeoTrackedKeywordResource;
use App\Models\Helpers\Country;
use App\Models\Helpers\Language;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\InertiaTable\InertiaTable;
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

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request)->withTab(array_keys($this->subTabs($seoSite)));

        return $seoSite;
    }

    /**
     * Content briefs moved to the Content tab of our own sites (INI-715). Cannibalisation is between
     * our own domains, so only our sites have it (INI-756).
     */
    private function subTabs(SeoSite $site): array
    {
        $tabs = SeoKeywordsTabsEnum::navigation();

        return $site->ownership === SeoSiteOwnershipEnum::INTERNAL ? $tabs : Arr::except($tabs, SeoKeywordsTabsEnum::CANNIBALISATION->value);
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

                SeoKeywordsTabsEnum::CANNIBALISATION->value => $this->tabProp(
                    SeoKeywordsTabsEnum::CANNIBALISATION,
                    fn () => $site->ownership === SeoSiteOwnershipEnum::INTERNAL ? GetSeoCannibalisation::run($site) : null
                ),
            ]
        )->table(IndexSeoTrackedKeywords::make()->tableStructure(prefix: SeoKeywordsTabsEnum::TRACKED_KEYWORDS->value))
            ->table(IndexSeoRankings::make()->tableStructure(prefix: SeoKeywordsTabsEnum::RANKINGS->value))
            ->table(fn (InertiaTable $table) => $table->name('research_search_console')
                ->column(key: 'keyword', label: __('Query'), canBeHidden: false)
                ->column(key: 'impressions', label: __('Impressions'), canBeHidden: false, align: 'right')
                ->column(key: 'clicks', label: __('Clicks'), canBeHidden: false, align: 'right')
                ->column(key: 'position', label: __('Position'), canBeHidden: false, align: 'right')
                ->column(key: 'actions', label: '', canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('cannibalisation')
                ->column(key: 'keyword', label: __('Keyword'), canBeHidden: false)
                ->column(key: 'search_volume', label: __('Monthly searches'), canBeHidden: false, align: 'right')
                ->column(key: 'position', label: __('Our position'), canBeHidden: false, align: 'right')
                ->column(key: 'sibling_domain', label: __('Our other domain'), canBeHidden: false)
                ->column(key: 'sibling_position', label: __('Its position'), canBeHidden: false, align: 'right')
                ->column(key: 'traffic', label: __('Traffic at stake'), canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('rankings_competitors')
                ->column(key: 'domain', label: __('Domain'), canBeHidden: false)
                ->column(key: 'top_3', label: __('Top 3'), canBeHidden: false, align: 'right')
                ->column(key: 'top_10', label: __('Top 10'), canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('rankings_countries')
                ->column(key: 'country', label: __('Country'), canBeHidden: false)
                ->column(key: 'position', label: __('Position'), canBeHidden: false, align: 'right')
                ->column(key: 'change', label: __('Change'), canBeHidden: false, align: 'right')
                ->column(key: 'ranking_url', label: __('Ranking page'), canBeHidden: false)
                ->column(key: 'avg_monthly_searches', label: __('Monthly searches'), canBeHidden: false, align: 'right')
                ->column(key: 'serp_features', label: __('On the results page'), canBeHidden: false)
                ->column(key: 'actions', label: '', canBeHidden: false, align: 'right'));
    }
}
