<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_sites', function (Blueprint $table) {
            $table->string('search_console_site_url')->nullable();
        });

        Schema::create('seo_search_console_days', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('seo_site_id');
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->cascadeOnDelete();
            $table->date('date');
            $table->string('country', 3);
            $table->string('device', 16);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->decimal('position', 8, 2)->default(0);
            $table->timestampsTz();
            $table->unique(['seo_site_id', 'date', 'country', 'device']);
        });

        Schema::create('seo_search_console_queries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('seo_site_id');
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->cascadeOnDelete();
            $table->date('date');
            $table->text('page_url');
            $table->text('query');
            $table->char('page_query_hash', 32);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->decimal('position', 8, 2)->default(0);
            $table->timestampsTz();
            $table->unique(['seo_site_id', 'date', 'page_query_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_search_console_queries');
        Schema::dropIfExists('seo_search_console_days');

        Schema::table('seo_sites', function (Blueprint $table) {
            $table->dropColumn('search_console_site_url');
        });
    }
};
