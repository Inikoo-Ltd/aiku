<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\Web\SearchConsole\FetchSearchConsoleAnalytics;
use App\Models\Web\SeoGa4Day;
use App\Models\Web\SeoGa4LandingPage;
use App\Models\Web\SeoSite;
use App\Services\GoogleAnalytics\Ga4Client;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * GA4 days per default channel group and landing pages of the SEO sites without a website of ours whose property
 * was connected (INI-760): 16 months on the first run, then the last 3 days again, like Search Console.
 */
class FetchSeoSiteGa4 implements ShouldBeUnique
{
    use AsAction;

    private const int UPSERT_CHUNK = 1000;

    public const array METRICS = ['sessions', 'totalUsers', 'newUsers', 'engagedSessions', 'keyEvents', 'totalRevenue'];

    public string $commandSignature = 'seo:fetch_ga4 {site? : SEO site id}';

    public string $commandDescription = 'Fetch GA4 data of the connected SEO sites without a website of ours';

    public string $jobQueue = 'long-low-priority';

    public int $jobTimeout = 3600;

    public int $jobTries = 1;

    public function getJobUniqueId(SeoSite $site): string
    {
        return (string) $site->id;
    }

    public function handle(SeoSite $site): int
    {
        $client = Ga4Client::forSeoSite($site);

        if (!$client) {
            return 0;
        }

        $last = SeoGa4Day::where('seo_site_id', $site->id)->max('date');
        $from = ($last ? Carbon::parse($last)->subDays(FetchSearchConsoleAnalytics::REFETCH_DAYS) : now()->subMonths(FetchSearchConsoleAnalytics::HISTORY_MONTHS))->toDateString();
        $to   = now()->subDay()->toDateString();
        $now  = now();

        $days = array_map(fn (array $row) => [
            'seo_site_id'      => $site->id,
            'date'             => Carbon::createFromFormat('Ymd', $row['dimensions'][0])->toDateString(),
            'channel'          => mb_substr($row['dimensions'][1], 0, 64),
            'sessions'         => (int) $row['metrics'][0],
            'users'            => (int) $row['metrics'][1],
            'new_users'        => (int) $row['metrics'][2],
            'engaged_sessions' => (int) $row['metrics'][3],
            'conversions'      => $row['metrics'][4],
            'revenue'          => $row['metrics'][5],
            'created_at'       => $now,
            'updated_at'       => $now,
        ], $client->report(['date', 'sessionDefaultChannelGroup'], self::METRICS, $from, $to));

        foreach (array_chunk($days, self::UPSERT_CHUNK) as $chunk) {
            SeoGa4Day::query()->upsert($chunk, ['seo_site_id', 'date', 'channel'], ['sessions', 'users', 'new_users', 'engaged_sessions', 'conversions', 'revenue', 'updated_at']);
        }

        $pages = array_map(fn (array $row) => [
            'seo_site_id'       => $site->id,
            'date'              => Carbon::createFromFormat('Ymd', $row['dimensions'][0])->toDateString(),
            'landing_page'      => $row['dimensions'][1],
            'landing_page_hash' => md5($row['dimensions'][1]),
            'sessions'          => (int) $row['metrics'][0],
            'conversions'       => $row['metrics'][1],
            'created_at'        => $now,
            'updated_at'        => $now,
        ], $client->report(['date', 'landingPage'], ['sessions', 'keyEvents'], $from, $to));

        foreach (array_chunk($pages, self::UPSERT_CHUNK) as $chunk) {
            SeoGa4LandingPage::query()->upsert($chunk, ['seo_site_id', 'date', 'landing_page_hash'], ['sessions', 'conversions', 'updated_at']);
        }

        return count($days);
    }

    public function asCommand(Command $command): int
    {
        $sites = SeoSite::whereNotNull('ga4_property')
            ->when($command->argument('site'), fn ($query, $id) => $query->whereKey($id))
            ->get();

        foreach ($sites as $site) {
            self::dispatch($site);
        }

        $command->line($sites->count().' SEO sites queued');

        return 0;
    }
}
