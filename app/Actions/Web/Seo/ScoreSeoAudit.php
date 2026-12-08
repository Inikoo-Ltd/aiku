<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Models\Web\SeoAudit;
use App\Models\Web\SeoAuditScore;
use App\Models\Web\SeoBacklinkSummary;
use App\Models\Web\SeoReferringDomain;
use App\Models\Web\SeoScoreConfig;
use App\Models\Web\SeoSite;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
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

    public function handle(SeoAudit $audit): SeoAudit
    {
        $config = SeoScoreConfig::current();
        $site   = $audit->seoSite->loadMissing('competitors');

        $scores = [
            'authority_rating' => $this->authorityRating($site, $config->config),
        ];

        foreach ($scores as $key => $score) {
            SeoAuditScore::updateOrCreate(
                ['seo_audit_id' => $audit->id, 'score_key' => $key],
                ['formula_version' => $config->formula_version, ...$score]
            );
        }

        $audit->update(['formula_version' => $config->formula_version]);

        return $audit;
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
     * Values to score against: the site's competitors with data, else other sites audited in the same
     * country lately; fewer than the minimum makes the relative component unavailable.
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
            ->whereHas('audits', fn ($query) => $query->where('state', SeoAuditStateEnum::COMPLETED)->where('finished_at', '>=', now()->subDays($config['benchmark']['fallback_days'])))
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
