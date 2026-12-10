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
 * AI visibility prompts and the brand names looked for in the answers belong to the SEO site, so an
 * external site has them too (INI-713).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_sites', function (Blueprint $table) {
            $table->jsonb('ai_brand_names')->nullable();
        });

        DB::statement("UPDATE seo_sites SET ai_brand_names = shops.settings->'seo'->'ai_brand_names' FROM shops WHERE shops.id = seo_sites.shop_id AND jsonb_typeof(shops.settings->'seo'->'ai_brand_names') = 'array'");
        DB::statement('UPDATE seo_ai_prompts SET seo_site_id = (SELECT MIN(seo_sites.id) FROM seo_sites WHERE seo_sites.shop_id = seo_ai_prompts.shop_id) WHERE seo_site_id IS NULL');

        Schema::table('seo_ai_prompts', function (Blueprint $table) {
            $table->unsignedSmallInteger('shop_id')->nullable()->change();
            $table->dropUnique(['shop_id', 'prompt', 'country_code', 'language_code']);
            $table->unique(['seo_site_id', 'prompt', 'country_code', 'language_code']);
        });
    }

    public function down(): void
    {
        Schema::table('seo_ai_prompts', function (Blueprint $table) {
            $table->dropUnique(['seo_site_id', 'prompt', 'country_code', 'language_code']);
            $table->unique(['shop_id', 'prompt', 'country_code', 'language_code']);
        });

        Schema::table('seo_sites', fn (Blueprint $table) => $table->dropColumn('ai_brand_names'));
    }
};
