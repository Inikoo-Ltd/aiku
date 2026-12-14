<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per audit run of an SEO site, and the cost of every SEO API request traced to its site and audit (INI-685).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('seo_audits', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('seo_site_id')->index();
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->cascadeOnDelete();
            $table->unsignedSmallInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('state', 16)->index();
            $table->string('plan', 16)->nullable();
            $table->decimal('cost', 10, 4)->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
        });

        Schema::table('seo_api_requests', function (Blueprint $table) {
            $table->unsignedInteger('seo_site_id')->nullable()->index();
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->nullOnDelete();
            $table->unsignedInteger('seo_audit_id')->nullable()->index();
            $table->foreign('seo_audit_id')->references('id')->on('seo_audits')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('seo_api_requests', function (Blueprint $table) {
            $table->dropForeign(['seo_audit_id']);
            $table->dropForeign(['seo_site_id']);
            $table->dropColumn(['seo_audit_id', 'seo_site_id']);
        });

        Schema::dropIfExists('seo_audits');
    }
};
