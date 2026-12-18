<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('search_console_sitemaps', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedSmallInteger('website_id');
            $table->foreign('website_id')->references('id')->on('websites')->cascadeOnDelete();
            $table->text('path');
            $table->boolean('is_sitemaps_index')->default(false);
            $table->boolean('is_pending')->default(false);
            $table->timestampTz('last_submitted_at')->nullable();
            $table->timestampTz('last_downloaded_at')->nullable();
            $table->unsignedInteger('submitted_pages')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->unsignedInteger('warnings')->default(0);
            $table->timestampsTz();
            $table->unique(['website_id', 'path']);
        });

        Schema::create('search_console_webpage_inspections', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedSmallInteger('website_id');
            $table->foreign('website_id')->references('id')->on('websites')->cascadeOnDelete();
            $table->unsignedInteger('webpage_id')->unique();
            $table->foreign('webpage_id')->references('id')->on('webpages')->cascadeOnDelete();
            $table->text('inspected_url');
            $table->string('verdict')->nullable();
            $table->string('coverage_state')->nullable();
            $table->string('indexing_state')->nullable();
            $table->string('page_fetch_state')->nullable();
            $table->text('google_canonical')->nullable();
            $table->text('user_canonical')->nullable();
            $table->timestampTz('last_crawled_at')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('inspected_at');
            $table->timestampsTz();
            $table->index(['website_id', 'inspected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_console_webpage_inspections');
        Schema::dropIfExists('search_console_sitemaps');
    }
};
