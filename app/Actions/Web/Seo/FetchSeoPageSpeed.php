<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\Web\WebVital\GetWebsitePageSpeedSummary;
use App\Models\Web\SeoApiRequest;
use App\Models\Web\SeoPageSpeed;
use App\Models\Web\SeoSite;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Core Web Vitals of an SEO site per device (INI-746): the p75 LCP, INP and CLS of real Chrome users
 * of its origin over the last 28 days, from the Chrome UX Report. Our own sites without Chrome data
 * fall back to the measures of our own visitors. A device fetched in the last `FRESH_DAYS` days is
 * not fetched again.
 */
class FetchSeoPageSpeed
{
    use AsObject;

    /** @var array<string, array{0: string, 1: string}> device => [CrUX form factor, visitors' device] */
    public const array DEVICES = ['mobile' => ['PHONE', 'phone'], 'desktop' => ['DESKTOP', 'desktop']];

    private const string ENDPOINT = 'https://chromeuxreport.googleapis.com/v1/records:queryRecord';

    private const string LOGGED_ENDPOINT = 'chromeuxreport/v1/records:queryRecord';

    private const array METRICS = ['largest_contentful_paint', 'interaction_to_next_paint', 'cumulative_layout_shift'];

    /**
     * @return array<string, string> per device: stored, visitors, fresh, no_data or the error
     */
    public function handle(SeoSite $site, int $freshDays = RunSeoAudit::FRESH_DAYS): array
    {
        $results = [];

        foreach (self::DEVICES as $device => [$formFactor, $visitorDevice]) {
            $isFresh = SeoPageSpeed::where('seo_site_id', $site->id)->where('strategy', $device)
                ->whereDate('date', '>=', today()->subDays($freshDays - 1))->exists();

            $results[$device] = $isFresh ? 'fresh' : $this->fetch($site, $device, $formFactor, $visitorDevice);
        }

        return $results;
    }

    /**
     * Whether the Chrome UX Report answered every request of the audit, so a device without figures
     * means Chrome has no data for the site rather than that it was never measured.
     */
    public static function chromeAnswered(int $seoAuditId): bool
    {
        $requests = SeoApiRequest::where('seo_audit_id', $seoAuditId)->where('endpoint', self::LOGGED_ENDPOINT)->pluck('is_success');

        return $requests->isNotEmpty() && $requests->every(fn (bool $isSuccess) => $isSuccess);
    }

    private function fetch(SeoSite $site, string $device, string $formFactor, string $visitorDevice): string
    {
        if (!config('app.analytics.google.crux_api_key')) {
            return __('The Chrome UX Report key is not set up.');
        }

        foreach (array_unique(['https://'.$site->domain, 'https://www.'.$site->domain]) as $origin) {
            $response = $this->query($site, $origin, $formFactor);

            if (is_string($response)) {
                return $response;
            }

            if ($response->status() === 404) {
                continue;
            }

            $p75 = fn (string $metric) => Arr::get($response->json(), "record.metrics.$metric.percentiles.p75");

            return $this->store($site, $device, $origin, 'origin', $p75('largest_contentful_paint'), $p75('interaction_to_next_paint'), $p75('cumulative_layout_shift')) ? 'stored' : 'no_data';
        }

        $visitors = $site->website ? (GetWebsitePageSpeedSummary::make()->handle($site->website)['visitors']['devices'][$visitorDevice] ?? null) : null;

        if (!$visitors) {
            return 'no_data';
        }

        return $this->store($site, $device, 'https://'.$site->domain, 'visitors', $visitors['lcp'], $visitors['inp'], $visitors['cls']) ? 'visitors' : 'no_data';
    }

    private function query(SeoSite $site, string $origin, string $formFactor): Response|string
    {
        $startedAt = hrtime(true);

        try {
            $response = Http::timeout(30)->post(self::ENDPOINT.'?key='.config('app.analytics.google.crux_api_key'), [
                'origin'     => $origin,
                'formFactor' => $formFactor,
                'metrics'    => self::METRICS,
            ]);
            $error = $response->failed() && $response->status() !== 404 ? (string) ($response->json('error.message') ?: $response->reason()) : null;
        } catch (Throwable $e) {
            $response = null;
            $error    = $e->getMessage();
        }

        SeoApiRequest::create([
            'provider'    => 'google',
            'endpoint'    => self::LOGGED_ENDPOINT,
            'seo_site_id' => $site->id,
            'is_success'  => $error === null,
            'rows'        => $response?->successful() ? 1 : 0,
            'duration_ms' => intdiv(hrtime(true) - $startedAt, 1_000_000),
            'cost'        => 0,
            'error'       => $error ? Str::limit($error, 2000) : null,
        ]);

        return $error ?? $response;
    }

    private function store(SeoSite $site, string $device, string $url, string $scope, mixed $lcp, mixed $inp, mixed $cls): bool
    {
        if (!is_numeric($lcp) && !is_numeric($inp) && !is_numeric($cls)) {
            return false;
        }

        SeoPageSpeed::updateOrCreate(['seo_site_id' => $site->id, 'strategy' => $device, 'date' => today()], [
            'url'         => $url,
            'field_scope' => $scope,
            'lcp_ms'      => is_numeric($lcp) ? (int) round((float) $lcp) : null,
            'inp_ms'      => is_numeric($inp) ? (int) round((float) $inp) : null,
            'cls'         => is_numeric($cls) ? round((float) $cls, 3) : null,
        ]);

        return true;
    }
}
