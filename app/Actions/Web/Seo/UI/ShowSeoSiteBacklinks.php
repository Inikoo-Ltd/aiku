<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Seo\GetBacklinkGap;
use App\Actions\Web\Seo\StoreSerpResult;
use App\Enums\UI\Web\SeoBacklinksTabsEnum;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Http\Resources\Web\SeoBacklinkResource;
use App\Http\Resources\Web\SeoReferringDomainResource;
use App\Models\Web\SeoBacklinkSummary;
use App\Models\Web\SeoCompetitor;
use App\Models\Web\SeoReferringDomain;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\InertiaTable\InertiaTable;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowSeoSiteBacklinks extends OrgAction
{
    use WithWebAuthorisation;

    private const int HISTORY_RUNS = 26;

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request)->withTab(SeoBacklinksTabsEnum::values());

        return $seoSite;
    }

    private static function summary(?SeoBacklinkSummary $summary): ?array
    {
        return $summary ? [
            'date'                   => $summary->date->toDateString(),
            'rank'                   => $summary->rank,
            'backlinks'              => $summary->backlinks,
            'referring_domains'      => $summary->referring_domains,
            'broken_backlinks'       => $summary->broken_backlinks,
            'new_referring_domains'  => $summary->new_referring_domains,
            'lost_referring_domains' => $summary->lost_referring_domains,
        ] : null;
    }

    private function overview(SeoSite $site, string $domain): array
    {
        $summaries = SeoBacklinkSummary::where('domain', $domain)->orderByDesc('date')->limit(self::HISTORY_RUNS)->get();

        $links = DB::table('seo_backlinks')
            ->where('seo_site_id', $site->id)
            ->where('is_own_website', false)
            ->selectRaw('COUNT(*) FILTER (WHERE lost_at IS NULL AND first_seen >= ?) AS new', [now()->subDays(IndexSeoBacklinks::RECENT_DAYS)])
            ->selectRaw('COUNT(*) FILTER (WHERE lost_at >= ?) AS lost', [now()->subDays(IndexSeoBacklinks::RECENT_DAYS)])
            ->selectRaw('COUNT(*) FILTER (WHERE lost_at IS NULL AND is_broken) AS broken')
            ->selectRaw('MAX(fetched_at) AS fetched_at')
            ->first();

        $competitors     = $site->competitors()->orderBy('domain')->get();
        $competitorLatest = SeoBacklinkSummary::query()
            ->whereIn('domain', $competitors->map(fn (SeoCompetitor $competitor) => StoreSerpResult::normaliseDomain($competitor->domain)))
            ->orderByDesc('date')
            ->get()
            ->unique('domain')
            ->keyBy('domain');

        return [
            'latest'      => self::summary($summaries->first()),
            'previous'    => self::summary($summaries->skip(1)->first()),
            'history'     => $summaries->reverse()->map(fn (SeoBacklinkSummary $summary) => self::summary($summary))->values()->all(),
            'links'       => [
                'new'        => (int) $links->new,
                'lost'       => (int) $links->lost,
                'broken'     => (int) $links->broken,
                'fetched_at' => $links->fetched_at ? substr($links->fetched_at, 0, 10) : null,
                'days'       => IndexSeoBacklinks::RECENT_DAYS,
            ],
            'competitors' => $competitors->map(fn (SeoCompetitor $competitor) => [
                'domain'  => $competitor->domain,
                'label'   => $competitor->label,
                'summary' => self::summary($competitorLatest->get(StoreSerpResult::normaliseDomain($competitor->domain))),
            ])->all(),
        ];
    }

    private function referringDomains(SeoSite $site, string $domain): mixed
    {
        $runs     = SeoBacklinkSummary::where('domain', $domain)->orderByDesc('date')->limit(2)->pluck('date');
        $newSince = $runs->count() === 2 ? Carbon::parse($runs->first())->startOfDay() : null;

        $referringDomains = IndexSeoReferringDomains::run($site, $domain, $newSince, SeoBacklinksTabsEnum::REFERRING_DOMAINS->value);

        $referringDomains->getCollection()->each(fn (SeoReferringDomain $referringDomain) => $referringDomain->setAttribute(
            'is_new',
            $newSince && $referringDomain->lost_at === null && $referringDomain->first_fetched_at->gte($newSince)
        )->setAttribute('currency_code', $site->shop?->currency?->code));

        return SeoReferringDomainResource::collection($referringDomains);
    }

    private function gap(SeoSite $site, ActionRequest $request): array
    {
        $domains = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('gap_domains', '')))));
        $result  = null;
        $error   = null;

        if ($domains) {
            try {
                $result = GetBacklinkGap::run($site, $domains);
            } catch (ValidationException $e) {
                $error = Arr::first(Arr::flatten($e->errors()));
            }
        }

        return [
            'competitors' => $site->competitors()->orderBy('domain')->pluck('domain')->all(),
            'domains'     => $domains,
            'max'         => GetBacklinkGap::MAX_DOMAINS,
            'result'      => $result,
            'error'       => $error,
        ];
    }

    private function tabProp(SeoBacklinksTabsEnum $tab, Closure $resolver): mixed
    {
        return $this->tab === $tab->value ? $resolver : Inertia::optional($resolver);
    }

    /**
     * The per-link list and the gap are Paid-only for an external site (INI-676); the summary and
     * referring domains are on every plan.
     */
    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $title  = __('Backlinks');
        $domain = $site->domain;
        $isPaid = $site->hasPaidFeatures();

        return Inertia::render(
            'Org/Web/SeoSiteBacklinks',
            [
                'breadcrumbs'  => ShowSeoSiteOverview::make()->getBreadcrumbs($site),
                'title'        => $site->domain.' · '.$title,
                'pageHead'     => [
                    'title' => $site->domain,
                    'model' => __('SEO site'),
                    'icon'  => ['icon' => ['fal', 'fa-globe'], 'title' => __('SEO site')],
                ],
                'site'         => ShowSeoSiteOverview::make()->siteHeader($site),
                'workspace'    => SeoSiteTabsEnum::workspace($site, SeoSiteTabsEnum::BACKLINKS),
                'tabs'         => [
                    'current'    => $this->tab,
                    'navigation' => SeoBacklinksTabsEnum::navigation(),
                ],
                'domain'       => $domain,
                'isConfigured' => DataForSeoClient::make() !== null,
                'fetchRoute'   => $this->canEdit ? [
                    'name'       => 'grp.models.group.seo_site.backlink_fetch.store',
                    'parameters' => [$site->id],
                ] : null,

                SeoBacklinksTabsEnum::OVERVIEW->value => $this->tabProp(
                    SeoBacklinksTabsEnum::OVERVIEW,
                    fn () => $this->overview($site, $domain)
                ),

                SeoBacklinksTabsEnum::REFERRING_DOMAINS->value => $this->tabProp(
                    SeoBacklinksTabsEnum::REFERRING_DOMAINS,
                    fn () => $this->referringDomains($site, $domain)
                ),

                SeoBacklinksTabsEnum::BACKLINKS->value => $this->tabProp(
                    SeoBacklinksTabsEnum::BACKLINKS,
                    fn () => $isPaid ? SeoBacklinkResource::collection(IndexSeoBacklinks::run($site, SeoBacklinksTabsEnum::BACKLINKS->value)) : ['paid_only' => true]
                ),

                SeoBacklinksTabsEnum::GAP->value => $this->tabProp(
                    SeoBacklinksTabsEnum::GAP,
                    fn () => $isPaid ? $this->gap($site, $request) : ['paid_only' => true]
                ),
            ]
        )->table(IndexSeoReferringDomains::make()->tableStructure(prefix: SeoBacklinksTabsEnum::REFERRING_DOMAINS->value, withShop: (bool) $site->shop))
            ->table(IndexSeoBacklinks::make()->tableStructure(prefix: SeoBacklinksTabsEnum::BACKLINKS->value))
            ->table(fn (InertiaTable $table) => $table->name('backlink_competitors')
                ->column(key: 'domain', label: __('Domain'), canBeHidden: false)
                ->column(key: 'rank', label: __('Rank'), canBeHidden: false, align: 'right')
                ->column(key: 'referring_domains', label: __('Referring domains'), canBeHidden: false, align: 'right')
                ->column(key: 'backlinks', label: __('Backlinks'), canBeHidden: false, align: 'right')
                ->column(key: 'broken_backlinks', label: __('Broken backlinks'), canBeHidden: false, align: 'right'));
    }
}
