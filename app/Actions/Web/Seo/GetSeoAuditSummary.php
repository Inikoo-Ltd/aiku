<?php

/*
 * Copyright (c) 2026, AW Advantage
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoAudit;
use App\Models\Web\SeoAuditScore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What an audit says in a few sentences and what to do first (INI-687): fixed rules on the figures
 * and scores the audit stored, written in the language of the reader.
 */
class GetSeoAuditSummary
{
    use AsObject;

    public const int MAX_RECOMMENDATIONS = 5;

    /** Points are lost per score, so one weak score must not push the others out of the list */
    private const int MAX_PER_SCORE = 2;

    private const float MIN_POINTS_LOST = 0.5;

    /**
     * @return array{sentences: list<string>, recommendations: list<array{text: string, score: string, points: float|null, route: array{name: string, parameters: array}|null}>}
     */
    public function handle(SeoAudit $audit, ?SeoAudit $previous = null): array
    {
        return [
            'sentences'       => array_values(array_filter([
                $this->scoresSentence($audit),
                $this->trafficSentence($audit),
                $this->changeSentence($audit, $previous),
                $this->competitorsSentence($audit),
            ])),
            'recommendations' => $this->recommendations($audit),
        ];
    }

    private function scoresSentence(SeoAudit $audit): ?string
    {
        $scores = $audit->scores->whereNotNull('score')->sortBy(fn (SeoAuditScore $score) => (float) $score->score)->values();
        if ($scores->isEmpty()) {
            return null;
        }

        $describe = fn (SeoAuditScore $score) => __(':label :score of 100 (:band)', [
            'label' => $this->scoreLabel($score->score_key),
            'score' => $this->number($score->score, 0),
            'band'  => __(ucfirst((string) $score->band)),
        ]);

        return $scores->count() === 1
            ? __('Score: :score.', ['score' => $describe($scores->first())])
            : __('Strongest score: :strongest. Weakest score: :weakest.', ['strongest' => $describe($scores->last()), 'weakest' => $describe($scores->first())]);
    }

    private function trafficSentence(SeoAudit $audit): ?string
    {
        $site = $audit->figures['site'] ?? [];
        if (!isset($site['keywords'], $site['top_10'], $site['estimated_traffic'])) {
            return null;
        }

        return __('Keywords in Google: :keywords, of which in the top 10: :top. Estimated visits a month: :traffic.', [
            'keywords' => $this->number($site['keywords'], 0),
            'top'      => $this->number($site['top_10'], 0),
            'traffic'  => $this->number($site['estimated_traffic'], 0),
        ]);
    }

    private function changeSentence(SeoAudit $audit, ?SeoAudit $previous): ?string
    {
        if (!$previous || $previous->id >= $audit->id) {
            return null;
        }

        $comparison  = CompareSeoAudits::run($audit, $previous);
        $differences = $comparison['formula_changed'] ? collect() : $audit->scores->mapWithKeys(function (SeoAuditScore $score) use ($previous) {
            $before = $previous->scores->firstWhere('score_key', $score->score_key)?->score;

            return [$this->scoreLabel($score->score_key) => $score->score !== null && $before !== null ? round((float) $score->score - (float) $before, 2) : null];
        });
        $traffic     = $comparison['figures']['estimated_traffic']['change'];
        $differences = $differences->put(__('Estimated traffic'), $traffic === null ? null : round($traffic));

        $changes = $differences->filter()->map(fn (float $change, string $label) => $label.' '.($change > 0 ? '+' : '−').$this->number(abs($change), 2));
        $date    = ['date' => self::date($comparison['previous_date'])];

        if ($changes->isNotEmpty()) {
            return __('Since the audit of :date: :changes.', [...$date, 'changes' => $changes->implode(', ')]);
        }

        return $comparison['formula_changed'] || $differences->containsStrict(null)
            ? null
            : __('No change in the scores or the traffic since the audit of :date.', $date);
    }

    private function competitorsSentence(SeoAudit $audit): ?string
    {
        $own         = $audit->figures['site']['estimated_traffic'] ?? null;
        $competitors = collect($audit->figures['competitors'] ?? [])->whereNotNull('estimated_traffic');
        if ($own === null || $competitors->isEmpty()) {
            return null;
        }

        $ahead = $competitors->where('estimated_traffic', '>', $own)->sortBy('estimated_traffic')->values();
        $count = $competitors->count() + 1;

        return $ahead->isEmpty()
            ? __('By estimated traffic the site is first of :count sites compared.', ['count' => $count])
            : __('By estimated traffic the site is number :position of :count sites compared. Next one up: :domain, :traffic visits a month.', [
                'position' => $ahead->count() + 1,
                'count'    => $count,
                'domain'   => $ahead->first()['domain'],
                'traffic'  => $this->number($ahead->first()['estimated_traffic'], 0),
            ]);
    }

    private function recommendations(SeoAudit $audit): array
    {
        $gates = $audit->scores->whereNotNull('gate')->map(fn (SeoAuditScore $score) => [
            'text'   => __('Fix this first: :problem.', ['problem' => $this->gateLabel($score->gate)]),
            'score'  => $this->scoreLabel($score->score_key),
            'points' => null,
            'route'  => $this->crawlRoute($score),
        ])->values();

        return $gates->concat(
            $audit->scores
                ->flatMap(fn (SeoAuditScore $score) => collect($score->components)
                    ->where('points_lost', '>=', self::MIN_POINTS_LOST)
                    ->reject(fn (array $component) => $this->isAheadOfBenchmark($component))
                    ->sortByDesc('points_lost')
                    ->map(fn (array $component) => [
                        'text'   => $this->advice($audit, $component),
                        'score'  => $this->scoreLabel($score->score_key),
                        'points' => (float) $component['points_lost'],
                        'route'  => $this->route($audit, $score, $component),
                    ])
                    ->whereNotNull('text')
                    ->take(self::MAX_PER_SCORE))
                ->sortByDesc('points')
        )->take(self::MAX_RECOMMENDATIONS)->values()->all();
    }

    /** The scale reaches 100 only at a hundred times the median, so a site ahead of its benchmark still loses points */
    private function isAheadOfBenchmark(array $component): bool
    {
        return isset($component['value'], $component['benchmark_median']) && $component['value'] >= $component['benchmark_median'];
    }

    private function advice(SeoAudit $audit, array $component): ?string
    {
        if (isset($component['group'])) {
            return __('Fix the issues of the group ":group". Pages: :count.', [
                'group' => __(ucfirst(str_replace('_', ' ', $component['group']))),
                'count' => $this->number($component['pages'] ?? 0, 0),
            ]);
        }

        $figures = [
            'value'  => $this->number($component['value'] ?? null, 2),
            'median' => $this->number($component['benchmark_median'] ?? null, 2),
            'score'  => $this->number($component['score'] ?? null, 0),
        ];

        return match ($component['key'] ?? null) {
            'O1' => __('Win more visits from searches that do not name the brand. Now: :value a month, benchmark median: :median.', $figures),
            'O2' => __('Move more keywords into the top 10. Now: :value, benchmark median: :median.', $figures),
            'O3' => __('Improve the positions of the tracked keywords. Share of voice: :score of 100.', $figures),
            'A1' => __('Get mentioned in more AI answers. Now: :value, benchmark median: :median.', $figures),
            'A2' => ($component['from'] ?? 'tracked') === 'ranked'
                ? __('Get cited in more AI Overviews of the keywords the site ranks for. Now: :score of 100.', $figures)
                : __('Get cited in more AI Overviews of the tracked keywords. Now: :score of 100.', $figures),
            'link_power' => __('Earn links from more and stronger domains. Link power: :value, benchmark median: :median.', $figures),
            'link_health' => ($component['toxic_share'] ?? 0) > ($component['broken_share'] ?? 0)
                ? __('Review the referring domains outside our group that look toxic: :share% of them.', ['share' => $this->number($component['toxic_share'] * 100, 0)])
                : __('Repair or redirect the pages that broken backlinks point to. Broken backlinks: :count.', ['count' => $this->number($audit->figures['site']['broken_backlinks'] ?? null, 0)]),
            default => null,
        };
    }

    private function route(SeoAudit $audit, SeoAuditScore $score, array $component): ?array
    {
        $tab = match ($component['key'] ?? null) {
            'O1', 'O2', 'O3' => 'keywords',
            'A1', 'A2' => 'ai_visibility',
            'link_power', 'link_health' => 'backlinks',
            default => null,
        };

        return $tab ? ['name' => 'grp.seo.sites.'.$tab, 'parameters' => [$audit->seo_site_id]] : $this->crawlRoute($score);
    }

    private function crawlRoute(SeoAuditScore $score): ?array
    {
        return isset($score->details['crawl_id']) ? ['name' => 'grp.seo.crawler.show', 'parameters' => [$score->details['crawl_id']]] : null;
    }

    private function scoreLabel(string $key): string
    {
        return match ($key) {
            'site_health' => __('Site Health'),
            'visibility' => __('Visibility'),
            'authority_rating' => __('Authority Rating'),
            default => $key,
        };
    }

    private function gateLabel(string $gate): string
    {
        return match ($gate) {
            'homepage_blocked_by_robots' => __('robots.txt blocks the homepage'),
            'homepage_unavailable' => __('The homepage does not answer 200 or is not indexable'),
            'error_urls' => __('A fifth or more of the crawled URLs fail'),
            'homepage_not_https' => __('The homepage is not served over HTTPS'),
            default => $gate,
        };
    }

    private function number(float|int|string|null $value, int $precision): string
    {
        return $value === null ? '-' : Number::format((float) $value, maxPrecision: $precision, locale: app()->getLocale());
    }

    public static function date(?string $date): string
    {
        $locale = app()->getLocale();

        return $date ? Carbon::parse($date)->locale($locale === 'en' ? 'en_GB' : $locale)->isoFormat('ll') : '-';
    }
}
