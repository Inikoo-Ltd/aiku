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
        Schema::table('seo_page_speeds', function (Blueprint $table) {
            $table->dropColumn(['performance_score', 'lab_lcp_ms', 'lab_cls', 'lab_tbt_ms']);
        });
    }

    public function down(): void
    {
        Schema::table('seo_page_speeds', function (Blueprint $table) {
            $table->unsignedSmallInteger('performance_score')->nullable();
            $table->unsignedInteger('lab_lcp_ms')->nullable();
            $table->decimal('lab_cls', 6, 3)->nullable();
            $table->unsignedInteger('lab_tbt_ms')->nullable();
        });
    }
};
