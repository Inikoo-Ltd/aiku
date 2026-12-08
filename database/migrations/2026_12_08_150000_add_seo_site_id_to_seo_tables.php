<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use App\Actions\Web\Seo\SyncSeoSites;
use App\Models\Web\SeoCompetitor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Table => the column its SEO site is found by */
    private const array TABLES = [
        'seo_competitors'      => 'shop_id',
        'seo_tracked_keywords' => 'shop_id',
        'seo_keywords'         => 'shop_id',
        'seo_ai_prompts'       => 'shop_id',
        'seo_ai_mentions'      => 'shop_id',
        'crawls'               => 'website_id',
        'crawl_schedules'      => 'website_id',
        'seo_backlinks'        => 'website_id',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedInteger('seo_site_id')->nullable()->index();
                $blueprint->foreign('seo_site_id')->references('id')->on('seo_sites')->nullOnDelete();
            });

            DB::statement("UPDATE $table SET seo_site_id = seo_sites.id FROM seo_sites WHERE seo_sites.$column = $table.$column AND $table.seo_site_id IS NULL");
        }

        Schema::table('seo_competitors', function (Blueprint $blueprint) {
            $blueprint->jsonb('brand_terms')->default('[]');
        });

        SeoCompetitor::each(fn (SeoCompetitor $competitor) => $competitor->update(['brand_terms' => SyncSeoSites::brandTerms($competitor->domain)]));
    }

    public function down(): void
    {
        Schema::table('seo_competitors', fn (Blueprint $blueprint) => $blueprint->dropColumn('brand_terms'));

        foreach (array_keys(self::TABLES) as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['seo_site_id']);
                $blueprint->dropColumn('seo_site_id');
            });
        }
    }
};
