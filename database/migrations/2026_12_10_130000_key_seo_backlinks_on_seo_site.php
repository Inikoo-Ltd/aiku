<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The per-link backlink list belongs to the SEO site, so a Paid external site has one too (INI-712).
 */
return new class () extends Migration {
    public function up(): void
    {
        DB::statement('UPDATE seo_backlinks SET seo_site_id = seo_sites.id FROM seo_sites WHERE seo_sites.website_id = seo_backlinks.website_id AND seo_backlinks.seo_site_id IS NULL');

        Schema::table('seo_backlinks', function (Blueprint $table) {
            $table->unsignedSmallInteger('website_id')->nullable()->change();
            $table->dropUnique(['website_id', 'source_url_hash', 'target_url_hash']);
            $table->unique(['seo_site_id', 'source_url_hash', 'target_url_hash']);
            $table->index(['seo_site_id', 'first_seen']);
        });
    }

    public function down(): void
    {
        Schema::table('seo_backlinks', function (Blueprint $table) {
            $table->dropIndex(['seo_site_id', 'first_seen']);
            $table->dropUnique(['seo_site_id', 'source_url_hash', 'target_url_hash']);
            $table->unique(['website_id', 'source_url_hash', 'target_url_hash']);
        });
    }
};
