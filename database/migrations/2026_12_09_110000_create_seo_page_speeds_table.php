<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PageSpeed Insights of an SEO site's home page (INI-683), per device and day: the Lighthouse score
 * and Core Web Vitals of real Chrome users (the page's, or its origin's when the page has none),
 * with the lab measures for sites Chrome has no data for.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('seo_page_speeds', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('seo_site_id');
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->cascadeOnDelete();
            $table->string('strategy', 8);
            $table->date('date');
            $table->text('url');
            $table->unsignedSmallInteger('performance_score')->nullable();
            $table->string('field_scope', 8)->nullable();
            $table->unsignedInteger('lcp_ms')->nullable();
            $table->unsignedInteger('inp_ms')->nullable();
            $table->decimal('cls', 6, 3)->nullable();
            $table->unsignedInteger('lab_lcp_ms')->nullable();
            $table->decimal('lab_cls', 6, 3)->nullable();
            $table->unsignedInteger('lab_tbt_ms')->nullable();
            $table->timestampsTz();
            $table->unique(['seo_site_id', 'strategy', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_page_speeds');
    }
};
