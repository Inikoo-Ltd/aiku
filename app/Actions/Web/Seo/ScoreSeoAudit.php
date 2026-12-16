<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\Web\Crawl\AuditWebsite;
use App\Enums\Web\Crawl\CrawlStateEnum;
use App\Enums\Web\Crawl\CrawlTypeEnum;
use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Enums\Web\Seo\SeoKeywordDeviceEnum;
use App\Models\Web\SeoAudit;
use App\Models\Web\Crawl;
use App\Models\Web\SeoAiMention;
use App\Models\Web\SeoAuditScore;
use App\Models\Web\SeoBacklinkSummary;
use App\Models\Web\SeoDomainKeyword;
use App\Models\Web\SeoDomainOverview;
use App\Models\Web\SeoReferringDomain;
use App\Models\Web\SeoScoreConfig;
use App\Models\Web\SeoSite;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The scores of an audit (INI-684), per the scoring spec Update 2.0 on INI-672: every score is a
 * weighted sum of 0–100 components, so the points each component loses add up to 100 − score.
 * Scores are stored with the formula version and never recomputed with a newer one.
 */
class ScoreSeoAudit
{
    use AsAction;

    public string $commandSignature = 'seo:score_audit {audit : SEO audit id}';

    public string $commandDescription = 'Compute and store the scores of one completed SEO audit';

    /** Hosts that are a public suffix themselves: each subdomain is a separate site */
    private const array PRIVATE_SUFFIXES = ['blogspot.com', 'wordpress.com', 'tumblr.com', 'github.io', 'wixsite.com', 'weebly.com', 'herokuapp.com', 'netlify.app', 'vercel.app', 'substack.com', 'medium.com'];

    /** Second-level labels under a two-letter country code that are a public suffix (co.uk, com.au…) */
    private const array SECOND_LEVELS = ['co', 'com', 'org', 'net', 'ac', 'gov', 'edu', 'ltd', 'plc', 'me', 'or', 'ne', 'gob', 'nic'];

    /**
     * @param  string|null  $only  one score to compute again, e.g. site_health when the audit crawl of an external site finishes
     */
    public function handle(SeoAudit $audit, ?string $only = null): SeoAudit
    {
        $config = ($only && $audit->formula_version ? SeoScoreConfig::where('formula_version', $audit->formula_version)->orderByDesc('id')->first() : null) ?? SeoScoreConfig::current();
        $site   = $audit->seoSite->loadMissing('competitors');

        $scores = array_filter([
            'site_health'      => fn () => $this->siteHealth($site, $config->config),
            'visibility'       => fn () => $this->visibility($site, $config->config),
            'authority_rating' => fn () => $this->authorityRating($site, $config->config),
        ], fn ($score, string $key) => $only === null || $key === $only, ARRAY_FILTER_USE_BOTH);

        $scores = array_map(fn (callable $score) => $score(), $scores);

        foreach ($scores as $key => $score) {
            SeoAuditScore::updateOrCreate(
                ['seo_audit_id' => $audit->id, 'score_key' => $key],
                ['formula_version' => $config->formula_version, ...$score]
            );
        }

        if ($only === null) {
            $audit->update(['formula_version' => $config->formula_version]);
        }

        return $audit;
    }

    /**
     * Site Health = 100 − the weighted share of pages hit by each issue group of the latest audit crawl,
     * pages near the homepage weighing more (1 / (1 + depth)); Technical and On-page hold 50 points
     * each. Gates cap the score when the homepage or many URLs fail. A capped crawl shows a 95% margin.
     */
    private function siteHealth(SeoSite $site, array $config): array
    {
        $settings = $config['site_health'];
        $latest   = Crawl::where('seo_site_id', $site->id)->where('type', CrawlTypeEnum::AUDIT)->where('state', CrawlStateEnum::FINISH)->orderByDesc('id')->first();

        if (in_array($latest?->finish_reason, ['blocked', 'blocked_by_site', 'blocked_by_robots'], true)) {
            return [...$this->result($config, [], ['crawl']), 'details' => ['reason' => $latest->finish_reason, 'crawl_id' => $latest->id]];
        }

        $crawl    = Crawl::where('seo_site_id', $site->id)
            ->where('type', CrawlTypeEnum::AUDIT)
            ->where('state', CrawlStateEnum::FINISH)
            ->whereIn('finish_reason', ['completed', 'max_pages_reached'])
            ->orderByDesc('id')
            ->first();

        if (!$crawl) {
            return [...$this->result($config, [], ['crawl']), 'details' => ['reason' => 'no_audit_crawl']];
        }

        $pages = DB::table('crawl_pages')->where('crawl_id', $crawl->id);
        $count = (clone $pages)->count();

        if ($count < $settings['min_pages']) {
            return [...$this->result($config, [], ['crawl']), 'details' => ['reason' => 'too_few_pages', 'pages' => $count, 'crawl_id' => $crawl->id]];
        }

        $weight      = 'SUM(1.0 / (1 + COALESCE(crawl_pages.depth, 10)))';
        $denominator = [
            'all'        => fn ($query) => $query,
            'field_data' => fn ($query) => $query->whereRaw("jsonb_exists(crawl_pages.facts, 'vitals')"),
            'indexable'  => fn ($query) => $query->where('crawl_pages.is_indexable', true)->where('crawl_pages.status_code', 200),
        ];

        $groups = [];

        foreach ($settings['groups'] as $group) {
            $set = $denominator[$group['denominator'] ?? 'indexable'];
            $parts = isset($group['weight']) ? [[$group['types'], $group['weight']]] : collect($group['types'])->map(fn ($v, $type) => [[$type], $v])->values()->all();

            $lost = 0;
            $hit  = 0;
            $se   = 0;

            foreach ($parts as [$types, $v]) {
                $base   = $set((clone $pages));
                $totals = (clone $base)->selectRaw("$weight AS w, SUM(POWER(1.0 / (1 + COALESCE(crawl_pages.depth, 10)), 2)) AS w2")->first();
                $hits   = $base->whereExists(fn ($query) => $query->selectRaw('1')->from('crawl_issues')->whereColumn('crawl_issues.crawl_page_id', 'crawl_pages.id')->whereIn('crawl_issues.type', $types))
                    ->selectRaw("$weight AS w, COUNT(*) AS pages")->first();

                $share = $totals->w > 0 ? (float) $hits->w / (float) $totals->w : 0;
                $nEff  = $totals->w2 > 0 ? ((float) $totals->w ** 2) / (float) $totals->w2 : 0;

                $lost += $v * $share;
                $hit  = max($hit, (int) $hits->pages);
                $se   += $nEff > 0 ? ($v ** 2) * $share * (1 - $share) / $nEff : 0;
            }

            $groups[] = [
                'group'       => $group['key'],
                'pillar'      => $group['pillar'],
                'weight'      => isset($group['weight']) ? $group['weight'] : array_sum($group['types']),
                'share'       => round($lost / (isset($group['weight']) ? $group['weight'] : array_sum($group['types'])), 4),
                'points_lost' => round($lost, 2),
                'pages'       => $hit,
                'variance'    => $se,
            ];
        }

        $lostBy = fn (string $pillar) => collect($groups)->where('pillar', $pillar)->sum('points_lost');
        $raw    = round(100 - collect($groups)->sum('points_lost'), 2);
        [$gate, $cap] = $this->siteHealthGate($crawl, $pages, $count, $settings['gates']);
        $score  = $cap === null ? $raw : min($raw, $cap);
        $capped = $crawl->finish_reason === 'max_pages_reached';

        return [
            'score'      => $score,
            'band'       => self::band($score, $config['bands']),
            'gate'       => $gate,
            'margin'     => $capped ? round(1.96 * sqrt(collect($groups)->sum('variance')), 2) : 0,
            'components' => collect($groups)->map(fn ($group) => collect($group)->except('variance')->all())->sortByDesc('points_lost')->values()->all(),
            'missing'    => [],
            'benchmark'  => null,
            'details'    => [
                'crawl_id'        => $crawl->id,
                'pages'           => $count,
                'capped'          => $capped,
                'score_before_gate' => $raw,
                'sub_scores'      => ['technical' => round(100 - 2 * $lostBy('technical'), 2), 'on_page' => round(100 - 2 * $lostBy('on_page'), 2)],
            ],
        ];
    }

    /**
     * The lowest cap that applies: homepage not served or not indexable, too many failing URLs, homepage not on HTTPS.
     *
     * @return array{0: string|null, 1: float|null}
     */
    private function siteHealthGate(Crawl $crawl, $pages, int $count, array $gates): array
    {
        $homepage = (clone $pages)->orderByRaw('COALESCE(depth, 10)')->orderBy('id')->first(['url', 'status_code', 'is_indexable']);
        $failing  = (clone $pages)->where(fn ($query) => $query->where('status_code', '>=', 400)->orWhereNotNull('fetch_error'))->count();

        $homepageBlocked = DB::table('crawl_resources')->where('crawl_id', $crawl->id)->where('kind', AuditWebsite::BLOCKED_BY_ROBOTS)
            ->whereRaw("url ~ '^https?://[^/]+/?$'")->exists();

        $applies = array_filter([
            'homepage_blocked_by_robots' => $homepageBlocked ? $gates['homepage_unavailable'] : null,
            'homepage_unavailable' => $homepage && ($homepage->status_code !== 200 || !$homepage->is_indexable) ? $gates['homepage_unavailable'] : null,
            'error_urls'           => $failing / $count >= $gates['error_urls']['share'] ? $gates['error_urls']['cap'] : null,
            'homepage_not_https'   => $homepage && !Str::startsWith($homepage->url, 'https://') ? $gates['homepage_not_https'] : null,
        ], fn ($cap) => $cap !== null);

        if (!$applies) {
            return [null, null];
        }

        $gate = array_keys($applies, min($applies))[0];

        return [$gate, (float) $applies[$gate]];
    }

    /**
     * Visibility = how often the domain is found in Google (non-brand traffic, top-10 footprint, share
     * of voice on its tracked keywords) and in AI answers (mentions, AI Overview share: on its tracked
     * keywords, else on its ranked keywords, INI-755), against its
     * competitors where relative. Components without data hand their weight to the others.
     */
    private function visibility(SeoSite $site, array $config): array
    {
        $settings   = $config['visibility'];
        $weights    = [
            'O1' => $settings['weights']['organic'] * $settings['organic']['O1'],
            'O2' => $settings['weights']['organic'] * $settings['organic']['O2'],
            'O3' => $settings['weights']['organic'] * $settings['organic']['O3'],
            'A1' => $settings['weights']['ai'] * $settings['ai']['A1'],
            'A2' => $settings['weights']['ai'] * $settings['ai']['A2'],
        ];
        $brandTerms = $this->brandTermsByDomain($site);
        $components = [];
        $missing    = [];
        $benchmarks = [];

        $relative = [
            'O1' => fn (string $domain) => $this->nonBrandTraffic($domain, $brandTerms[$domain] ?? [], $site),
            'O2' => fn (string $domain) => $this->overview($domain, $site)?->top_10,
            'A1' => fn (string $domain) => $this->aiMentions($site, $domain),
        ];

        foreach ($relative as $key => $value) {
            $own       = $value($site->domain);
            $benchmark = $own === null ? null : $this->benchmark($site, $config, $value);

            if ($own === null || $benchmark['type'] === 'insufficient') {
                $missing[] = $key;

                continue;
            }

            $benchmarks[$key] = ['type' => $benchmark['type'], 'domains' => $benchmark['domains']];
            $components[]     = [
                'key'              => $key,
                'weight'           => $weights[$key],
                'value'            => round((float) $own, 2),
                'benchmark_median' => round(self::median($benchmark['values']), 2),
                'score'            => self::relLog((float) $own, $benchmark['values']),
            ];
        }

        $tracked = DB::table('seo_tracked_keywords')
            ->leftJoin('seo_keywords', fn ($join) => $join->on('seo_keywords.seo_site_id', '=', 'seo_tracked_keywords.seo_site_id')
                ->on('seo_keywords.keyword', '=', 'seo_tracked_keywords.keyword')
                ->on('seo_keywords.country_code', '=', 'seo_tracked_keywords.country_code')
                ->on('seo_keywords.language_code', '=', 'seo_tracked_keywords.language_code'))
            ->where('seo_tracked_keywords.seo_site_id', $site->id)
            ->where('seo_tracked_keywords.is_active', true)
            ->whereIn('seo_tracked_keywords.device', array_column(SeoKeywordDeviceEnum::tracked(), 'value'))
            ->whereNotNull('seo_tracked_keywords.last_checked_at')
            ->get(['seo_tracked_keywords.position', 'seo_tracked_keywords.in_ai_overview', 'seo_tracked_keywords.serp_features', 'seo_keywords.avg_monthly_searches']);

        $volume = $tracked->sum(fn ($row) => (int) $row->avg_monthly_searches);

        if ($volume > 0) {
            $components[] = [
                'key'      => 'O3',
                'weight'   => $weights['O3'],
                'keywords' => $tracked->count(),
                'score'    => 100 * $tracked->sum(fn ($row) => (int) $row->avg_monthly_searches * self::ctr($row->position, $settings['ctr'])) / ($volume * self::ctr(1, $settings['ctr'])),
            ];
        } else {
            $missing[] = 'O3';
        }

        $withAiOverview = $tracked->filter(fn ($row) => in_array('ai_overview', json_decode((string) $row->serp_features, true) ?? [], true));
        $aiOverviewFrom = 'tracked';

        if ($withAiOverview->isEmpty()) {
            $withAiOverview = SeoDomainKeyword::where('domain', $site->domain)
                ->where('country_code', $site->country_code)
                ->where('language_code', strtolower((string) $site->language_code))
                ->whereJsonContains('serp_features', 'ai_overview')
                ->get(['in_ai_overview']);
            $aiOverviewFrom = 'ranked';
        }

        if ($withAiOverview->isNotEmpty()) {
            $components[] = [
                'key'      => 'A2',
                'weight'   => $weights['A2'],
                'keywords' => $withAiOverview->count(),
                'from'     => $aiOverviewFrom,
                'score'    => 100 * $withAiOverview->where('in_ai_overview', true)->count() / $withAiOverview->count(),
            ];
        } else {
            $missing[] = 'A2';
        }

        $order      = array_keys($weights);
        $components = collect($components)->sortBy(fn ($component) => array_search($component['key'], $order, true))->values()->all();

        return $this->result($config, $components, $missing, $benchmarks['O1'] ?? $benchmarks['O2'] ?? $benchmarks['A1'] ?? null, [
            'estimated_traffic'  => $this->overview($site->domain, $site)?->estimated_traffic,
            'non_brand_traffic'  => $relative['O1']($site->domain),
            'brand_terms'        => $brandTerms[$site->domain] ?? [],
            'benchmarks'         => $benchmarks,
        ]);
    }

    /**
     * Estimated traffic minus the traffic of the stored keywords that contain a brand term (lower case, accents removed).
     */
    private function nonBrandTraffic(string $domain, array $brandTerms, SeoSite $site): ?float
    {
        $overview = $this->overview($domain, $site);

        if ($overview === null) {
            return null;
        }

        $terms = array_filter(array_map(fn ($term) => Str::lower(Str::ascii($term)), $brandTerms));

        if (!$terms) {
            return (float) $overview->estimated_traffic;
        }

        $brand = SeoDomainKeyword::where('domain', $domain)
            ->where('country_code', $site->country_code)
            ->where('language_code', strtolower((string) $site->language_code))
            ->get(['keyword', 'estimated_traffic'])
            ->filter(fn ($row) => Str::contains(Str::lower(Str::ascii($row->keyword)), $terms))
            ->sum('estimated_traffic');

        return max(0, (float) $overview->estimated_traffic - $brand);
    }

    private function overview(string $domain, SeoSite $site): ?SeoDomainOverview
    {
        return SeoDomainOverview::where('domain', $domain)
            ->where('country_code', $site->country_code)
            ->where('language_code', strtolower((string) $site->language_code))
            ->orderByDesc('date')
            ->first();
    }

    /**
     * AI mentions of a domain in the answers fetched for this site, on its latest fetch date, summed over platforms.
     */
    private function aiMentions(SeoSite $site, string $domain): ?int
    {
        $mentions = fn () => SeoAiMention::where('seo_site_id', $site->id)->where('domain', $domain);
        $date     = $mentions()->max('date');

        return $date ? (int) $mentions()->where('date', $date)->sum('mentions') : null;
    }

    /**
     * Brand terms of the site, its competitors and the other SEO sites (the country benchmark).
     *
     * @return array<string, array<int, string>>
     */
    private function brandTermsByDomain(SeoSite $site): array
    {
        return SeoSite::pluck('brand_terms', 'domain')->map(fn ($terms) => is_array($terms) ? $terms : (json_decode((string) $terms, true) ?? []))
            ->merge($site->competitors->mapWithKeys(fn ($competitor) => [StoreSerpResult::normaliseDomain($competitor->domain) => $competitor->brand_terms ?? []]))
            ->all();
    }

    /**
     * Click-through rate of a Google position; beyond the last position of the curve, or not ranking, 0.
     */
    private static function ctr(?int $position, array $curve): float
    {
        if (!$position) {
            return 0.0;
        }

        foreach ($curve as $upTo => $ctr) {
            if ($position <= (int) $upTo) {
                return (float) $ctr;
            }
        }

        return 0.0;
    }

    /**
     * Authority Rating = link power against the benchmark (strength of external, dofollow, non-spam
     * referring domains) and link health (share of toxic referring domains and broken backlinks).
     */
    private function authorityRating(SeoSite $site, array $config): array
    {
        $settings = $config['authority_rating'];
        $summary  = SeoBacklinkSummary::where('domain', $site->domain)->orderByDesc('date')->first();

        if (!$summary) {
            return $this->result($config, [], ['link_power', 'link_health']);
        }

        $linkPower = $this->linkPower($site->domain, $settings);
        $benchmark = $this->benchmark($site, $config, fn (string $domain) => SeoBacklinkSummary::where('domain', $domain)->exists() ? $this->linkPower($domain, $settings)['value'] : null);

        $components = [];
        $missing    = [];

        if ($benchmark['type'] !== 'insufficient') {
            $components[] = [
                'key'              => 'link_power',
                'weight'           => $settings['weights']['link_power'],
                'value'            => $linkPower['value'],
                'benchmark_median' => self::median($benchmark['values']),
                'score'            => self::relLog($linkPower['value'], $benchmark['values']),
            ];
        } else {
            $missing[] = 'link_power';
        }

        $toxicShare  = $this->toxicShare($site->domain, $settings);
        $brokenShare = $summary->backlinks > 0 ? min(1, $summary->broken_backlinks / $summary->backlinks) : 0;

        $components[] = [
            'key'          => 'link_health',
            'weight'       => $settings['weights']['link_health'],
            'toxic_share'  => round($toxicShare, 4),
            'broken_share' => round($brokenShare, 4),
            'score'        => max(0, 100 - 50 * $toxicShare - 50 * $brokenShare),
        ];

        return $this->result($config, $components, $missing, [
            'type'    => $benchmark['type'],
            'domains' => $benchmark['domains'],
        ], [
            'link_power'             => $linkPower['value'],
            'referring_main_domains' => $linkPower['referring_main_domains'],
            'capped'                 => $linkPower['capped'],
            'dataforseo_rank'        => $summary->rank,
        ]);
    }

    /**
     * Σ (rank/100)² over the top referring domains by rank, live, from outside the group, dofollow
     * and not spam, one entry per registrable domain at its highest rank. Domains fetched before
     * dofollow and spam were stored count as dofollow and not spam until their next fetch.
     *
     * @return array{value: float, referring_main_domains: int, capped: bool}
     */
    private function linkPower(string $domain, array $settings): array
    {
        $ranks = SeoReferringDomain::where('domain', $domain)
            ->whereNull('lost_at')
            ->where('is_own_website', false)
            ->where(fn ($query) => $query->whereNull('dofollow_pages')->orWhere('dofollow_pages', '>', 0))
            ->where(fn ($query) => $query->whereNull('spam_score')->orWhere('spam_score', '<', $settings['spam_threshold']))
            ->orderByDesc('rank')
            ->limit($settings['top_referring_domains'])
            ->get(['referring_domain', 'rank'])
            ->groupBy(fn ($row) => self::registrableDomain($row->referring_domain))
            ->map(fn (Collection $rows) => (int) $rows->max('rank'));

        $total = (int) SeoBacklinkSummary::where('domain', $domain)->orderByDesc('date')->value('referring_main_domains');

        return [
            'value'                  => round($ranks->sum(fn (int $rank) => ($rank / 100) ** 2), 4),
            'referring_main_domains' => $ranks->count(),
            'capped'                 => $total > $settings['top_referring_domains'],
        ];
    }

    /**
     * Live referring domains from outside the group with a spam score at or above the threshold, as a share of all of them.
     */
    private function toxicShare(string $domain, array $settings): float
    {
        $spamByDomain = SeoReferringDomain::where('domain', $domain)
            ->whereNull('lost_at')
            ->where('is_own_website', false)
            ->get(['referring_domain', 'spam_score'])
            ->groupBy(fn ($row) => self::registrableDomain($row->referring_domain))
            ->map(fn (Collection $rows) => $rows->max('spam_score'));

        return $spamByDomain->isEmpty() ? 0 : $spamByDomain->filter(fn ($spam) => $spam !== null && $spam >= $settings['spam_threshold'])->count() / $spamByDomain->count();
    }

    /**
     * Values to score against: the site's competitors with data, else other sites of the same country
     * audited lately or fetched on schedule; fewer than the minimum makes the relative component unavailable.
     *
     * @param  Closure(string): (float|null)  $value
     * @return array{type: string, domains: int, values: array<int, float>}
     */
    private function benchmark(SeoSite $site, array $config, Closure $value): array
    {
        $minimum     = $config['benchmark']['min_domains'];
        $competitors = $site->competitors->map(fn ($competitor) => StoreSerpResult::normaliseDomain($competitor->domain))->reject(fn ($domain) => $domain === $site->domain)->unique();
        $values      = $competitors->map($value)->filter(fn ($v) => $v !== null)->values();

        if ($values->count() >= $minimum) {
            return ['type' => 'competitors', 'domains' => $values->count(), 'values' => $values->all()];
        }

        $recent = SeoSite::where('country_code', $site->country_code)
            ->where('domain', '!=', $site->domain)
            ->where(fn ($query) => $query->whereIn('id', SeoSite::onSchedule()->select('id'))
                ->orWhereHas('audits', fn ($query) => $query->where('state', SeoAuditStateEnum::COMPLETED)->where('finished_at', '>=', now()->subDays($config['benchmark']['fallback_days']))))
            ->pluck('domain')
            ->unique();

        $values = $recent->map($value)->filter(fn ($v) => $v !== null)->values();

        return $values->count() >= $minimum
            ? ['type' => 'country', 'domains' => $values->count(), 'values' => $values->all()]
            : ['type' => 'insufficient', 'domains' => $values->count(), 'values' => []];
    }

    /**
     * The stored record: available components share the weight of the missing ones, and each
     * loses weight × (100 − its score) points.
     */
    private function result(array $config, array $components, array $missing, ?array $benchmark = null, ?array $details = null): array
    {
        $weights = array_sum(array_column($components, 'weight'));

        $components = array_map(function (array $component) use ($weights) {
            $weightUsed = $weights > 0 ? $component['weight'] / $weights : 0;
            $score      = round($component['score'], 2);

            return [...$component, 'weight_used' => round($weightUsed, 4), 'score' => $score, 'points_lost' => round($weightUsed * (100 - $score), 2)];
        }, $components);

        $score = $components ? round(array_sum(array_map(fn ($c) => $c['weight_used'] * $c['score'], $components)), 2) : null;

        return [
            'score'      => $score,
            'band'       => $score === null ? null : self::band($score, $config['bands']),
            'gate'       => null,
            'margin'     => null,
            'components' => $components,
            'missing'    => $missing,
            'benchmark'  => $benchmark,
            'details'    => $details,
        ];
    }

    /**
     * 50 at the benchmark median, 75 at 10×, 100 at 100×, 25 at 1/10, 0 at 1/100 or for nothing.
     *
     * @param  array<int, float|int>  $benchmark
     */
    public static function relLog(float $value, array $benchmark): float
    {
        $median = self::median($benchmark);

        if ($median <= 0) {
            $nonZero = array_filter($benchmark, fn ($v) => $v > 0);

            if (!$nonZero) {
                return $value > 0 ? 100.0 : 50.0;
            }

            $median = min($nonZero);
        }

        if ($value <= 0) {
            return 0.0;
        }

        return 100 * max(0, min(1, 0.5 + 0.25 * log10($value / $median)));
    }

    /**
     * @param  array<int, float|int>  $values
     */
    public static function median(array $values): float
    {
        if (!$values) {
            return 0.0;
        }

        sort($values);
        $middle = intdiv(count($values), 2);

        return (float) (count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2);
    }

    public static function band(float $score, array $bands): string
    {
        arsort($bands);

        foreach ($bands as $band => $from) {
            if ($score >= $from) {
                return $band;
            }
        }

        return 'weak';
    }

    /**
     * shortcut: a small built-in list instead of the Public Suffix List; add jeremykendall/php-domain-parser if odd suffixes matter.
     */
    public static function registrableDomain(string $host): string
    {
        $host   = StoreSerpResult::normaliseDomain($host);
        $labels = explode('.', $host);
        $count  = count($labels);

        foreach (self::PRIVATE_SUFFIXES as $suffix) {
            if (Str::endsWith($host, '.'.$suffix)) {
                return implode('.', array_slice($labels, -(substr_count($suffix, '.') + 2)));
            }
        }

        if ($count >= 3 && strlen($labels[$count - 1]) === 2 && in_array($labels[$count - 2], self::SECOND_LEVELS, true)) {
            return implode('.', array_slice($labels, -3));
        }

        return implode('.', array_slice($labels, -2));
    }

    public function asCommand(Command $command): int
    {
        $audit = $this->handle(SeoAudit::findOrFail($command->argument('audit')));

        foreach ($audit->scores as $score) {
            $command->line("$score->score_key: ".($score->score ?? 'not available')." ($score->band)".($score->missing ? ' missing: '.implode(', ', $score->missing) : ''));
        }

        return 0;
    }
}
