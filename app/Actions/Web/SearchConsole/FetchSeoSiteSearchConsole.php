<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\SearchConsole;

use App\Models\Web\SeoSearchConsoleDay;
use App\Models\Web\SeoSearchConsoleQuery;
use App\Models\Web\SeoSite;
use App\Services\SearchConsole\SearchConsoleClient;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Google Search Console days and queries of the SEO sites without a website of ours whose property was connected
 * (INI-759), the same days and refetch window as our websites. A quota refusal stops the site until the next night,
 * which fetches from its last stored day again.
 */
class FetchSeoSiteSearchConsole implements ShouldBeUnique
{
    use AsAction;

    private const int UPSERT_CHUNK = 1000;

    private const int SECONDS_BETWEEN_SITES = 20;

    public string $commandSignature = 'search_console:fetch_seo_sites {site? : SEO site id}';

    public string $commandDescription = 'Fetch Google Search Console data of the connected SEO sites without a website of ours';

    public string $jobQueue = 'long-low-priority';

    public int $jobTimeout = 10800;

    public int $jobTries = 1;

    public function getJobUniqueId(SeoSite $site): string
    {
        return (string) $site->id;
    }

    public function handle(SeoSite $site): int
    {
        $client = SearchConsoleClient::forSeoSite($site);

        if (!$client) {
            return 0;
        }

        $last = SeoSearchConsoleDay::where('seo_site_id', $site->id)->max('date');
        $from = $last ? Carbon::parse($last)->subDays(FetchSearchConsoleAnalytics::REFETCH_DAYS) : now()->subMonths(FetchSearchConsoleAnalytics::HISTORY_MONTHS);
        $days = 0;

        foreach (CarbonPeriod::create($from->toDateString(), now()->subDay()->toDateString()) as $day) {
            $date = $day->toDateString();

            try {
                if (!$this->storeDays($client, $site, $date)) {
                    continue;
                }

                $this->storeQueries($client, $site, $date);
            } catch (Throwable $e) {
                if (!SearchConsoleClient::isQuotaError($e)) {
                    throw $e;
                }

                break;
            }

            $days++;
        }

        return $days;
    }

    private function storeDays(SearchConsoleClient $client, SeoSite $site, string $date): bool
    {
        $now  = now();
        $rows = array_map(fn (array $row) => [
            'seo_site_id' => $site->id,
            'date'        => $date,
            'country'     => $row['keys'][1],
            'device'      => strtolower($row['keys'][2]),
            'clicks'      => $row['clicks'],
            'impressions' => $row['impressions'],
            'position'    => $row['position'],
            'created_at'  => $now,
            'updated_at'  => $now,
        ], $client->rowsForDay(['date', 'country', 'device'], $date));

        foreach (array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
            SeoSearchConsoleDay::query()->upsert($chunk, ['seo_site_id', 'date', 'country', 'device'], ['clicks', 'impressions', 'position', 'updated_at']);
        }

        return $rows !== [];
    }

    private function storeQueries(SearchConsoleClient $client, SeoSite $site, string $date): void
    {
        $now  = now();
        $rows = array_map(fn (array $row) => [
            'seo_site_id'     => $site->id,
            'date'            => $date,
            'page_url'        => $row['keys'][1],
            'query'           => $row['keys'][2],
            'page_query_hash' => md5($row['keys'][1]."\n".$row['keys'][2]),
            'clicks'          => $row['clicks'],
            'impressions'     => $row['impressions'],
            'position'        => $row['position'],
            'created_at'      => $now,
            'updated_at'      => $now,
        ], $client->rowsForDay(['date', 'page', 'query'], $date));

        foreach (array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
            SeoSearchConsoleQuery::query()->upsert($chunk, ['seo_site_id', 'date', 'page_query_hash'], ['clicks', 'impressions', 'position', 'updated_at']);
        }
    }

    public function asCommand(Command $command): int
    {
        $sites = SeoSite::whereNotNull('search_console_site_url')
            ->when($command->argument('site'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('id')
            ->get();

        foreach ($sites->values() as $i => $site) {
            self::dispatch($site)->delay(now()->addSeconds($i * self::SECONDS_BETWEEN_SITES));
        }

        $command->line($sites->count().' SEO sites queued');

        return 0;
    }
}
