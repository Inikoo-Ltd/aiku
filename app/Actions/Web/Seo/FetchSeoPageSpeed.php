<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoApiRequest;
use App\Models\Web\SeoPageSpeed;
use App\Models\Web\SeoSite;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * PageSpeed Insights of an SEO site's home page on mobile and desktop (INI-683): one free Google
 * request per device gives the Lighthouse performance score and the Core Web Vitals of real
 * Chrome users. A device fetched in the last `FRESH_DAYS` days is not fetched again.
 */
class FetchSeoPageSpeed
{
    use AsObject;

    public const array STRATEGIES = ['mobile', 'desktop'];

    private const string ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /**
     * @return array<string, string> per device: stored, fresh or the error
     */
    public function handle(SeoSite $site, int $freshDays = RunSeoAudit::FRESH_DAYS): array
    {
        $url     = 'https://'.$site->domain.'/';
        $results = [];

        foreach (self::STRATEGIES as $strategy) {
            $isFresh = SeoPageSpeed::where('seo_site_id', $site->id)->where('strategy', $strategy)
                ->whereDate('date', '>=', today()->subDays($freshDays - 1))->exists();

            $results[$strategy] = $isFresh ? 'fresh' : $this->fetch($site, $url, $strategy);
        }

        return $results;
    }

    private function fetch(SeoSite $site, string $url, string $strategy): string
    {
        $startedAt = hrtime(true);

        try {
            // A Lighthouse run takes 10-60 seconds
            $response = Http::timeout(120)->get(self::ENDPOINT, array_filter([
                'url'      => $url,
                'strategy' => $strategy,
                'category' => 'performance',
                'key'      => config('app.analytics.google.crux_api_key'),
            ]));
            $error = $response->failed() ? (string) ($response->json('error.message') ?: $response->reason()) : null;
        } catch (Throwable $e) {
            $response = null;
            $error    = $e->getMessage();
        }

        SeoApiRequest::create([
            'provider'    => 'google',
            'endpoint'    => 'pagespeedonline/v5/runPagespeed',
            'seo_site_id' => $site->id,
            'is_success'  => $error === null,
            'rows'        => $error === null ? 1 : 0,
            'duration_ms' => intdiv(hrtime(true) - $startedAt, 1_000_000),
            'cost'        => 0,
            'error'       => $error ? Str::limit($error, 2000) : null,
        ]);

        if ($error !== null) {
            return $error;
        }

        $result = $response->json();

        // Real users of the page, or of the whole origin when Chrome has too few for the page
        $field = Arr::get($result, 'loadingExperience.metrics') ? Arr::get($result, 'loadingExperience') : Arr::get($result, 'originLoadingExperience');
        $scope = match (true) {
            !Arr::get($field ?? [], 'metrics')                                                   => null,
            $field === Arr::get($result, 'originLoadingExperience') || Arr::get($field, 'origin_fallback') => 'origin',
            default                                                                              => 'page',
        };
        $metric = fn (string $key) => Arr::get($field ?? [], "metrics.$key.percentile");
        $lab    = fn (string $audit) => Arr::get($result, "lighthouseResult.audits.$audit.numericValue");
        $score  = Arr::get($result, 'lighthouseResult.categories.performance.score');

        $values = [
            'url'               => (string) Arr::get($result, 'lighthouseResult.finalDisplayedUrl', $url),
            'performance_score' => is_numeric($score) ? (int) round($score * 100) : null,
            'field_scope'       => $scope,
            'lcp_ms'            => $metric('LARGEST_CONTENTFUL_PAINT_MS'),
            'inp_ms'            => $metric('INTERACTION_TO_NEXT_PAINT'),
            // Chrome UX Report gives CLS × 100
            'cls'               => is_numeric($metric('CUMULATIVE_LAYOUT_SHIFT_SCORE')) ? $metric('CUMULATIVE_LAYOUT_SHIFT_SCORE') / 100 : null,
            'lab_lcp_ms'        => is_numeric($lab('largest-contentful-paint')) ? (int) round($lab('largest-contentful-paint')) : null,
            'lab_cls'           => is_numeric($lab('cumulative-layout-shift')) ? round($lab('cumulative-layout-shift'), 3) : null,
            'lab_tbt_ms'        => is_numeric($lab('total-blocking-time')) ? (int) round($lab('total-blocking-time')) : null,
        ];

        if (Arr::whereNotNull(Arr::except($values, ['url', 'field_scope'])) === []) {
            return (string) (Arr::get($result, 'lighthouseResult.runtimeError.message') ?: __('PageSpeed Insights returned no measures.'));
        }

        SeoPageSpeed::updateOrCreate(['seo_site_id' => $site->id, 'strategy' => $strategy, 'date' => today()], $values);

        return 'stored';
    }
}
