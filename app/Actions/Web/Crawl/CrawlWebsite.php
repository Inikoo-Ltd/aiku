<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 13 May 2026 20:16:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Crawl;

use App\Actions\Web\WebpageAbTest\ResolveWebpageAbTestVariant;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Enums\Web\Crawl\CrawlStateEnum;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Enums\Web\Crawl\CrawlTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Web\Crawl;
use App\Models\Web\Website;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Lorisleiva\Actions\Concerns\AsAction;

class CrawlWebsite
{
    use AsAction;

    public string $jobQueue = 'cache-warming';

    /**
     * The Cloudflare edge cache rule passes this agent through to Varnish, see devops/cloudflare/edge-cache-rules.json.
     */
    public const string USER_AGENT = 'aiku-cache-warmer';

    private const TRAFFIC_COVERAGE = 0.5;

    /**
     * Every unit of concurrency is one in-flight SSR render, competing with live customer
     * traffic for the same worker pool. ponytail: a flat budget, revisit if warming falls
     * behind deploys rather than raising it because the box looks idle.
     */
    private const CONCURRENT_FETCH_BUDGET = 8;

    protected Website $website;
    protected Crawl $crawl;
    private bool $shouldStop = false;


    public function handle(int $crawlId): void
    {
        if (!app()->environment('production')) {
            return;
        }

        $crawl = Crawl::find($crawlId);
        if (!$crawl || $crawl->state != CrawlStateEnum::READY) {
            return;
        }

        $this->stopCurrentCrawls($crawl);

        $crawl = $this->protectFromSurges($crawl);

        $crawl->update(
            [
                'state'    => CrawlStateEnum::RUNNING,
                'start_at' => now(),
                'running'  => true
            ]
        );
        $this->crawl = $crawl;

        $urls  = $this->getPrioritisedUrls($crawl);
        $total = count($urls);
        $crawl->update(['urls_found' => $total]);

        $processed = 0;
        foreach (array_chunk($urls, max(1, $crawl->concurrency)) as $chunk) {
            $this->checkIfShouldStop();
            if ($this->shouldStop) {
                $this->finish('interrupted', $processed, $total);

                return;
            }

            Http::pool(fn (Pool $pool) => array_map(
                fn (string $url) => $pool->connectTimeout(10)->timeout(30)->withHeaders(['User-Agent' => self::USER_AGENT])->get($url),
                $chunk
            ));

            $previousProcessed = $processed;
            $processed         += count($chunk);
            echo "[$processed/$total] {$chunk[0]}\n";

            if (intdiv($previousProcessed, 100) !== intdiv($processed, 100)) {
                $this->crawl->update(['urls_processed' => $processed]);
            }
        }

        $this->finish('completed', $processed, $total);
    }

    /**
     * @return array<int, string>
     */
    protected function getPrioritisedUrls(Crawl $crawl): array
    {
        return array_values(array_unique([...$this->getAbTestArmUrls($crawl), ...$this->getVisitedUrls($crawl)]));
    }

    /**
     * Each arm of a running A/B test has its own Varnish copy (HELP-5338). Warmed first, so after a
     * deploy flush no arm loads slower than the others.
     *
     * @return array<int, string>
     */
    protected function getAbTestArmUrls(Crawl $crawl): array
    {
        return DB::connection('aiku_no_sticky')->table('webpage_ab_tests')
            ->join('webpage_ab_test_variants', 'webpage_ab_test_variants.webpage_ab_test_id', '=', 'webpage_ab_tests.id')
            ->join('webpages', 'webpages.id', '=', 'webpage_ab_tests.webpage_id')
            ->where('webpage_ab_tests.website_id', $crawl->website_id)
            ->where('webpage_ab_tests.state', WebpageAbTestStateEnum::RUNNING->value)
            ->whereNotNull('webpages.canonical_url')
            ->orderBy('webpage_ab_tests.id')
            ->orderBy('webpage_ab_test_variants.code')
            ->get(['webpages.canonical_url', 'webpage_ab_tests.id', 'webpage_ab_test_variants.code'])
            ->map(fn ($arm) => $arm->canonical_url.(str_contains($arm->canonical_url, '?') ? '&' : '?').ResolveWebpageAbTestVariant::QUERY.'='.$arm->id.'-'.$arm->code)
            ->all();
    }

    /**
     * Most-visited pages first, stopping once TRAFFIC_COVERAGE of the weighted views is
     * covered: half the views land on ~4.4k of the fleet's ~150k viewed pages, and since a
     * cache miss renders in ~0.15s the long tail is cheaper to build on its first visit.
     *
     * @return array<int, string>
     */
    protected function getVisitedUrls(Crawl $crawl): array
    {
        $pages = DB::connection('aiku_no_sticky')->table('webpages')
            ->join('website_page_views', 'website_page_views.webpage_id', '=', 'webpages.id')
            ->leftJoin('website_visitors', 'website_visitors.id', '=', 'website_page_views.website_visitor_id')
            ->where('webpages.website_id', $crawl->website_id)
            ->where('webpages.state', WebpageStateEnum::LIVE)
            ->whereNotNull('webpages.canonical_url')
            ->where('website_page_views.created_at', '>=', now()->subDays(30))
            ->groupBy('webpages.id', 'webpages.canonical_url')
            ->orderByRaw('sum(case when website_visitors.web_user_id is not null then 3 else 1 end) desc, webpages.id')
            ->select('webpages.canonical_url', DB::raw('sum(case when website_visitors.web_user_id is not null then 3 else 1 end) as views'))
            ->get();

        if ($pages->isEmpty()) {
            $storefrontUrl = $crawl->website->storefront?->canonical_url;

            return $storefrontUrl ? [$storefrontUrl] : [];
        }

        $totalViews = $pages->sum('views');
        $cumulative = 0;
        $urls       = [];
        foreach ($pages as $page) {
            $urls[]     = $page->canonical_url;
            $cumulative += $page->views;
            if ($cumulative >= $totalViews * self::TRAFFIC_COVERAGE) {
                break;
            }
        }

        return $urls;
    }

    protected function finish(string $reason, int $processed, int $total): void
    {
        $this->crawl->update(
            [
                'state'          => CrawlStateEnum::FINISH,
                'end_at'         => now(),
                'running'        => false,
                'finish_reason'  => $reason,
                'urls_processed' => $processed,
                'urls_found'     => $total
            ]
        );
    }

    protected function protectFromSurges(Crawl $crawl): Crawl
    {
        $totalCrawlInstances = (int)Crawl::where('running', true)->sum('concurrency');

        $available   = self::CONCURRENT_FETCH_BUDGET - $totalCrawlInstances;
        $concurrency = max(1, min($available, $crawl->concurrency));

        $crawl->update(
            [
                'concurrency' => $concurrency
            ]
        );

        return $crawl;
    }

    protected function stopCurrentCrawls(Crawl $crawl): void
    {
        foreach (
            Crawl::where('state', '!=', CrawlStateEnum::FINISH)
                ->where('id', '!=', $crawl->id)
                ->where('type', $crawl->type)
                ->where('website_id', $crawl->website_id)->get() as $crawlToStop
        ) {
            StopCrawl::run($crawlToStop);
        }
    }

    protected function checkIfShouldStop(): void
    {
        $shouldStop = Cache::remember(
            "crawl.{$this->crawl->id}.should_stop",
            now()->addMinutes(5),
            function () {
                $crawl = DB::table('crawls')->select('should_stop')->where('id', $this->crawl->id)->first();

                return !$crawl || $crawl->should_stop;
            }
        );

        if ($shouldStop) {
            $this->shouldStop = true;
        }
    }

    public function getCommandSignature(): string
    {
        return 'crawl {website?} {--c|concurrency=10} {--deployment}';
    }


    public function asCommand(Command $command): int
    {
        $trigger = $command->option('deployment') ? CrawlTriggerEnum::DEPLOYMENT : CrawlTriggerEnum::COMMAND;

        if ($command->argument('website')) {
            $website = Website::where('slug', $command->argument('website'))->firstOrFail();
            $command->info("Warming website: $website->slug (ID: $website->id) Concurrency: {$command->option('concurrency')}");
            /** @var Crawl $crawl */
            $crawl = $website->crawls()->create(
                [
                    'depth'       => 0,
                    'concurrency' => $command->option('concurrency'),
                    'trigger'     => $trigger,
                    'type'        => CrawlTypeEnum::HTML
                ]
            );

            $this->handle($crawl->id);

            return 0;
        }

        CrawlWebsites::run($trigger, $command);

        return 0;
    }
}
