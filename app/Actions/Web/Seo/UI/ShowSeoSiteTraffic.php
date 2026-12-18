<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\Helpers\Dashboard\DashboardIntervalFilters;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Traits\Dashboards\WithDashboardIntervalOption;
use App\Actions\Traits\Dashboards\WithPerformanceDateResolution;
use App\Actions\Web\Seo\GetSeoGa4Traffic;
use App\Actions\Web\Website\UI\ShowWebsiteTraffic;
use App\Enums\DateIntervals\DateIntervalEnum;
use App\Enums\Helpers\Period\ComparePeriodEnum;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Helpers\ComparePeriod;
use App\InertiaTable\InertiaTable;
use App\Models\Web\SeoSite;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Traffic tab of an SEO site (INI-752): our own sites show the website's Traffic page of Website analytics,
 * read from the same data; a site without a website of ours shows the GA4 property connected on it (INI-760).
 */
class ShowSeoSiteTraffic extends OrgAction
{
    use WithDashboardIntervalOption;
    use WithPerformanceDateResolution;
    use WithSeoSiteWorkspace;
    use WithWebAuthorisation;

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request);

        return $seoSite;
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        if ($website = $site->website) {
            $traffic = ShowWebsiteTraffic::make();
            $traffic->asController($website->organisation, $website->shop, $website, $request);

            return $traffic->htmlResponse($website, $request)->with($this->workspaceProps($site, SeoSiteTabsEnum::TRAFFIC));
        }

        $userSettings = $request->user()->settings;
        $interval     = DateIntervalEnum::tryFrom(Arr::get($userSettings, 'selected_interval', 'all')) ?? DateIntervalEnum::ALL;
        $compare      = ComparePeriod::fromRequest($request, ComparePeriodEnum::PREVIOUS_PERIOD);

        [$fromDate, $toDate] = $this->resolvePerformanceDates($interval, $userSettings);

        return Inertia::render('Org/Web/SeoSiteGa4Traffic', [
            ...$this->workspaceProps($site, SeoSiteTabsEnum::TRAFFIC),
            'intervals'  => [
                'options'        => $this->dashboardIntervalOption(),
                'value'          => $interval->value,
                'range_interval' => DashboardIntervalFilters::run($interval, $userSettings),
            ],
            'settings'   => [],
            'compare'    => $compare->prop(
                $fromDate ? Carbon::parse($fromDate)->startOfDay() : null,
                $fromDate ? Carbon::parse($toDate ?? today())->startOfDay() : null,
                ComparePeriodEnum::PREVIOUS_PERIOD
            ),
            'domain'     => $site->domain,
            'connection' => [
                'connect'    => ['name' => 'grp.models.group.seo_site.ga4.connect', 'parameters' => [$site->id], 'method' => 'post'],
                'disconnect' => ['name' => 'grp.models.group.seo_site.ga4.disconnect', 'parameters' => [$site->id], 'method' => 'delete'],
            ],
            'traffic'    => fn () => GetSeoGa4Traffic::run($site, $fromDate, $toDate, $compare),
            'ga4_properties' => fn () => $request->session()->get('ga4_properties', []),
        ])
            ->table(fn (InertiaTable $table) => $table->name('ga4_channels')
                ->column(key: 'channel', label: __('Channel'), canBeHidden: false)
                ->column(key: 'sessions', label: __('Sessions'), canBeHidden: false, align: 'right')
                ->column(key: 'users', label: __('Users'), canBeHidden: false, align: 'right')
                ->column(key: 'conversions', label: __('Conversions'), canBeHidden: false, align: 'right')
                ->column(key: 'revenue', label: __('Revenue'), canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('ga4_landing_pages')
                ->column(key: 'landing_page', label: __('Landing page'), canBeHidden: false)
                ->column(key: 'sessions', label: __('Sessions'), canBeHidden: false, align: 'right')
                ->column(key: 'conversions', label: __('Conversions'), canBeHidden: false, align: 'right'));
    }
}
