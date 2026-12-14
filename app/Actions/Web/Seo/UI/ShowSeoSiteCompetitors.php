<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Web\Seo\GetDomainComparison;
use App\Actions\Web\Seo\GetKeywordGap;
use App\Actions\Web\Seo\GetOrganicCompetitors;
use App\Actions\Web\Seo\StoreSerpResult;
use App\Actions\Web\Seo\StoreSeoCompetitor;
use App\Enums\UI\Web\SeoCompetitorsTabsEnum;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Models\Web\SeoCompetitor;
use App\Models\Web\SeoDomainTraffic;
use App\Models\Web\SeoSite;
use App\Models\Web\SeoTrackedKeyword;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\DataForSeo\DataForSeoException;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use App\InertiaTable\InertiaTable;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Competitors tab of an SEO site's workspace (INI-710): the competitors it is compared with,
 * suggestions, a side by side comparison and the keyword gap, for internal and external sites.
 */
class ShowSeoSiteCompetitors extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request)->withTab(SeoCompetitorsTabsEnum::values());

        return $seoSite;
    }

    private function domains(SeoSite $site): array
    {
        $suggestions = [];
        $error       = null;

        try {
            $suggestions = GetOrganicCompetitors::run($site);
        } catch (ValidationException $e) {
            $error = Arr::first(Arr::flatten($e->errors()));
        } catch (DataForSeoException $e) {
            $error = $e->getMessage();
        }

        $traffic   = $this->latestTraffic($site);
        $trafficOf = fn (string $domain) => isset($traffic[StoreSerpResult::normaliseDomain($domain)]) ? (float) $traffic[StoreSerpResult::normaliseDomain($domain)]->organic_traffic : null;

        return [
            'competitors'       => $site->competitors()
                ->orderBy('domain')
                ->get()
                ->map(fn (SeoCompetitor $competitor) => [
                    'id'             => $competitor->id,
                    'domain'         => $competitor->domain,
                    'label'          => $competitor->label,
                    'brand_terms'    => $competitor->brand_terms,
                    'search_traffic' => $trafficOf($competitor->domain),
                    'update_route'   => [
                        'name'       => 'grp.models.seo_competitor.update',
                        'parameters' => [$competitor->id],
                        'method'     => 'patch',
                    ],
                    'delete_route' => [
                        'name'       => 'grp.models.seo_competitor.delete',
                        'parameters' => [$competitor->id],
                        'method'     => 'delete',
                    ],
                ])
                ->all(),
            'ours'              => [
                'domain'         => $site->domain,
                'search_traffic' => $trafficOf($site->domain),
            ],
            'traffic_month'     => $traffic->max('month')?->toDateString(),
            'suggestions'       => $suggestions,
            'suggestions_error' => $error,
        ];
    }

    /**
     * The organic search traffic of the latest month with data for our domain and each competitor, in
     * the site's market.
     *
     * @return Collection<string, SeoDomainTraffic>
     */
    private function latestTraffic(SeoSite $site): Collection
    {
        if (!$site->country_code || !$site->language_code) {
            return collect();
        }

        $domains = collect([$site->domain, ...$site->competitors->pluck('domain')->all()])->map(fn ($domain) => StoreSerpResult::normaliseDomain($domain))->all();

        return SeoDomainTraffic::query()
            ->whereIn('domain', $domains)
            ->where('country_code', $site->country_code)
            ->where('language_code', strtolower($site->language_code))
            ->where('organic_keywords', '>', 0)
            ->orderByDesc('month')
            ->get(['domain', 'month', 'organic_traffic'])
            ->unique('domain')
            ->keyBy('domain');
    }

    /**
     * @param  callable(array<int, string>, bool): mixed  $tool
     */
    private function tool(SeoSite $site, ActionRequest $request, string $parameter, bool $runsWithoutDomains, callable $tool): array
    {
        $competitors = $site->competitors()->orderBy('domain')->pluck('domain')->all();
        $requested   = array_values(array_filter(array_map('trim', explode(',', (string) $request->query($parameter, '')))));
        $domains     = $requested ?: array_slice($competitors, 0, GetDomainComparison::MAX_DOMAINS);
        $result      = null;
        $error       = null;

        if ($requested || ($runsWithoutDomains && $domains)) {
            try {
                $result = $tool($domains, $requested !== []);
            } catch (ValidationException $e) {
                $error = Arr::first(Arr::flatten($e->errors()));
            } catch (DataForSeoException $e) {
                $error = $e->getMessage();
            }
        }

        return [
            'competitors' => $competitors,
            'domains'     => $domains,
            'max'         => GetDomainComparison::MAX_DOMAINS,
            'parameter'   => $parameter,
            'result'      => $result,
            'error'       => $error,
        ];
    }

    /**
     * The keyword gap is Paid-only for external sites (INI-676).
     */
    private function keywordGap(SeoSite $site, ActionRequest $request): array
    {
        if (!$site->hasPaidFeatures()) {
            return ['paid_only' => true];
        }

        $languageCode = strtolower($site->language_code);

        return [
            ...$this->tool($site, $request, 'gap_domains', false, fn (array $domains) => GetKeywordGap::run($site, $domains)),
            'tracked'    => SeoTrackedKeyword::where('seo_site_id', $site->id)
                ->where('country_code', $site->country_code)
                ->where('language_code', $languageCode)
                ->pluck('keyword')
                ->unique()
                ->values()
                ->all(),
            'trackRoute' => [
                'name'       => 'grp.models.group.seo_site.tracked_keyword.store',
                'parameters' => [$site->id],
            ],
            'market'     => [
                'country_code'  => $site->country_code,
                'language_code' => $languageCode,
            ],
        ];
    }

    private function tabProp(SeoCompetitorsTabsEnum $tab, Closure $resolver): mixed
    {
        return $this->tab === $tab->value ? $resolver : Inertia::optional($resolver);
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $title    = __('Competitors');
        $isUsable = $site->country_code && $site->language_code;

        return Inertia::render(
            'Org/Web/SeoSiteCompetitors',
            [
                'breadcrumbs'  => ShowSeoSiteOverview::make()->getBreadcrumbs($site),
                'title'        => $site->domain.' · '.$title,
                'pageHead'     => [
                    'title' => $site->domain,
                    'model' => __('SEO site'),
                    'icon'  => ['icon' => ['fal', 'fa-globe'], 'title' => __('SEO site')],
                ],
                'site'         => ShowSeoSiteOverview::make()->siteHeader($site),
                'workspace'    => SeoSiteTabsEnum::workspace($site, SeoSiteTabsEnum::COMPETITORS),
                'tabs'         => [
                    'current'    => $this->tab,
                    'navigation' => SeoCompetitorsTabsEnum::navigation(),
                ],
                'canEdit'      => true,
                'isUsable'     => (bool) $isUsable,
                'isConfigured' => DataForSeoClient::make() !== null,
                'addRoute'     => [
                    'name'       => 'grp.models.group.seo_site.competitor.store',
                    'parameters' => [$site->id],
                ],
                'maxCompetitors' => StoreSeoCompetitor::MAX_COMPETITORS,
                'market'       => $isUsable ? [
                    'domain'   => $site->domain,
                    'country'  => $site->country_code,
                    'language' => $site->language_code,
                ] : null,

                SeoCompetitorsTabsEnum::DOMAINS->value => $this->tabProp(
                    SeoCompetitorsTabsEnum::DOMAINS,
                    fn () => $this->domains($site)
                ),

                SeoCompetitorsTabsEnum::COMPARISON->value => $this->tabProp(
                    SeoCompetitorsTabsEnum::COMPARISON,
                    fn () => $isUsable ? $this->tool($site, $request, 'compare_domains', true, fn (array $domains, bool $fetchMissing) => GetDomainComparison::run($site, $domains, $fetchMissing)) : null
                ),

                SeoCompetitorsTabsEnum::KEYWORD_GAP->value => $this->tabProp(
                    SeoCompetitorsTabsEnum::KEYWORD_GAP,
                    fn () => $isUsable ? $this->keywordGap($site, $request) : null
                ),
            ]
        )->table(fn (InertiaTable $table) => $table->name('competitor_suggestions')
            ->column(key: 'domain', label: __('Domain'), canBeHidden: false)
            ->column(key: 'shared_keywords', label: __('Shared keywords'), tooltip: __('Keywords both domains rank for'), canBeHidden: false, align: 'right')
            ->column(key: 'average_position', label: __('Average position'), canBeHidden: false, align: 'right')
            ->column(key: 'organic_keywords', label: __('Organic keywords'), canBeHidden: false, align: 'right')
            ->column(key: 'estimated_traffic', label: __('Estimated traffic'), tooltip: __('Monthly visits from Google estimated by DataForSEO'), canBeHidden: false, align: 'right')
            ->column(key: 'actions', label: '', canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('domain_comparison')
                ->column(key: 'domain', label: __('Domain'), canBeHidden: false)
                ->column(key: 'rank', label: __('Rank'), tooltip: __('DataForSEO domain rank, 0 to 100'), canBeHidden: false, align: 'right')
                ->column(key: 'referring_domains', label: __('Referring domains'), canBeHidden: false, align: 'right')
                ->column(key: 'backlinks', label: __('Backlinks'), canBeHidden: false, align: 'right')
                ->column(key: 'organic_keywords', label: __('Organic keywords'), tooltip: __('Keywords in the top 100'), canBeHidden: false, align: 'right')
                ->column(key: 'estimated_traffic', label: __('Estimated traffic'), tooltip: __('Monthly visits from Google, estimated from positions and volumes. Not a measurement'), canBeHidden: false, align: 'right')
                ->column(key: 'top_3', label: __('Keywords in the top 3'), canBeHidden: false, align: 'right')
                ->column(key: 'top_10', label: __('Keywords in the top 10'), canBeHidden: false, align: 'right')
                ->column(key: 'intent_informational', label: __('Informational'), tooltip: __("Share of the domain's keywords with this search intent"), canBeHidden: false, align: 'right')
                ->column(key: 'intent_navigational', label: __('Navigational'), tooltip: __("Share of the domain's keywords with this search intent"), canBeHidden: false, align: 'right')
                ->column(key: 'intent_commercial', label: __('Commercial'), tooltip: __("Share of the domain's keywords with this search intent"), canBeHidden: false, align: 'right')
                ->column(key: 'intent_transactional', label: __('Transactional'), tooltip: __("Share of the domain's keywords with this search intent"), canBeHidden: false, align: 'right')
                ->column(key: 'search_traffic', label: __('Organic visits, latest month'), tooltip: __('Monthly visits from Google organic results in the latest month DataForSEO has, estimated from positions and volumes. Not a measurement'), canBeHidden: false, align: 'right')
                ->column(key: 'traffic_change', label: __('Change in 12 months'), tooltip: __('Organic visits of the latest month against the same month a year before'), canBeHidden: false, align: 'right')
                ->column(key: 'paid_traffic', label: __('Paid visits'), tooltip: __('Monthly visits from Google Ads, estimated the same way'), canBeHidden: false, align: 'right')
                ->column(key: 'fetched_at', label: __('Keywords fetched'), canBeHidden: false, align: 'right')
                ->column(key: 'traffic_fetched_at', label: __('Traffic fetched'), canBeHidden: false, align: 'right'));
    }
}
