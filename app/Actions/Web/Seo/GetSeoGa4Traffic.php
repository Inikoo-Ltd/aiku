<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Helpers\ComparePeriod;
use App\Models\Web\SeoGa4Day;
use App\Models\Web\SeoGa4LandingPage;
use App\Models\Web\SeoSite;
use App\Services\SearchConsole\SearchConsoleClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The Traffic tab of an SEO site without a website of ours (INI-760): its GA4 figures in the period, compared with
 * the previous period, per day, per default channel group and per landing page.
 */
class GetSeoGa4Traffic
{
    use AsObject;

    public const string ORGANIC = 'Organic Search';

    public const int TOP_PAGES = 50;

    public function handle(SeoSite $site, ?string $fromDate = null, ?string $toDate = null, ?ComparePeriod $compare = null): array
    {
        $from     = $fromDate ? Carbon::parse($fromDate)->startOfDay() : null;
        $to       = $fromDate ? Carbon::parse($toDate ?? today())->startOfDay() : null;
        $previous = $from && $compare ? $compare->range($from, $to) : null;
        $days     = fn (?Carbon $from, ?Carbon $to) => $this->days($site, $from, $to);

        return [
            'is_connected'          => (bool) $site->ga4_property,
            'property'              => $site->ga4_property,
            'service_account_email' => $site->ga4_property ? null : SearchConsoleClient::serviceAccountEmail($site),
            'latest_day'            => SeoGa4Day::where('seo_site_id', $site->id)->max('date'),
            'totals'                => $this->totals($days($from, $to)),
            'comparison'            => $previous ? [
                ...$this->totals($days($previous[0], $previous[1])),
                'from'  => $previous[0]->toDateString(),
                'to'    => $previous[1]->toDateString(),
                'label' => $compare->label(),
            ] : null,
            'daily'                 => $days($from, $to)
                ->groupBy('date')->orderBy('date')
                ->selectRaw('date, SUM(sessions) as sessions, SUM(sessions) FILTER (WHERE channel = ?) as organic_sessions', [self::ORGANIC])
                ->get()
                ->map(fn ($day) => ['day' => $day->date->toDateString(), 'sessions' => (int) $day->sessions, 'organic_sessions' => (int) $day->organic_sessions])
                ->all(),
            'channels'              => $days($from, $to)
                ->groupBy('channel')->orderByDesc('sessions')
                ->selectRaw('channel, SUM(sessions) as sessions, SUM(users) as users, SUM(conversions) as conversions, SUM(revenue) as revenue')
                ->get()
                ->map(fn ($row) => ['channel' => $row->channel, 'sessions' => (int) $row->sessions, 'users' => (int) $row->users, 'conversions' => (float) $row->conversions, 'revenue' => (float) $row->revenue])
                ->all(),
            'landing_pages'         => SeoGa4LandingPage::where('seo_site_id', $site->id)
                ->when($from, fn ($query) => $query->whereBetween('date', [$from->toDateString(), $to->toDateString()]))
                ->groupBy('landing_page')->orderByDesc('sessions')->limit(self::TOP_PAGES)
                ->selectRaw('landing_page, SUM(sessions) as sessions, SUM(conversions) as conversions')
                ->get()
                ->map(fn ($row) => ['landing_page' => $row->landing_page, 'sessions' => (int) $row->sessions, 'conversions' => (float) $row->conversions])
                ->all(),
        ];
    }

    /**
     * Organic sessions and conversions of the last 28 days, for the audit snapshot; null when GA4 is not connected.
     *
     * @return array{organic_sessions: int, organic_conversions: float, sessions: int}|null
     */
    public static function lastDays(SeoSite $site, int $days = 28): ?array
    {
        if (!$site->ga4_property) {
            return null;
        }

        $row = SeoGa4Day::where('seo_site_id', $site->id)->where('date', '>=', today()->subDays($days)->toDateString())
            ->selectRaw('SUM(sessions) as sessions, SUM(sessions) FILTER (WHERE channel = ?) as organic_sessions, SUM(conversions) FILTER (WHERE channel = ?) as organic_conversions', [self::ORGANIC, self::ORGANIC])
            ->first();

        return ['organic_sessions' => (int) $row?->organic_sessions, 'organic_conversions' => (float) $row?->organic_conversions, 'sessions' => (int) $row?->sessions];
    }

    private function days(SeoSite $site, ?Carbon $from, ?Carbon $to): Builder
    {
        return SeoGa4Day::where('seo_site_id', $site->id)
            ->when($from, fn ($query) => $query->whereBetween('date', [$from->toDateString(), $to->toDateString()]));
    }

    private function totals(Builder $days): array
    {
        $row = $days->selectRaw('COUNT(DISTINCT date) as days, SUM(sessions) as sessions, SUM(users) as users, SUM(new_users) as new_users, SUM(engaged_sessions) as engaged_sessions, SUM(conversions) as conversions, SUM(revenue) as revenue, SUM(sessions) FILTER (WHERE channel = ?) as organic_sessions', [self::ORGANIC])->first();

        return [
            'days_with_data'   => (int) $row?->days,
            'sessions'         => (int) $row?->sessions,
            'users'            => (int) $row?->users,
            'new_users'        => (int) $row?->new_users,
            'engaged_sessions' => (int) $row?->engaged_sessions,
            'conversions'      => (float) $row?->conversions,
            'revenue'          => (float) $row?->revenue,
            'organic_sessions' => (int) $row?->organic_sessions,
        ];
    }
}
