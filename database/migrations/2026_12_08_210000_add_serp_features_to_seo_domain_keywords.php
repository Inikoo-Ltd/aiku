<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The SERP features of each ranked keyword (INI-681), incl. AI Overview, for AI visibility later (M3).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_domain_keywords', function (Blueprint $table) {
            $table->jsonb('serp_features')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seo_domain_keywords', function (Blueprint $table) {
            $table->dropColumn('serp_features');
        });
    }
};
