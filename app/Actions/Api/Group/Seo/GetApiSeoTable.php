<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Fri, 04 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Api\Group\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Web\Seo\ExportSeoTable;
use App\Models\Catalogue\Shop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;

/**
 * One SEO table of a shop for the Looker Studio connector (HELP-5114): the same rows as its Excel
 * export, with a type per field so Looker Studio can sum the numbers and chart the dates.
 */
class GetApiSeoTable extends OrgAction
{
    use WithShopPpcPermissions;

    /**
     * Not research nor keyword_gap: they spend DataForSEO credit on a cache miss and Looker Studio
     * refreshes often. Not conversions: it holds customer names and emails.
     */
    public const array TABLES = ['rankings', 'tracked_keywords', 'top_pages', 'missing_pages', 'referring_domains', 'backlinks', 'search_queries', 'search_opportunities', 'ranking_history', 'domain_traffic'];

    /** The tables that need only the shop's SEO site, not its website. */
    private const array SITE_TABLES = ['rankings', 'tracked_keywords', 'ranking_history'];

    /** The tables Looker Studio's date range filters; the others are the latest state. */
    public const array DATED_TABLES = ['top_pages', 'search_queries', 'search_opportunities', 'ranking_history', 'domain_traffic'];

    private const array NUMBER_FIELDS = [
        'position', 'previous_position', 'monthly_searches', 'kd', 'search_console_position_28_days',
        'visitors', 'previous_visitors', 'page_views', 'previous_page_views', 'avg_time_on_page_s', 'conversion',
        'search_clicks', 'previous_search_clicks', 'impressions', 'previous_impressions', 'queries',
        'referring_domains', 'backlinks', 'ai_prompts_citing_28_days', 'clicks', 'ctr', 'pages', 'hits',
        'rank', 'visits', 'customers', 'orders', 'revenue', 'domain_rank',
        'organic_traffic', 'organic_keywords', 'paid_traffic', 'paid_keywords',
        'site_health', 'visibility', 'authority_rating', 'keywords', 'top_3', 'top_10', 'estimated_traffic', 'traffic_value',
        'broken_backlinks', 'spam_score', 'new_keywords', 'lost_keywords', 'up_keywords', 'down_keywords',
        'ai_overview_keywords', 'ai_mentions',
    ];

    private const array DATE_FIELDS = ['date', 'month', 'last_checked', 'added', 'last_seen', 'first_seen', 'lost'];

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewSeo($request->user(), $this->shop);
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
    public function handle(Shop $shop, string $table, ActionRequest $request): array
    {
        [$headings, $rows] = ExportSeoTable::make()->table($shop, $table, $request);

        return self::typed($headings, $rows);
    }

    /**
     * Headings and rows of an export table, with a type per field for Looker Studio.
     *
     * @param  array<int, string>  $headings
     * @param  array<int, array<int, mixed>>  $rows
     *
     * @return array{fields: array<int, array{name: string, label: string, type: string}>, rows: array<int, array<int, mixed>>}
     */
    public static function typed(array $headings, array $rows): array
    {
        $fields = array_map(function (string $heading) {
            $name = Str::slug($heading, '_');

            return [
                'name'  => $name,
                'label' => $heading,
                'type'  => match (true) {
                    in_array($name, self::NUMBER_FIELDS, true) => 'NUMBER',
                    in_array($name, self::DATE_FIELDS, true)   => 'YEAR_MONTH_DAY',
                    default                                    => 'STRING',
                },
            ];
        }, $headings);

        return [
            'fields' => $fields,
            'rows'   => array_map(fn (array $row) => array_map(fn (array $field, mixed $value) => match (true) {
                $value === null || $value === '' => null,
                $field['type'] === 'NUMBER'      => (float) $value,
                $field['type'] === 'YEAR_MONTH_DAY' => Carbon::parse($value)->format('Ymd'),
                default                          => (string) $value,
            }, $fields, $row), $rows),
        ];
    }

    public function asController(Shop $shop, string $table, ActionRequest $request): array
    {
        abort_unless(in_array($table, self::TABLES, true), 404);

        $this->initialisationFromShop($shop, $request);

        /* A shop without a website in Aiku (a Faire shop, HatiNest) has no data for the website tables,
           and the keyword tables need its SEO site. Say so, rather than a bare 404 the connector can
           only report as refused (HELP-5402). */
        abort_unless(
            $shop->website || ($shop->seoSite && in_array($table, self::SITE_TABLES, true)),
            422,
            __(':shop has no website in Aiku, so this table has no data for it. For a website without a shop, pick its SEO site ("Site: …") in the Shop list.', ['shop' => $shop->name])
        );

        return $this->handle($shop, $table, $request);
    }
}
