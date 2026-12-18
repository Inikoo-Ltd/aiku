<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoDomainKeyword;
use App\Models\Web\SeoDomainOverview;
use App\Models\Web\Website;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\DataForSeo\DataForSeoException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The keywords a domain ranks for in the top 100 of one market (up to 1,000, most visitors first)
 * and its organic summary, from one DataForSEO Labs ranked_keywords request, plus its paid search
 * from domain_rank_overview (INI-680). The same request lists the keywords whose AI Overview cites
 * the domain (INI-755): they flag the ranked keyword and give the domain's AI Overview totals, and
 * count in `stored_keywords` so a full list stays fresh. A domain fetched in the last four weeks is
 * not fetched again, so typed-in domains cost once a month at most.
 */
class FetchDomainKeywords
{
    use AsObject;

    public const int FRESH_DAYS = 27;

    public const int MAX_KEYWORDS = 1000;

    /**
     * @throws ValidationException
     * @throws DataForSeoException
     */
    public function handle(string $domain, string $countryCode, string $languageCode, ?Website $website = null, bool $fetchIfMissing = true, int $limit = self::MAX_KEYWORDS): ?SeoDomainOverview
    {
        $domain       = StoreSerpResult::normaliseDomain($domain);
        $countryCode  = strtoupper($countryCode);
        $languageCode = strtolower($languageCode);

        $overview = SeoDomainOverview::where('domain', $domain)
            ->where('country_code', $countryCode)
            ->where('language_code', $languageCode)
            ->orderByDesc('date')
            ->first();

        // Fresh, and holding as many keywords as asked for (a site moving from Free to Paid asks for more)
        $isFresh = $overview && $overview->date->gte(today()->subDays(self::FRESH_DAYS))
            && $overview->stored_keywords >= min($limit, $overview->organic_keywords)
            && $overview->ai_overview_keywords !== null;

        if ($isFresh || !$fetchIfMissing || $domain === '') {
            return $overview;
        }

        $client = DataForSeoClient::make();

        if (!$client) {
            return $overview;
        }

        $limit = max($limit, (int) $overview?->stored_keywords);

        [$locationCode, $labsLanguageCode] = GetKeywordIdeas::make()->location($client, $countryCode, $languageCode);

        $result = Arr::first($client->live('dataforseo_labs/google/ranked_keywords/live', [
            'target'        => $domain,
            'location_code' => $locationCode,
            'language_code' => $labsLanguageCode,
            'item_types'    => ['organic', 'ai_overview_reference'],
            'limit'         => min($limit, self::MAX_KEYWORDS),
            // The keywords that bring the most visitors (INI-673), not the biggest ones where the domain ranks far down
            'order_by'      => ['ranked_serp_element.serp_item.etv,desc'],
        ], $website)) ?? [];

        $now   = now();
        $items = collect(Arr::get($result, 'items') ?? []);
        $cited = $items->filter(fn (array $item) => Arr::get($item, 'ranked_serp_element.serp_item.type') === 'ai_overview_reference')
            ->map(fn (array $item) => Str::lower((string) Arr::get($item, 'keyword_data.keyword')))
            ->flip();
        $rows = $items->reject(fn (array $item) => Arr::get($item, 'ranked_serp_element.serp_item.type') === 'ai_overview_reference')
            ->map(fn (array $item) => [
                'domain'             => $domain,
                'country_code'       => $countryCode,
                'language_code'      => $languageCode,
                'keyword'            => Str::limit(Str::lower((string) Arr::get($item, 'keyword_data.keyword')), 255, ''),
                'position'           => (int) Arr::get($item, 'ranked_serp_element.serp_item.rank_group'),
                'url'                => Arr::get($item, 'ranked_serp_element.serp_item.url'),
                'search_volume'      => Arr::get($item, 'keyword_data.keyword_info.search_volume'),
                'estimated_traffic'  => Arr::get($item, 'ranked_serp_element.serp_item.etv'),
                'keyword_difficulty' => Arr::get($item, 'keyword_data.keyword_properties.keyword_difficulty') ?: null,
                'intent'             => Arr::get($item, 'keyword_data.search_intent_info.main_intent'),
                'serp_features'      => json_encode(Arr::get($item, 'keyword_data.serp_info.serp_item_types') ?? []),
                'in_ai_overview'     => $cited->has(Str::lower((string) Arr::get($item, 'keyword_data.keyword'))),
                'fetched_at'         => $now,
                'created_at'         => $now,
                'updated_at'         => $now,
            ])
            ->filter(fn (array $row) => $row['keyword'] !== '' && $row['position'] > 0)
            ->unique('keyword')
            ->values();

        $organic    = Arr::get($result, 'metrics.organic') ?? [];
        $aiOverview = Arr::get($result, 'metrics.ai_overview_reference') ?? [];
        $paid       = $this->paid($client, $domain, $locationCode, $labsLanguageCode, $website);

        return DB::transaction(function () use ($domain, $countryCode, $languageCode, $items, $rows, $organic, $aiOverview, $paid) {
            SeoDomainKeyword::where('domain', $domain)
                ->where('country_code', $countryCode)
                ->where('language_code', $languageCode)
                ->delete();

            foreach ($rows->chunk(500) as $chunk) {
                SeoDomainKeyword::insert($chunk->all());
            }

            return SeoDomainOverview::updateOrCreate(
                ['domain' => $domain, 'country_code' => $countryCode, 'language_code' => $languageCode, 'date' => today()],
                [
                    'organic_keywords'  => (int) Arr::get($organic, 'count', 0),
                    'estimated_traffic' => round((float) Arr::get($organic, 'etv', 0), 2),
                    'top_3'             => (int) Arr::get($organic, 'pos_1', 0) + (int) Arr::get($organic, 'pos_2_3', 0),
                    'top_10'            => (int) Arr::get($organic, 'pos_1', 0) + (int) Arr::get($organic, 'pos_2_3', 0) + (int) Arr::get($organic, 'pos_4_10', 0),
                    'stored_keywords'   => $items->count(),
                    'ai_overview_keywords' => (int) Arr::get($aiOverview, 'count', 0),
                    'ai_overview_traffic'  => round((float) Arr::get($aiOverview, 'etv', 0), 2),
                    // Traffic value: what the estimated traffic would cost in Google Ads (USD), not money earned
                    'traffic_value'      => round((float) Arr::get($organic, 'estimated_paid_traffic_cost', 0), 2),
                    'positions'          => collect($organic)->filter(fn ($count, $key) => str_starts_with($key, 'pos_'))
                        ->mapWithKeys(fn ($count, $key) => [substr($key, 4) => (int) $count])->all(),
                    'new_keywords'       => Arr::get($organic, 'is_new'),
                    'up_keywords'        => Arr::get($organic, 'is_up'),
                    'down_keywords'      => Arr::get($organic, 'is_down'),
                    'lost_keywords'      => Arr::get($organic, 'is_lost'),
                    'paid_keywords'      => $paid !== null ? (int) Arr::get($paid, 'count', 0) : null,
                    'paid_traffic'       => $paid !== null ? round((float) Arr::get($paid, 'etv', 0), 2) : null,
                    'paid_traffic_value' => $paid !== null ? round((float) Arr::get($paid, 'estimated_paid_traffic_cost', 0), 2) : null,
                ]
            );
        });
    }

    /**
     * Paid search metrics: ranked_keywords only gives them when paid rows take places in the keyword list,
     * so they come from domain_rank_overview. Null when that request fails; the organic figures are kept.
     */
    private function paid(DataForSeoClient $client, string $domain, int $locationCode, string $languageCode, ?Website $website): ?array
    {
        try {
            $result = Arr::first($client->live('dataforseo_labs/google/domain_rank_overview/live', [
                'target'        => $domain,
                'location_code' => $locationCode,
                'language_code' => $languageCode,
            ], $website)) ?? [];
        } catch (DataForSeoException) {
            return null;
        }

        return Arr::get($result, 'items.0.metrics.paid') ?? ['count' => 0, 'etv' => 0, 'estimated_paid_traffic_cost' => 0];
    }
}
