<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\SearchConsole;

use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Web\Website;
use App\Services\SearchConsole\SearchConsoleClient;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5325: the sitemaps Google read and, through URL Inspection, the index status and the canonical Google chose
 * of the website's live webpages. Google allows 2,000 inspections a day per property, so each night inspects the
 * pages never inspected first (most Search Console impressions first), then the ones inspected longest ago.
 */
class FetchSearchConsoleIndexStatus implements ShouldBeUnique
{
    use AsAction;

    public const int INSPECTIONS_PER_NIGHT = 1000;

    private const int IMPRESSION_DAYS = 90;

    private const int SECONDS_BETWEEN_WEBSITES = 60;

    public string $commandSignature = 'search_console:fetch_index_status {website? : Website slug}';

    public string $commandDescription = 'Fetch the Search Console sitemaps and URL Inspection of the live webpages';

    public string $jobQueue = 'long-low-priority';

    public int $jobTimeout = 10800;

    public int $jobTries = 1;

    public function getJobUniqueId(Website $website): string
    {
        return (string) $website->id;
    }

    /**
     * @return array{sitemaps: int, inspections: int}
     */
    public function handle(Website $website, ?SearchConsoleClient $client = null): array
    {
        $client ??= SearchConsoleClient::forWebsite($website);

        if (!$client) {
            return ['sitemaps' => 0, 'inspections' => 0];
        }

        return [
            'sitemaps'    => $this->storeSitemaps($client, $website),
            'inspections' => $this->storeInspections($client, $website),
        ];
    }

    private function storeSitemaps(SearchConsoleClient $client, Website $website): int
    {
        $now  = now();
        $rows = array_map(fn (array $sitemap) => [
            ...$sitemap,
            'website_id'         => $website->id,
            'last_submitted_at'  => $sitemap['last_submitted_at'] ? Carbon::parse($sitemap['last_submitted_at']) : null,
            'last_downloaded_at' => $sitemap['last_downloaded_at'] ? Carbon::parse($sitemap['last_downloaded_at']) : null,
            'created_at'         => $now,
            'updated_at'         => $now,
        ], $client->sitemaps());

        DB::transaction(function () use ($website, $rows) {
            DB::table('search_console_sitemaps')->where('website_id', $website->id)->whereNotIn('path', Arr::pluck($rows, 'path'))->delete();
            DB::table('search_console_sitemaps')->upsert($rows, ['website_id', 'path'], ['is_sitemaps_index', 'is_pending', 'last_submitted_at', 'last_downloaded_at', 'submitted_pages', 'errors', 'warnings', 'updated_at']);
        });

        return count($rows);
    }

    private function storeInspections(SearchConsoleClient $client, Website $website): int
    {
        $impressions = DB::table('search_console_page_days')
            ->where('website_id', $website->id)
            ->whereNotNull('webpage_id')
            ->where('date', '>=', now()->subDays(self::IMPRESSION_DAYS)->toDateString())
            ->groupBy('webpage_id')
            ->select('webpage_id')
            ->selectRaw('SUM(impressions) as impressions');

        $webpages = DB::table('webpages')
            ->where('webpages.website_id', $website->id)
            ->where('webpages.state', WebpageStateEnum::LIVE->value)
            ->whereNotNull('webpages.canonical_url')
            ->leftJoin('search_console_webpage_inspections as inspections', 'inspections.webpage_id', '=', 'webpages.id')
            ->leftJoinSub($impressions, 'impressions', 'impressions.webpage_id', '=', 'webpages.id')
            ->orderByRaw('inspections.inspected_at ASC NULLS FIRST')
            ->orderByRaw('impressions.impressions DESC NULLS LAST')
            ->limit(self::INSPECTIONS_PER_NIGHT)
            ->get(['webpages.id', 'webpages.canonical_url']);

        $inspected = 0;

        foreach ($webpages as $webpage) {
            try {
                $result = [...$client->inspect($webpage->canonical_url), 'error' => null];
            } catch (GoogleServiceException $e) {
                if (SearchConsoleClient::isQuotaError($e)) {
                    break;
                }

                $result = ['error' => Str::limit(Arr::get($e->getErrors(), '0.message', $e->getMessage()), 2000)];
            }

            DB::table('search_console_webpage_inspections')->upsert([
                'verdict'          => null,
                'coverage_state'   => null,
                'indexing_state'   => null,
                'page_fetch_state' => null,
                'google_canonical' => null,
                'user_canonical'   => null,
                ...$result,
                'last_crawled_at'  => isset($result['last_crawled_at']) ? Carbon::parse($result['last_crawled_at']) : null,
                'website_id'       => $website->id,
                'webpage_id'       => $webpage->id,
                'inspected_url'    => $webpage->canonical_url,
                'inspected_at'     => now(),
                'created_at'       => now(),
                'updated_at'       => now(),
            ], ['webpage_id'], ['website_id', 'inspected_url', 'verdict', 'coverage_state', 'indexing_state', 'page_fetch_state', 'google_canonical', 'user_canonical', 'last_crawled_at', 'error', 'inspected_at', 'updated_at']);

            $inspected++;
        }

        return $inspected;
    }

    public function asCommand(Command $command): int
    {
        $websites = Website::query()
            ->when($command->argument('website'), fn ($query, $slug) => $query->where('slug', $slug))
            ->orderBy('id')
            ->get();

        foreach ($websites->values() as $index => $website) {
            self::dispatch($website)->delay(now()->addSeconds($index * self::SECONDS_BETWEEN_WEBSITES));
        }

        $command->line($websites->count().' websites queued');

        return 0;
    }
}
