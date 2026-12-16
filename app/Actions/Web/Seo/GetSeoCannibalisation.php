<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Enums\Web\Seo\SeoSiteStatusEnum;
use App\Models\Web\SeoDomainKeyword;
use App\Models\Web\SeoSite;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Cross-domain cannibalisation of our own SEO site (INI-756): the keywords both the site and another
 * of our group domains rank for in the site's own market, where the other domain ranks above it.
 * Keywords with the other domain's brand terms are left out: that domain is meant to win them. The
 * other domains are the group's active internal SEO sites in the same language, read from the
 * ranked keywords Aiku keeps; FetchCompetitorResearch fetches their top `SIBLING_KEYWORDS` in the
 * site's market.
 */
class GetSeoCannibalisation
{
    use AsObject;

    public const int SIBLING_KEYWORDS = 100;

    public const int TOP_ROWS = 5;

    /**
     * @return Collection<int, string>
     */
    public static function siblings(SeoSite $site): Collection
    {
        if ($site->ownership !== SeoSiteOwnershipEnum::INTERNAL || !$site->country_code || !$site->language_code) {
            return collect();
        }

        $domain = StoreSerpResult::normaliseDomain($site->domain);

        return SeoSite::where('group_id', $site->group_id)
            ->where('ownership', SeoSiteOwnershipEnum::INTERNAL)
            ->where('status', SeoSiteStatusEnum::ACTIVE)
            ->where('language_code', $site->language_code)
            ->pluck('domain')
            ->map(fn (string $sibling) => StoreSerpResult::normaliseDomain($sibling))
            ->reject(fn (string $sibling) => $sibling === '' || $sibling === $domain)
            ->unique()
            ->values();
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, keywords: int|null, traffic: float|null, siblings: array<int, string>}
     */
    public function handle(SeoSite $site): array
    {
        $siblings = self::siblings($site);

        if ($siblings->isEmpty()) {
            return ['rows' => [], 'keywords' => null, 'traffic' => null, 'siblings' => []];
        }

        $domain   = StoreSerpResult::normaliseDomain($site->domain);
        $brands   = SeoSite::where('group_id', $site->group_id)->whereIn('domain', $siblings)->pluck('brand_terms', 'domain')
            ->map(fn ($terms) => collect(is_array($terms) ? $terms : (json_decode((string) $terms, true) ?? []))->map(fn ($term) => self::compact((string) $term))->filter()->all());
        $rankings = SeoDomainKeyword::whereIn('domain', [$domain, ...$siblings])
            ->where('country_code', $site->country_code)
            ->where('language_code', strtolower((string) $site->language_code))
            ->get(['domain', 'keyword', 'position', 'url', 'search_volume', 'estimated_traffic']);

        $ours = $rankings->where('domain', $domain)->keyBy('keyword');

        $rows = $rankings->where('domain', '!=', $domain)
            ->filter(fn (SeoDomainKeyword $sibling) => $ours->has($sibling->keyword) && $sibling->position < $ours->get($sibling->keyword)->position)
            ->reject(fn (SeoDomainKeyword $sibling) => Str::contains(self::compact($sibling->keyword), $brands->get($sibling->domain, [])))
            ->groupBy('keyword')
            ->map(fn (Collection $sibling) => $sibling->sortBy('position')->first())
            ->map(fn (SeoDomainKeyword $best) => [
                'keyword'          => $best->keyword,
                'search_volume'    => $best->search_volume,
                'position'         => $ours->get($best->keyword)->position,
                'url'              => $ours->get($best->keyword)->url,
                'sibling_domain'   => $best->domain,
                'sibling_position' => $best->position,
                'sibling_url'      => $best->url,
                'traffic'          => $best->estimated_traffic !== null ? round((float) $best->estimated_traffic, 2) : null,
            ])
            ->sortByDesc('traffic')
            ->values();

        return [
            'rows'     => $rows->all(),
            'keywords' => $rows->count(),
            'traffic'  => round($rows->sum('traffic'), 2),
            'siblings' => $siblings->all(),
        ];
    }

    private static function compact(string $text): string
    {
        return str_replace([' ', '-'], '', Str::lower(Str::ascii($text)));
    }
}
