<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keywords move to the SEO site (INI-711): tracked keywords, keyword metrics and keyword tags of an
 * external site have no shop, so they are unique per SEO site, and tags get the SEO site too.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_keyword_tags', function (Blueprint $table) {
            $table->unsignedInteger('seo_site_id')->nullable()->index();
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->nullOnDelete();
        });

        DB::statement('UPDATE seo_keyword_tags SET seo_site_id = seo_sites.id FROM seo_sites WHERE seo_sites.shop_id = seo_keyword_tags.shop_id AND seo_keyword_tags.seo_site_id IS NULL');

        foreach (['seo_tracked_keywords', 'seo_keywords', 'seo_keyword_tags'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedSmallInteger('shop_id')->nullable()->change();
            });
        }

        Schema::table('seo_tracked_keywords', function (Blueprint $table) {
            $table->unique(['seo_site_id', 'keyword', 'country_code', 'language_code', 'device']);
        });
        Schema::table('seo_keywords', function (Blueprint $table) {
            $table->unique(['seo_site_id', 'keyword', 'country_code', 'language_code']);
        });
        Schema::table('seo_keyword_tags', function (Blueprint $table) {
            $table->unique(['seo_site_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('seo_tracked_keywords', function (Blueprint $table) {
            $table->dropUnique(['seo_site_id', 'keyword', 'country_code', 'language_code', 'device']);
        });
        Schema::table('seo_keywords', function (Blueprint $table) {
            $table->dropUnique(['seo_site_id', 'keyword', 'country_code', 'language_code']);
        });
        Schema::table('seo_keyword_tags', function (Blueprint $table) {
            $table->dropUnique(['seo_site_id', 'name']);
            $table->dropForeign(['seo_site_id']);
            $table->dropColumn('seo_site_id');
        });
    }
};
