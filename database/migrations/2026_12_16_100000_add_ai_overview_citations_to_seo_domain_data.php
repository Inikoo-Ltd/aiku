<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The keywords whose Google AI Overview cites the domain (INI-755), from the same ranked_keywords
 * request as its organic keywords: a flag per ranked keyword and the totals of the domain.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_domain_keywords', function (Blueprint $table) {
            $table->boolean('in_ai_overview')->default(false);
        });

        Schema::table('seo_domain_overviews', function (Blueprint $table) {
            $table->unsignedInteger('ai_overview_keywords')->nullable();
            $table->decimal('ai_overview_traffic', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seo_domain_keywords', function (Blueprint $table) {
            $table->dropColumn('in_ai_overview');
        });

        Schema::table('seo_domain_overviews', function (Blueprint $table) {
            $table->dropColumn(['ai_overview_keywords', 'ai_overview_traffic']);
        });
    }
};
