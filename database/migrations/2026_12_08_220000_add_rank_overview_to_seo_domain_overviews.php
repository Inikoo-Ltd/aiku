<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of a domain's overview (INI-680): traffic value, all positions, keyword movement and paid search.
 * Null on rows fetched before.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_domain_overviews', function (Blueprint $table) {
            $table->decimal('traffic_value', 14, 2)->nullable();
            $table->jsonb('positions')->nullable();
            $table->unsignedInteger('new_keywords')->nullable();
            $table->unsignedInteger('up_keywords')->nullable();
            $table->unsignedInteger('down_keywords')->nullable();
            $table->unsignedInteger('lost_keywords')->nullable();
            $table->unsignedInteger('paid_keywords')->nullable();
            $table->decimal('paid_traffic', 14, 2)->nullable();
            $table->decimal('paid_traffic_value', 14, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seo_domain_overviews', function (Blueprint $table) {
            $table->dropColumn(['traffic_value', 'positions', 'new_keywords', 'up_keywords', 'down_keywords', 'lost_keywords', 'paid_keywords', 'paid_traffic', 'paid_traffic_value']);
        });
    }
};
