<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 30 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Api\Group\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Web\Crawl\UI\IndexSiteAuditIssuePages;
use App\Actions\Web\Seo\ExportSeoTable;
use App\Enums\Web\Crawl\CrawlIssueTypeEnum;
use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Models\Web\SeoAudit;
use App\Models\Web\SeoSite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

/**
 * One SEO table of an SEO site without a shop (an external site) for the Looker Studio connector
 * (HELP-5402): its audits, the issues of its latest site audit and its keyword and backlink tables.
 * A table the site has no data for comes back empty, with its fields.
 */
class GetApiSeoSiteTable extends OrgAction
{
    use WithShopPpcPermissions;

    /** The keyword and backlink tables, as in the site's Excel export; research is left out, it spends DataForSEO credit */
    private const array EXPORT_TABLES = ['rankings', 'tracked_keywords', 'ranking_history', 'referring_domains', 'backlinks'];

    public const array TABLES = ['audits', 'audit_issues', ...self::EXPORT_TABLES];

    private const array SCORES = ['site_health' => 'Site Health', 'visibility' => 'Visibility', 'authority_rating' => 'Authority Rating'];

    /** Figures of the site the audit stored, by heading */
    private const array FIGURES = [
        'Keywords'             => 'keywords',
        'Top 3'                => 'top_3',
        'Top 10'               => 'top_10',
        'Estimated traffic'    => 'estimated_traffic',
        'Traffic value'        => 'traffic_value',
        'Domain rank'          => 'rank',
        'Backlinks'            => 'backlinks',
        'Referring domains'    => 'referring_domains',
        'Broken backlinks'     => 'broken_backlinks',
        'Spam score'           => 'spam_score',
        'New keywords'         => 'new_keywords',
        'Lost keywords'        => 'lost_keywords',
        'Up keywords'          => 'up_keywords',
        'Down keywords'        => 'down_keywords',
        'AI Overview keywords' => 'ai_overview_keywords',
        'AI mentions'          => 'ai_mentions',
    ];

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to'   => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array{fields: array<int, array{name: string, label: string, type: string}>, rows: array<int, array<int, mixed>>}
     */
    public function handle(SeoSite $seoSite, string $table, ActionRequest $request): array
    {
        [$headings, $rows] = match ($table) {
            'audits'       => $this->audits($seoSite, $request),
            'audit_issues' => $this->auditIssues($seoSite),
            default        => ExportSeoTable::make()->siteTable($seoSite, $table, $request),
        };

        return GetApiSeoTable::typed($headings, $rows);
    }

    /**
     * One row per finished audit in the period: its scores and the figures of the site it stored.
     */
    private function audits(SeoSite $site, ActionRequest $request): array
    {
        $headings = ['Date'];
        foreach (self::SCORES as $label) {
            $headings[] = $label;
            $headings[] = $label.' band';
        }

        $audits = SeoAudit::where('seo_site_id', $site->id)
            ->where('state', SeoAuditStateEnum::COMPLETED)
            ->whereNotNull('finished_at')
            ->when($request->query('from'), fn ($query, $from) => $query->where('finished_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($request->query('to'), fn ($query, $to) => $query->where('finished_at', '<=', Carbon::parse($to)->endOfDay()))
            ->with('scores')
            ->orderByDesc('finished_at')
            ->get();

        return [
            [...$headings, ...array_keys(self::FIGURES)],
            $audits->map(function (SeoAudit $audit) {
                $row = [$audit->finished_at->toDateString()];
                foreach (array_keys(self::SCORES) as $key) {
                    $score = $audit->scores->firstWhere('score_key', $key);
                    $row[] = $score?->score;
                    $row[] = $score?->band;
                }
                foreach (self::FIGURES as $figure) {
                    $row[] = $audit->figures['site'][$figure] ?? null;
                }

                return $row;
            })->all(),
        ];
    }

    /**
     * The issues of the latest finished site audit, with the number of pages each was found on.
     */
    private function auditIssues(SeoSite $site): array
    {
        $headings = ['Date', 'Issue', 'Severity', 'Pages'];
        $audit    = IndexSiteAuditIssuePages::make()->latestAudit($site);

        if (!$audit) {
            return [$headings, []];
        }

        $labels = CrawlIssueTypeEnum::labels();

        return [
            $headings,
            DB::table('crawl_issues')
                ->where('crawl_id', $audit->id)
                ->groupBy('type', 'severity')
                ->orderByRaw('COUNT(DISTINCT crawl_page_id) DESC')
                ->selectRaw('type, severity, COUNT(DISTINCT crawl_page_id) as pages')
                ->get()
                ->map(fn ($row) => [
                    ($audit->end_at ?? $audit->created_at)?->toDateString(),
                    $labels[$row->type] ?? $row->type,
                    $row->severity,
                    (int) $row->pages,
                ])
                ->all(),
        ];
    }

    public function asController(SeoSite $seoSite, string $table, ActionRequest $request): array
    {
        abort_unless(in_array($table, self::TABLES, true), 404);
        abort_unless($seoSite->group_id === group()->id, 404);

        $this->initialisationFromGroup(group(), $request);

        return $this->handle($seoSite, $table, $request);
    }
}
