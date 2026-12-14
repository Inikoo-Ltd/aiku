<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each audit is a snapshot: the figures of the site and its competitors frozen when it completes (INI-686).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_audits', function (Blueprint $table) {
            $table->jsonb('figures')->nullable();
            $table->string('formula_version', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seo_audits', function (Blueprint $table) {
            $table->dropColumn(['figures', 'formula_version']);
        });
    }
};
