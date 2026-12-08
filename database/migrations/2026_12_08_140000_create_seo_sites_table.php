<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use App\Actions\Web\Seo\SyncSeoSites;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('seo_sites', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('group_id');
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->string('domain', 255);
            $table->string('ownership', 16)->index();
            $table->string('status', 16)->index();
            $table->string('plan', 16)->nullable()->index();
            $table->string('country_code', 2)->nullable();
            $table->string('language_code', 8)->nullable();
            $table->unsignedSmallInteger('website_id')->nullable()->unique();
            $table->foreign('website_id')->references('id')->on('websites')->nullOnDelete();
            $table->unsignedSmallInteger('shop_id')->nullable()->index();
            $table->foreign('shop_id')->references('id')->on('shops')->nullOnDelete();
            $table->jsonb('brand_terms')->default('[]');
            $table->timestampsTz();
            $table->unique(['group_id', 'domain', 'country_code'])->nullsNotDistinct();
        });

        // Backfill now: FetchBacklinks reads our own domains from this table
        SyncSeoSites::run();
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_sites');
    }
};
