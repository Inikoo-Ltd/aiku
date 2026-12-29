<?php

/*
 * Created: Fri, 06 Nov 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Crawl;

use App\Actions\Helpers\AI\Traits\WithAIGateway;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Models\Web\Crawl;
use App\Models\Web\CrawlPage;
use App\Models\Web\SeoApiRequest;
use App\Services\SiteAudit\AuditedHtml;
use App\Services\SiteAudit\PublicHost;
use App\Services\SeoApi\SeoApiBudget;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Throwable;

/**
 * After a completed audit, a strong model reads the pages that matter most, the home page and the
 * pages with the most Google clicks in the last 28 days, the way an SEO consultant would: what the
 * page is for, whether its title, description, headings and text serve the searches it gets, and
 * what to change first. Each review is kept on the audit's page row; paid from the SEO API budget.
 * A page that reads the same as when it was last reviewed keeps that review, for up to
 * `REVIEW_KEPT_DAYS` days, because the searches it gets change even when its text does not.
 *
 * Nobody waits for an audit started by a command or a schedule, so its reviews go out as one batch
 * at half the price (same model, same question) and `crawl:collect-ai-reviews` picks up the answers,
 * within 24 hours. An audit a person started, and any page a batch gave no usable answer for, is
 * asked for directly at the full price.
 *
 * ponytail: the budget counts a batch when it is collected, so audits sent meanwhile can pass the
 * monthly limit by the price of the batches still running, about 0.7 dollars each.
 */
class ReviewSiteAuditPagesWithAi
{
    use AsAction;
    use WithAIGateway;

    public const string MODEL = 'anthropic/claude-opus-5.5';

    public const int PAGES_REVIEWED = 20;

    public const int REVIEW_KEPT_DAYS = 28;

    private const int TEXT_LENGTH = 8000;

    private const int SEARCH_QUERIES = 15;

    /** Room for 8 findings quoting the page; at 3000 about half the answers of 15 Nov 2026 were cut off before the JSON closed. */
    private const int MAX_TOKENS = 8000;

    /** A batch has 24 hours to answer; after this many hours its pages are asked for directly. */
    private const int BATCH_GIVEN_UP_HOURS = 48;

    private const array FINAL_BATCH_STATUSES = ['completed', 'failed', 'expired', 'cancelled'];

    public string $commandSignature = 'crawl:collect-ai-reviews';

    public string $commandDescription = 'Pick up the AI page reviews of site audits that were sent as a half price batch';

    public string $jobQueue = 'long-low-priority';

    public int $jobTimeout = 1800;

    public function handle(Crawl $crawl, ?string $batchId = null): int
    {
        if (!$this->usesOpenRouter()) {
            return 0;
        }

        if ($batchId) {
            return (int) Cache::lock("site-audit-ai-reviews.$crawl->id", $this->jobTimeout)->get(fn () => $this->collectBatch($crawl->refresh(), $batchId));
        }

        if ($crawl->ai_review_batch_id) {
            return 0;
        }

        $pages = $this->pagesToReview($crawl)->reject(function (CrawlPage $page) use ($crawl) {
            $lastReview = $this->lastReviewOfSameContent($crawl, $page);

            return $lastReview && $page->update(['ai_review' => $lastReview]);
        });

        $canWait = in_array($crawl->trigger, [CrawlTriggerEnum::COMMAND, CrawlTriggerEnum::SCHEDULE], true);

        if ($canWait && $this->sendBatch($crawl, $pages)) {
            return 0;
        }

        return $this->reviewNow($crawl, $pages);
    }

    public function asCommand(): int
    {
        Crawl::whereNotNull('ai_review_batch_id')->each(fn (Crawl $crawl) => self::dispatch($crawl, $crawl->ai_review_batch_id));

        return 0;
    }

    /**
     * @param Collection<int, CrawlPage> $pages
     */
    private function reviewNow(Crawl $crawl, Collection $pages): int
    {
        $reviewed = 0;

        foreach ($pages as $page) {
            if (SeoApiBudget::isReached()) {
                break;
            }

            $startedAt = hrtime(true);

            try {
                $answer = $this->aiRequest()
                    ->timeout(180)
                    ->post('chat/completions', ['model' => self::MODEL, ...$this->question($crawl, $page)])
                    ->throw()
                    ->json();
            } catch (Throwable $e) {
                $this->log($crawl, false, null, $startedAt, $e->getMessage());

                continue;
            }

            $reviewed += (int) $this->saveReview($crawl, $page, $answer, $this->aiUsageCost($answer['usage'] ?? []), $startedAt);
        }

        return $reviewed;
    }

    /**
     * @param Collection<int, CrawlPage> $pages
     */
    private function sendBatch(Crawl $crawl, Collection $pages): bool
    {
        if ($pages->isEmpty() || SeoApiBudget::isReached()) {
            return false;
        }

        $startedAt = hrtime(true);
        $requests  = [];

        foreach ($pages as $page) {
            try {
                $requests[] = ['custom_id' => (string) $page->id, 'body' => $this->question($crawl, $page)];
            } catch (Throwable $e) {
                $this->log($crawl, false, null, $startedAt, $e->getMessage());
            }
        }

        if (!$requests) {
            return true;
        }

        try {
            $batchId = $this->aiRequest()
                ->timeout(120)
                ->post('batches', [
                    'endpoint'          => '/v1/chat/completions',
                    'model'             => self::MODEL,
                    'completion_window' => '24h',
                    'requests'          => $requests,
                ])
                ->throw()
                ->json('id') ?? throw new RuntimeException('The batch came back without an id.');
        } catch (Throwable $e) {
            $this->log($crawl, false, null, $startedAt, 'Batch not accepted, asked directly instead: '.$e->getMessage());

            return false;
        }

        $crawl->update(['ai_review_batch_id' => $batchId]);

        return true;
    }

    /**
     * The batch id is cleared last: a job that dies half way is picked up again, and pages already saved are skipped.
     */
    private function collectBatch(Crawl $crawl, string $batchId): int
    {
        if ($crawl->ai_review_batch_id !== $batchId) {
            return 0;
        }

        $startedAt = hrtime(true);
        $response  = $this->aiRequest()->timeout(120)->get("batches/$batchId");
        $isGone    = in_array($response->status(), [404, 410], true);
        $batch     = $isGone ? [] : $response->throw()->json();
        $status    = $batch['status'] ?? null;
        $isReady   = $isGone || (in_array($status, self::FINAL_BATCH_STATUSES, true) && ($status !== 'completed' || isset($batch['results'])));

        if (!$isReady && $crawl->updated_at->isAfter(now()->subHours(self::BATCH_GIVEN_UP_HOURS))) {
            return 0;
        }

        $rows  = collect($batch['results'] ?? [])->keyBy('custom_id');
        $cost  = $this->aiUsageCost($batch['usage'] ?? []);
        $pages = CrawlPage::where('crawl_id', $crawl->id)->whereNull('ai_review')->findMany($rows->keys());

        if ($rows->count() < ($batch['request_counts']['total'] ?? 1)) {
            $pages = $pages->merge($this->pagesToReview($crawl)->whereNull('ai_review'));
        }

        if ($rows->isEmpty()) {
            $this->log($crawl, false, $cost, $startedAt, "Batch $batchId gave no answers, asked directly instead: ".($batch['error']['message'] ?? $status ?? $response->status()));
        }

        $unanswered = $pages->reject(fn (CrawlPage $page) => $rows->has($page->id) && $this->saveReview(
            $crawl,
            $page,
            data_get($rows->get($page->id), 'response.body') ?? [],
            $cost === null ? null : $cost / $rows->count(),
            $startedAt,
            data_get($rows->get($page->id), 'error.message')
        ));

        $reviewed = $pages->count() - $unanswered->count() + $this->reviewNow($crawl, $unanswered);

        $crawl->update(['ai_review_batch_id' => null]);

        return $reviewed;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lastReviewOfSameContent(Crawl $crawl, CrawlPage $page): ?array
    {
        if ($page->content_hash === null) {
            return null;
        }

        $siteColumn = $crawl->website_id ? 'website_id' : 'seo_site_id';

        return CrawlPage::whereIn('crawl_id', Crawl::where($siteColumn, $crawl->$siteColumn)->whereKeyNot($crawl->id)->select('id'))
            ->where('url_hash', $page->url_hash)
            ->where('content_hash', $page->content_hash)
            ->where('title', $page->title)
            ->where('meta_description', $page->meta_description)
            ->where('h1', $page->h1)
            ->where('ai_review->model', self::MODEL)
            ->where('ai_review->reviewed_at', '>', now()->subDays(self::REVIEW_KEPT_DAYS)->toIso8601String())
            ->latest('id')
            ->first()
            ?->ai_review;
    }

    /**
     * @return Collection<int, CrawlPage>
     */
    public function pagesToReview(Crawl $crawl): Collection
    {
        if ($crawl->website_id === null) {
            return $this->externalPagesToReview($crawl);
        }

        $clicksByWebpage = DB::table('search_console_page_days')
            ->where('website_id', $crawl->website_id)
            ->where('date', '>=', now()->subDays(28)->toDateString())
            ->whereNotNull('webpage_id')
            ->groupBy('webpage_id')
            ->selectRaw('webpage_id, SUM(clicks) AS total_clicks')
            ->orderByDesc('total_clicks')
            ->limit(self::PAGES_REVIEWED * 2)
            ->pluck('total_clicks', 'webpage_id');

        $pages = CrawlPage::where('crawl_id', $crawl->id)
            ->where('status_code', 200)
            ->where('is_indexable', true)
            ->where(fn ($query) => $query->where('link_depth', 0)->orWhereIn('webpage_id', $clicksByWebpage->keys()))
            ->get();

        return $pages
            ->sortByDesc(fn (CrawlPage $page) => $page->link_depth === 0 ? PHP_INT_MAX : (int) $clicksByWebpage->get($page->webpage_id, 0))
            ->unique('webpage_id')
            ->take(self::PAGES_REVIEWED)
            ->values();
    }

    /**
     * An external site has no Search Console data (INI-679): its home page, then the pages its
     * keywords bring the most estimated traffic to, from DataForSEO Labs.
     *
     * @return Collection<int, CrawlPage>
     */
    private function externalPagesToReview(Crawl $crawl): Collection
    {
        $trafficByUrl = $this->externalKeywords($crawl)
            ->whereNotNull('url')
            ->groupBy('url')
            ->selectRaw('url, SUM(estimated_traffic) AS traffic')
            ->orderByRaw('traffic DESC NULLS LAST')
            ->limit(self::PAGES_REVIEWED * 2)
            ->pluck('traffic', 'url');

        return CrawlPage::where('crawl_id', $crawl->id)
            ->where('status_code', 200)
            ->where('is_indexable', true)
            ->where(fn ($query) => $query->where('link_depth', 0)->orWhereIn('url_hash', $trafficByUrl->keys()->map(fn ($url) => md5($url))))
            ->get()
            ->sortByDesc(fn (CrawlPage $page) => $page->link_depth === 0 ? PHP_INT_MAX : (float) $trafficByUrl->get($page->url, 0))
            ->take(self::PAGES_REVIEWED)
            ->values();
    }

    private function externalKeywords(Crawl $crawl): \Illuminate\Database\Query\Builder
    {
        $site = $crawl->seoSite;

        return DB::table('seo_domain_keywords')
            ->where('domain', $site?->domain)
            ->where('country_code', $site?->country_code)
            ->where('language_code', strtolower((string) $site?->language_code));
    }

    /**
     * @return array<string, mixed>
     */
    private function question(Crawl $crawl, CrawlPage $page): array
    {
        if ($crawl->website_id === null && !PublicHost::allows($page->url)) {
            throw new RuntimeException(__(':url is not a public internet address.', ['url' => $page->url]));
        }

        $html = Http::withHeaders(['User-Agent' => $crawl->website_id ? AuditWebsite::USER_AGENT : AuditWebsite::EXTERNAL_USER_AGENT, AuditWebsite::AUDIT_HEADER => (string) $crawl->id])
            ->withOptions($crawl->website_id ? [] : ['allow_redirects' => PublicHost::redirects()])
            ->when($crawl->website_id === null, fn (PendingRequest $request) => $request->withMiddleware(PublicHost::pinned()))
            ->connectTimeout(10)->timeout(30)->get($page->url)->throw()->body();

        return [
            'messages'        => [
                ['role' => 'system', 'content' => $this->instructions($crawl->website_id === null)],
                ['role' => 'user', 'content' => $this->pageContext($crawl, $page, $html)],
            ],
            'response_format' => ['type' => 'json_object'],
            'max_tokens'      => self::MAX_TOKENS,
        ];
    }

    /**
     * @param array<string, mixed> $answer
     */
    private function saveReview(Crawl $crawl, CrawlPage $page, array $answer, ?float $cost, int $startedAt, ?string $batchError = null): bool
    {
        $content = (string) data_get($answer, 'choices.0.message.content');
        $review  = preg_match('/\{.*\}/s', $content, $match) ? json_decode($match[0], true) : null;
        $isValid = is_array($review) && is_numeric($review['score'] ?? null) && is_string($review['summary'] ?? null) && is_array($review['findings'] ?? null);
        $error   = match (true) {
            $isValid                                                    => null,
            $batchError !== null => $batchError,
            data_get($answer, 'choices.0.finish_reason') === 'length' => 'The answer was cut off at '.self::MAX_TOKENS.' tokens before its JSON closed: '.Str::limit($content, 300),
            default                                                     => 'No usable JSON in the answer: '.Str::limit($content, 300),
        };

        $this->log($crawl, $isValid, $cost, $startedAt, $error);

        if (!$isValid) {
            return false;
        }

        return $page->update(['ai_review' => [
            'score'       => max(0, min(100, (int) $review['score'])),
            'summary'     => Str::limit(trim($review['summary']), 1000),
            'findings'    => collect($review['findings'])
                ->filter(fn ($finding) => is_array($finding) && filled($finding['finding'] ?? null))
                ->take(10)
                ->map(fn (array $finding) => [
                    'priority' => in_array($finding['priority'] ?? null, ['high', 'medium', 'low'], true) ? $finding['priority'] : 'medium',
                    'area'     => Str::limit((string) ($finding['area'] ?? ''), 60, ''),
                    'finding'  => Str::limit((string) $finding['finding'], 500),
                    'fix'      => Str::limit((string) ($finding['fix'] ?? ''), 500),
                ])
                ->values()
                ->all(),
            'model'       => self::MODEL,
            'reviewed_at' => now()->toIso8601String(),
        ]]);
    }

    private function instructions(bool $isExternal = false): string
    {
        $site = $isExternal ? 'a website' : "a wholesale gift shop's storefront";

        return <<<TEXT
You are a senior e-commerce SEO consultant reviewing one page of $site.
Judge it as Google and a buyer arriving from Google would: is it clear what the page offers, do the
title, meta description, h1, headings and text match the searches it already gets, is there enough
useful, specific text, are internal links helping, does anything look broken, thin, duplicated or
misleading. Ignore prices and stock. Only state what the page content given shows.

Answer only with JSON:
{"score": 0-100, "summary": "two sentences on the page's biggest strength and its biggest problem",
 "findings": [{"priority": "high|medium|low", "area": "title|description|headings|content|links|structure|other",
   "finding": "what is wrong, quoting the page", "fix": "the change to make, concrete enough for a web editor"}]}
At most 8 findings, most important first. Write in English.
TEXT;
    }

    private function pageContext(Crawl $crawl, CrawlPage $page, string $html): string
    {
        $queries = $crawl->website_id === null ? $this->externalQueries($crawl, $page) : DB::table('search_console_page_queries')
            ->where('webpage_id', $page->webpage_id)
            ->where('date', '>=', now()->subDays(28)->toDateString())
            ->groupBy('query')
            ->orderByRaw('SUM(impressions) DESC')
            ->limit(self::SEARCH_QUERIES)
            ->selectRaw('query, SUM(clicks) AS clicks, SUM(impressions) AS impressions, ROUND(AVG(position::numeric), 1) AS position')
            ->get()
            ->map(fn ($query) => "- $query->query: $query->clicks clicks, $query->impressions impressions, position $query->position")
            ->implode("\n");

        $issues = DB::table('crawl_issues')->where('crawl_page_id', $page->id)->pluck('type')->implode(', ');

        return implode("\n", [
            "URL: $page->url",
            'Title: '.($page->title ?? '(none)'),
            'Meta description: '.($page->meta_description ?? '(none)'),
            'H1: '.($page->h1 ?? '(none)'),
            "Words: $page->word_count, internal links in: $page->inlinks, clicks from home: ".($page->link_depth ?? 'only in the sitemap'),
            'Issues the crawler found: '.($issues ?: 'none'),
            '',
            $crawl->website_id === null ? 'Google searches it ranks for (DataForSEO estimates, monthly):' : 'Google searches it appeared for in the last 28 days:',
            $queries ?: ($crawl->website_id === null ? '(no keyword data)' : '(no Search Console data)'),
            '',
            'Visible text of the page:',
            Str::limit(AuditedHtml::visibleText($html), self::TEXT_LENGTH),
        ]);
    }

    private function externalQueries(Crawl $crawl, CrawlPage $page): string
    {
        return $this->externalKeywords($crawl)
            ->where('url', $page->url)
            ->orderByRaw('estimated_traffic DESC NULLS LAST')
            ->limit(self::SEARCH_QUERIES)
            ->get(['keyword', 'position', 'search_volume', 'estimated_traffic'])
            ->map(fn ($keyword) => "- $keyword->keyword: position $keyword->position, $keyword->search_volume searches, about ".round((float) $keyword->estimated_traffic)." visits")
            ->implode("\n");
    }

    private function log(Crawl $crawl, bool $isSuccess, ?float $cost, int $startedAt, ?string $error = null): void
    {
        SeoApiRequest::create([
            'provider'    => $this->usesOpenRouter() ? 'openrouter' : 'openai',
            'endpoint'    => 'site_audit_ai_review',
            'website_id'  => $crawl->website_id,
            'seo_site_id' => $crawl->seo_site_id,
            'is_success'  => $isSuccess,
            'rows'        => $isSuccess ? 1 : 0,
            'duration_ms' => intdiv(hrtime(true) - $startedAt, 1_000_000),
            'cost'        => $cost,
            'error'       => $error ? Str::limit($error, 2000) : null,
        ]);
    }
}
