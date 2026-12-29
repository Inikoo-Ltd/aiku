<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\Web\Seo\ToggleSeoReportSubscription;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Web\Seo\CompareSeoAudits;
use App\Actions\Web\Seo\FetchSeoPageSpeed;
use App\Actions\Web\Seo\GetSeoAuditSummary;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Web\SeoAudit;
use App\Models\Web\SeoAuditScore;
use App\Models\Web\SeoSite;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Overview of an SEO site (INI-687): the three scores and the figures of one audit snapshot,
 * compared with an earlier snapshot. Everything is read from what the audits stored.
 */
class ShowSeoSiteOverview extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request);

        return $seoSite;
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $audits = $site->audits()->where('state', SeoAuditStateEnum::COMPLETED)->orderByDesc('id')->get(['id', 'user_id', 'finished_at', 'cost', 'formula_version']);

        $audit    = $audits->firstWhere('id', (int) $request->query('audit')) ?? $audits->first();
        $previous = $audit ? ($audits->firstWhere('id', (int) $request->query('compare')) ?? $audits->first(fn (SeoAudit $a) => $a->id < $audit->id)) : null;

        $audit    = $audit ? SeoAudit::with('scores')->find($audit->id) : null;
        $previous = $previous ? SeoAudit::with('scores')->find($previous->id) : null;

        $comparison = $audit && $previous ? CompareSeoAudits::run($audit, $previous) : null;

        return Inertia::render('Org/Web/SeoSiteOverview', [
            'breadcrumbs' => $this->getBreadcrumbs($site),
            'title'       => $site->domain,
            'pageHead'    => [
                'title' => $site->domain,
                'model' => __('SEO site'),
                'icon'  => ['icon' => ['fal', 'fa-globe'], 'title' => __('SEO site')],
            ],
            'site'        => $this->siteHeader($site),
            'tabs'        => SeoSiteTabsEnum::workspace($site, SeoSiteTabsEnum::OVERVIEW),
            'audits'      => $audits->map(fn (SeoAudit $a) => ['id' => $a->id, 'date' => $a->finished_at, 'cost' => $a->cost !== null ? (float) $a->cost : null, 'scheduled' => $a->user_id === null])->values(),
            'audit'       => $audit ? [
                'id'              => $audit->id,
                'date'            => $audit->finished_at,
                'formula_version' => $audit->formula_version,
                'figures'         => $audit->figures,
                'summary'         => GetSeoAuditSummary::run($audit, $previous),
                'chrome_answered' => FetchSeoPageSpeed::chromeAnswered($audit->id),
                'scores'          => $audit->scores->mapWithKeys(fn (SeoAuditScore $score) => [$score->score_key => $this->score($score, $previous)]),
            ] : null,
            'comparison'  => $comparison,
            'routes'      => [
                'self'      => ['name' => 'grp.seo.sites.show', 'parameters' => [$site->id]],
                'portfolio' => ['name' => 'grp.seo.sites.index', 'parameters' => []],
                'pdf'       => $audit ? ['name' => 'grp.seo.sites.audit_pdf', 'parameters' => array_filter(['seoSite' => $site->id, 'seoAudit' => $audit->id, 'compare' => $previous?->id])] : null,
            ],
        ])->table(fn (InertiaTable $table) => $table->name('positioning')
            ->column(key: 'domain', label: __('Domain'), canBeHidden: false)
            ->column(key: 'keywords', label: __('Keywords'), align: 'right', canBeHidden: false)
            ->column(key: 'estimated_traffic', label: __('Est. traffic'), align: 'right', canBeHidden: false)
            ->column(key: 'top_10', label: __('Top 10'), align: 'right', canBeHidden: false)
            ->column(key: 'referring_main_domains', label: __('Ref. main domains'), align: 'right', canBeHidden: false)
            ->column(key: 'ai_mentions', label: __('AI mentions'), align: 'right', canBeHidden: false)
            ->column(key: 'ai_overview_keywords', label: __('AI Overview citations'), align: 'right', canBeHidden: false))
            ->table(function (InertiaTable $table) use ($audit, $comparison) {
                $table->name('all_figures')
                    ->column(key: 'figure', label: __('Figure'), canBeHidden: false)
                    ->column(key: 'current', label: $audit?->finished_at ? GetSeoAuditSummary::date($audit->finished_at->toDateString()) : __('This audit'), align: 'right', canBeHidden: false);

                if ($comparison) {
                    $table->column(key: 'previous', label: $comparison['previous_date'] ? GetSeoAuditSummary::date($comparison['previous_date']) : __('Previous'), align: 'right', canBeHidden: false)
                        ->column(key: 'change', label: __('Change'), align: 'right', canBeHidden: false);
                }
            });
    }

    /**
     * What the workspace header of every tab shows of the site (INI-709).
     */
    public function siteHeader(SeoSite $site): array
    {
        return [
            'id'           => $site->id,
            'domain'       => $site->domain,
            'ownership'    => $site->ownership->value,
            'status'       => $site->status->value,
            'plan'         => $site->plan?->value,
            'country_code' => $site->country_code,
            'competitors'  => $site->competitors()->pluck('domain'),
            'report_subscription' => request()->user() ? [
                'is_subscribed' => ToggleSeoReportSubscription::isSubscribed(request()->user(), $site),
                'route'         => ['name' => 'grp.models.group.seo_site.report_subscription.toggle', 'parameters' => [$site->id]],
            ] : null,
        ];
    }

    public function score(SeoAuditScore $score, ?SeoAudit $previous): array
    {
        $before = $previous?->scores->firstWhere('score_key', $score->score_key);

        return [
            'score'          => $score->score !== null ? (float) $score->score : null,
            'previous_score' => $before?->score !== null ? (float) $before->score : null,
            'band'           => $score->band,
            'gate'           => $score->gate,
            'margin'         => $score->margin !== null ? (float) $score->margin : null,
            'components'     => array_map(fn (array $component) => isset($component['group']) ? [...$component, 'label' => __(ucfirst(str_replace('_', ' ', $component['group'])))] : $component, $score->components ?? []),
            'missing'        => $score->missing,
            'benchmark'      => $score->benchmark,
            'details'        => $score->details,
            'issues_route'   => isset($score->details['crawl_id']) ? ['name' => 'grp.seo.crawler.show', 'parameters' => [$score->details['crawl_id']]] : null,
        ];
    }

    public function getBreadcrumbs(SeoSite $site): array
    {
        return [
            ...ShowSeoPortfolio::make()->getBreadcrumbs(),
            [
                'type'   => 'simple',
                'simple' => [
                    'route' => ['name' => 'grp.seo.sites.show', 'parameters' => [$site->id]],
                    'label' => $site->domain,
                ],
            ],
        ];
    }
}
