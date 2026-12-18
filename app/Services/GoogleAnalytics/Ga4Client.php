<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Services\GoogleAnalytics;

use App\Models\Web\SeoApiRequest;
use App\Models\Web\SeoSite;
use App\Services\SearchConsole\SearchConsoleClient;
use Google\Client;
use Google\Service\AnalyticsData;
use Google\Service\AnalyticsData\DateRange;
use Google\Service\AnalyticsData\Dimension;
use Google\Service\AnalyticsData\Metric;
use Google\Service\AnalyticsData\RunReportRequest;
use Google\Service\GoogleAnalyticsAdmin;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads the GA4 property of an SEO site without a website of ours with the group's Google service account, the one
 * Search Console uses (INI-760). The client adds the account as Viewer on its property; nothing is set on the server.
 */
class Ga4Client
{
    public const string PROVIDER = 'google_analytics_4';

    public const int ROW_LIMIT = 100000;

    private function __construct(
        private readonly SeoSite $site,
        private readonly AnalyticsData $service,
        private readonly string $property
    ) {
    }

    public static function forSeoSite(SeoSite $site): ?self
    {
        $credentials = SearchConsoleClient::credentials($site);

        if (!$credentials || !$site->ga4_property) {
            return null;
        }

        return new self($site, new AnalyticsData(self::client($credentials)), $site->ga4_property);
    }

    /**
     * The GA4 properties the account can read, with the hosts of their web streams; matches_domain marks those
     * with a stream on the site's domain, www or not.
     *
     * @return array<int, array{property: string, name: string, account: string, hosts: array<int, string>, matches_domain: bool}>
     */
    public static function listProperties(SeoSite $site): array
    {
        $credentials = SearchConsoleClient::credentials($site);

        if (!$credentials) {
            return [];
        }

        $admin  = new GoogleAnalyticsAdmin(self::client($credentials));
        $domain = self::bareHost($site->domain);

        $summaries = self::logged($site, 'accountSummaries.list', fn () => collect($admin->accountSummaries->listAccountSummaries(['pageSize' => 200])->getAccountSummaries() ?? [])
            ->flatMap(fn ($account) => collect($account->getPropertySummaries() ?? [])->map(fn ($property) => [
                'property' => (string) $property->getProperty(),
                'name'     => (string) $property->getDisplayName(),
                'account'  => (string) $account->getDisplayName(),
            ]))
            ->all());

        return array_map(function (array $summary) use ($admin, $site, $domain) {
            $hosts = self::logged($site, 'dataStreams.list', fn () => collect($admin->properties_dataStreams->listPropertiesDataStreams($summary['property'])->getDataStreams() ?? [])
                ->map(fn ($stream) => self::bareHost((string) parse_url((string) $stream->getWebStreamData()?->getDefaultUri(), PHP_URL_HOST)))
                ->filter()
                ->unique()
                ->values()
                ->all());

            return [...$summary, 'hosts' => $hosts, 'matches_domain' => in_array($domain, $hosts, true)];
        }, $summaries);
    }

    public static function bareHost(string $host): string
    {
        return Str::of($host)->lower()->chopStart('www.')->toString();
    }

    /**
     * @param  array<int, string>  $dimensions
     * @param  array<int, string>  $metrics
     * @return array<int, array{dimensions: array<int, string>, metrics: array<int, float>}>
     */
    public function report(array $dimensions, array $metrics, string $from, string $to): array
    {
        $rows   = [];
        $offset = 0;

        do {
            $request = new RunReportRequest();
            $request->setDateRanges([new DateRange(['startDate' => $from, 'endDate' => $to])]);
            $request->setDimensions(array_map(fn (string $name) => new Dimension(['name' => $name]), $dimensions));
            $request->setMetrics(array_map(fn (string $name) => new Metric(['name' => $name]), $metrics));
            $request->setLimit((string) self::ROW_LIMIT);
            $request->setOffset((string) $offset);

            $page = self::logged($this->site, 'runReport:'.implode(',', $dimensions), fn () => array_map(fn ($row) => [
                'dimensions' => array_map(fn ($value) => (string) $value->getValue(), $row->getDimensionValues() ?? []),
                'metrics'    => array_map(fn ($value) => (float) $value->getValue(), $row->getMetricValues() ?? []),
            ], $this->service->properties->runReport($this->property, $request)->getRows() ?? []));

            $rows   = array_merge($rows, $page);
            $offset += self::ROW_LIMIT;
        } while (count($page) === self::ROW_LIMIT);

        return $rows;
    }

    private static function client(array $credentials): Client
    {
        $client = new Client();
        $client->setAuthConfig($credentials);
        $client->addScope(AnalyticsData::ANALYTICS_READONLY);

        return $client;
    }

    private static function logged(SeoSite $site, string $endpoint, callable $call): array
    {
        $startedAt = hrtime(true);

        try {
            $result = $call();
        } catch (Throwable $e) {
            self::log($site, $endpoint, false, 0, $startedAt, $e->getMessage());

            throw $e;
        }

        self::log($site, $endpoint, true, count($result), $startedAt);

        return $result;
    }

    private static function log(SeoSite $site, string $endpoint, bool $isSuccess, int $rows, int $startedAt, ?string $error = null): void
    {
        SeoApiRequest::create([
            'provider'    => self::PROVIDER,
            'endpoint'    => $endpoint,
            'seo_site_id' => $site->id,
            'is_success'  => $isSuccess,
            'rows'        => $rows,
            'duration_ms' => intdiv(hrtime(true) - $startedAt, 1_000_000),
            'error'       => $error ? Str::limit($error, 2000) : null,
        ]);
    }
}
