<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Helpers\Country;
use App\Models\Helpers\Language;
use App\Models\Web\SeoAiAnswer;
use App\Models\Web\SeoAiCitation;
use App\Models\Web\SeoAiMention;
use App\Models\Web\SeoAiPrompt;
use App\Models\Web\SeoCompetitor;
use App\Models\Web\SeoSite;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What the AI visibility page shows for one SEO site. Rates are over the answers of the last `DAYS` days
 * (about four weekly runs per prompt), because ChatGPT changes its answer between runs and one answer
 * says little. The trend is the weekly mention rate of the last `WEEKS` weeks.
 */
class GetSeoAiVisibility
{
    use AsObject;

    public const int DAYS = 28;

    public const int WEEKS = 12;

    private const int TOP_DOMAINS = 15;

    public function overview(SeoSite $site): array
    {
        $competitors = $site->competitors()->orderBy('domain')->get();
        $since       = today()->subDays(self::DAYS - 1);
        $answers     = $this->answers($site, today()->subWeeks(self::WEEKS)->startOfWeek());
        $recent      = $answers->filter(fn (SeoAiAnswer $answer) => $answer->date->gte($since));
        $activeIds   = $site->aiPrompts()->where('is_active', true)->pluck('id');

        return [
            'days'    => self::DAYS,
            // Our live websites are asked every week; an external site when Fetch data is pressed (INI-713)
            'isScheduled' => $site->ownership === SeoSiteOwnershipEnum::INTERNAL,
            'prompts' => [
                'active'   => $activeIds->count(),
                'answered' => $recent->pluck('prompt_id')->unique()->intersect($activeIds)->count(),
            ],
            'brands'  => [
                $this->brandRow($recent, null, $site->domain, implode(', ', StoreSeoAiAnswer::brandNames($site))),
                ...$competitors->map(fn (SeoCompetitor $competitor) => $this->brandRow($recent, $competitor->id, $competitor->domain, $competitor->label))->all(),
            ],
            'trend'   => $this->trend($answers, $competitors),
            'llm_mentions' => $this->llmMentions($site, $competitors),
        ];
    }

    /**
     * How ChatGPT names and cites the site in the answers of the last `DAYS` days, for the audit (INI-755);
     * null when its prompts have no answer yet.
     */
    public function ourShare(SeoSite $site): ?array
    {
        $answers = $this->answers($site, today()->subDays(self::DAYS - 1));

        return $answers->isEmpty() ? null : $this->brandRow($answers, null, $site->domain, null);
    }

    public function prompts(SeoSite $site): array
    {
        $since       = today()->subDays(self::DAYS - 1);
        $competitors = $site->competitors->keyBy('id');
        $prompts     = $site->aiPrompts()->orderByDesc('is_active')->orderBy('prompt')->get();

        $answers = SeoAiAnswer::query()
            ->whereIn('prompt_id', $prompts->pluck('id'))
            ->where('date', '>=', $since)
            ->orderByDesc('date')
            ->get(['id', 'prompt_id', 'date', 'is_mentioned', 'is_cited'])
            ->groupBy('prompt_id');

        $latest = SeoAiAnswer::query()
            ->whereIn('id', DB::table('seo_ai_answers')->whereIn('prompt_id', $prompts->pluck('id'))->selectRaw('MAX(id)')->groupBy('prompt_id'))
            ->with(['citations' => fn ($query) => $query->orderBy('position')])
            ->get()
            ->keyBy('prompt_id');

        return $prompts->map(function (SeoAiPrompt $prompt) use ($answers, $latest, $competitors, $site) {
            $runs   = $answers->get($prompt->id, collect());
            $answer = $latest->get($prompt->id);

            return [
                'id'            => $prompt->id,
                'prompt'        => $prompt->prompt,
                'country_code'  => $prompt->country_code,
                'language_code' => $prompt->language_code,
                'is_active'     => $prompt->is_active,
                'is_pending'    => $prompt->queued_at !== null,
                'runs'          => $runs->count(),
                'mentioned'     => $runs->where('is_mentioned', true)->count(),
                'cited'         => $runs->where('is_cited', true)->count(),
                'latest'        => $answer ? [
                    'date'             => $answer->date->toDateString(),
                    'model'            => $answer->model,
                    'is_mentioned'     => $answer->is_mentioned,
                    'brand_position'   => $answer->brand_position,
                    'is_cited'         => $answer->is_cited,
                    'brands'           => $answer->brands ?? [],
                    'competitors'      => collect($answer->competitors ?? [])
                        ->filter(fn (array $competitor) => $competitor['is_mentioned'] || $competitor['is_cited'])
                        ->map(fn (array $competitor) => [
                            'name'         => $competitors->get($competitor['competitor_id'])?->label ?: $competitors->get($competitor['competitor_id'])?->domain,
                            'is_mentioned' => $competitor['is_mentioned'],
                            'is_cited'     => $competitor['is_cited'],
                        ])
                        ->filter(fn (array $competitor) => $competitor['name'])
                        ->values()
                        ->all(),
                    'our_citations'    => $answer->citations->filter(fn ($citation) => $this->isOurs($site, $citation))->map(fn ($citation) => ['url' => $citation->url, 'title' => $citation->title])->values()->all(),
                    'citations'        => $answer->citations->map(fn ($citation) => ['url' => $citation->url, 'domain' => $citation->domain, 'title' => $citation->title, 'is_ours' => $this->isOurs($site, $citation)])->values()->all(),
                    'answer'           => $answer->answer,
                    'check_url'        => $answer->check_url,
                ] : null,
                'update_route'  => [
                    'name'       => 'grp.models.seo_ai_prompt.update',
                    'parameters' => [$prompt->id],
                    'method'     => 'patch',
                ],
                'delete_route'  => [
                    'name'       => 'grp.models.seo_ai_prompt.delete',
                    'parameters' => [$prompt->id],
                    'method'     => 'delete',
                ],
            ];
        })->all();
    }

    public function citedPages(SeoSite $site): array
    {
        $since   = today()->subDays(self::DAYS - 1)->toDateString();
        $website = $site->ownership === SeoSiteOwnershipEnum::INTERNAL ? $site->website : null;
        $shop    = $site->shop;

        $base = DB::table('seo_ai_citations')
            ->join('seo_ai_answers', 'seo_ai_answers.id', '=', 'seo_ai_citations.answer_id')
            ->join('seo_ai_prompts', 'seo_ai_prompts.id', '=', 'seo_ai_answers.prompt_id')
            ->where('seo_ai_prompts.seo_site_id', $site->id)
            ->where('seo_ai_answers.date', '>=', $since);

        $pages = (clone $base)
            ->leftJoin('webpages', 'webpages.id', '=', 'seo_ai_citations.webpage_id')
            ->when(
                $website,
                fn ($query) => $query->where('seo_ai_citations.website_id', $website->id),
                fn ($query) => $query->where(fn ($query) => $this->whereSiteDomain($query, $site))
            )
            ->groupBy('seo_ai_citations.url', 'webpages.id', 'webpages.code', 'webpages.slug')
            ->select('seo_ai_citations.url', 'webpages.id as webpage_id', 'webpages.code as webpage_code', 'webpages.slug as webpage_slug')
            ->selectRaw('COUNT(DISTINCT seo_ai_answers.prompt_id) AS prompts')
            ->selectRaw('COUNT(*) AS citations')
            ->selectRaw('MAX(seo_ai_answers.date) AS last_cited')
            ->selectRaw('MIN(seo_ai_citations.position) AS best_position')
            ->orderByDesc('prompts')
            ->orderByDesc('citations')
            ->get()
            ->map(fn ($page) => [
                'url'           => $page->url,
                'webpage_code'  => $page->webpage_code,
                'webpage_route' => $page->webpage_slug && $shop && $website ? [
                    'name'       => 'grp.org.shops.show.web.webpages.show',
                    'parameters' => [$shop->organisation->slug, $shop->slug, $website->slug, $page->webpage_slug],
                ] : null,
                'prompts'       => (int) $page->prompts,
                'citations'     => (int) $page->citations,
                'best_position' => (int) $page->best_position,
                'last_cited'    => $page->last_cited,
            ])
            ->all();

        $competitors = $site->competitors->keyBy('id');

        $domains = (clone $base)
            ->groupBy('seo_ai_citations.domain')
            ->select('seo_ai_citations.domain')
            ->selectRaw('COUNT(DISTINCT seo_ai_answers.prompt_id) AS prompts')
            ->selectRaw('COUNT(*) AS citations')
            ->selectRaw('MAX(seo_ai_citations.competitor_id) AS competitor_id')
            ->when(
                $site->ownership === SeoSiteOwnershipEnum::INTERNAL,
                fn ($query) => $query->selectRaw('BOOL_OR(seo_ai_citations.website_id IS NOT NULL) AS is_ours'),
                fn ($query) => $query->selectRaw('BOOL_OR(lower(seo_ai_citations.domain) = ? OR lower(seo_ai_citations.domain) LIKE ?) AS is_ours', [$site->domain, '%.'.$site->domain])
            )
            ->orderByDesc('prompts')
            ->orderByDesc('citations')
            ->limit(self::TOP_DOMAINS)
            ->get()
            ->map(fn ($domain) => [
                'domain'     => $domain->domain,
                'prompts'    => (int) $domain->prompts,
                'citations'  => (int) $domain->citations,
                'competitor' => $domain->competitor_id ? ($competitors->get($domain->competitor_id)?->label ?: $competitors->get($domain->competitor_id)?->domain) : null,
                'is_ours'    => (bool) $domain->is_ours,
            ])
            ->all();

        return [
            'days'    => self::DAYS,
            'pages'   => $pages,
            'domains' => $domains,
        ];
    }

    /**
     * A citation of our websites for our own sites, of the site's domain for an external one.
     */
    private function isOurs(SeoSite $site, SeoAiCitation $citation): bool
    {
        return $site->ownership === SeoSiteOwnershipEnum::INTERNAL ? $citation->website_id !== null : StoreSerpResult::isDomain($citation->domain, $site->domain);
    }

    private function whereSiteDomain($query, SeoSite $site): void
    {
        $query->whereRaw('lower(seo_ai_citations.domain) = ?', [$site->domain])
            ->orWhereRaw('lower(seo_ai_citations.domain) LIKE ?', ['%.'.$site->domain]);
    }

    /**
     * @return Collection<int, SeoAiAnswer>
     */
    private function answers(SeoSite $site, Carbon $since): Collection
    {
        return SeoAiAnswer::query()
            ->whereIn('prompt_id', $site->aiPrompts()->select('id'))
            ->where('date', '>=', $since)
            ->get(['id', 'prompt_id', 'date', 'is_mentioned', 'is_cited', 'brand_position', 'competitors']);
    }

    /**
     * @param  Collection<int, SeoAiAnswer>  $answers
     */
    private function brandRow(Collection $answers, ?int $competitorId, string $domain, ?string $label): array
    {
        $results = $answers->map(fn (SeoAiAnswer $answer) => $competitorId === null
            ? ['is_mentioned' => $answer->is_mentioned, 'is_cited' => $answer->is_cited, 'brand_position' => $answer->brand_position]
            : Arr::first($answer->competitors ?? [], fn (array $competitor) => $competitor['competitor_id'] === $competitorId) ?? ['is_mentioned' => false, 'is_cited' => false, 'brand_position' => null]);

        $count     = $results->count();
        $positions = $results->pluck('brand_position')->filter();

        return [
            'competitor_id'  => $competitorId,
            'is_ours'        => $competitorId === null,
            'domain'         => $domain,
            'label'          => $label,
            'answers'        => $count,
            'mentioned'      => $results->where('is_mentioned', true)->count(),
            'cited'          => $results->where('is_cited', true)->count(),
            'mention_rate'   => $count ? round($results->where('is_mentioned', true)->count() / $count * 100, 1) : null,
            'citation_rate'  => $count ? round($results->where('is_cited', true)->count() / $count * 100, 1) : null,
            'brand_position' => $positions->isNotEmpty() ? round($positions->avg(), 1) : null,
        ];
    }

    /**
     * @param  Collection<int, SeoAiAnswer>  $answers
     * @param  Collection<int, SeoCompetitor>  $competitors
     */
    private function trend(Collection $answers, Collection $competitors): array
    {
        return $answers
            ->groupBy(fn (SeoAiAnswer $answer) => $answer->date->copy()->startOfWeek()->toDateString())
            ->sortKeys()
            ->map(fn (Collection $week, string $start) => [
                'week'        => $start,
                'answers'     => $week->count(),
                'ours'        => round($week->where('is_mentioned', true)->count() / $week->count() * 100, 1),
                'competitors' => $competitors->mapWithKeys(fn (SeoCompetitor $competitor) => [
                    $competitor->id => round($week->filter(fn (SeoAiAnswer $answer) => (bool) Arr::get(Arr::first($answer->competitors ?? [], fn (array $row) => $row['competitor_id'] === $competitor->id), 'is_mentioned'))->count() / $week->count() * 100, 1),
                ])->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The latest LLM Mentions fetch per platform, with each domain's share of all the mentions
     * fetched and its count in the fetch before.
     *
     * @param  Collection<int, SeoCompetitor>  $competitors
     */
    private function llmMentions(SeoSite $site, Collection $competitors): array
    {
        $labels = $competitors->keyBy('id');

        return SeoAiMention::where('seo_site_id', $site->id)
            ->orderByDesc('date')
            ->get()
            ->groupBy('platform')
            ->map(function (Collection $rows, string $platform) use ($site, $labels) {
                $dates    = $rows->pluck('date')->map(fn (Carbon $date) => $date->toDateString())->unique()->values();
                $latest   = $rows->filter(fn (SeoAiMention $row) => $row->date->toDateString() === $dates->first());
                $previous = $dates->count() > 1 ? $rows->filter(fn (SeoAiMention $row) => $row->date->toDateString() === $dates->get(1))->keyBy('domain') : collect();
                $total    = $latest->sum('mentions');
                $first    = $latest->first();

                return [
                    'platform'      => $platform,
                    'date'          => $dates->first(),
                    'previous_date' => $dates->get(1),
                    'country'       => $first->location_code === FetchSeoAiMentions::US_LOCATION_CODE ? __('United States') : Country::where('code', $site->country_code)->value('name'),
                    'language'      => Language::where('code', $first->language_code)->value('name') ?? $first->language_code,
                    'rows'          => $latest
                        ->sortByDesc('mentions')
                        ->map(fn (SeoAiMention $row) => [
                            'domain'            => $row->domain,
                            'label'             => $row->competitor_id ? $labels->get($row->competitor_id)?->label : ($site->website?->name ?? $site->domain),
                            'is_ours'           => $row->competitor_id === null,
                            'mentions'          => $row->mentions,
                            'previous_mentions' => $previous->get($row->domain)?->mentions,
                            'ai_search_volume'  => $row->ai_search_volume,
                            'share'             => $total ? round($row->mentions / $total * 100, 1) : null,
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->sortKeys()
            ->values()
            ->all();
    }
}
