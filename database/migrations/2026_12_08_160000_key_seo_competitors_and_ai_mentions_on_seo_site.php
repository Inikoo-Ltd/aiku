<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * External SEO sites have no shop: competitors and AI mentions are unique per SEO site (INI-678).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_competitors', function (Blueprint $table) {
            $table->unsignedSmallInteger('shop_id')->nullable()->change();
            $table->unique(['seo_site_id', 'domain']);
        });

        Schema::table('seo_ai_mentions', function (Blueprint $table) {
            $table->unsignedSmallInteger('shop_id')->nullable()->change();
            $table->unique(['seo_site_id', 'platform', 'date', 'domain']);
        });
    }

    public function down(): void
    {
        Schema::table('seo_ai_mentions', function (Blueprint $table) {
            $table->dropUnique(['seo_site_id', 'platform', 'date', 'domain']);
        });

        Schema::table('seo_competitors', function (Blueprint $table) {
            $table->dropUnique(['seo_site_id', 'domain']);
        });
    }
};
