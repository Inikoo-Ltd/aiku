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
            $table->string('ga4_property')->nullable();
        });

        Schema::create('seo_ga4_days', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('seo_site_id');
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->cascadeOnDelete();
            $table->date('date');
            $table->string('channel', 64);
            $table->unsignedInteger('sessions')->default(0);
            $table->unsignedInteger('users')->default(0);
            $table->unsignedInteger('new_users')->default(0);
            $table->unsignedInteger('engaged_sessions')->default(0);
            $table->decimal('conversions', 12, 2)->default(0);
            $table->decimal('revenue', 14, 2)->default(0);
            $table->timestampsTz();
            $table->unique(['seo_site_id', 'date', 'channel']);
        });

        Schema::create('seo_ga4_landing_pages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('seo_site_id');
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->cascadeOnDelete();
            $table->date('date');
            $table->text('landing_page');
            $table->char('landing_page_hash', 32);
            $table->unsignedInteger('sessions')->default(0);
            $table->decimal('conversions', 12, 2)->default(0);
            $table->timestampsTz();
            $table->unique(['seo_site_id', 'date', 'landing_page_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_ga4_landing_pages');
        Schema::dropIfExists('seo_ga4_days');

        Schema::table('seo_sites', function (Blueprint $table) {
            $table->dropColumn('ga4_property');
        });
    }
};
