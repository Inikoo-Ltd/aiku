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
        Schema::table('seo_backlinks', function (Blueprint $table) {
            $table->dropIndex(['website_id', 'target_path']);
            $table->dropIndex(['website_id', 'first_seen']);
            $table->index(['seo_site_id', 'target_path']);
        });
    }

    public function down(): void
    {
        Schema::table('seo_backlinks', function (Blueprint $table) {
            $table->dropIndex(['seo_site_id', 'target_path']);
            $table->index(['website_id', 'target_path']);
            $table->index(['website_id', 'first_seen']);
        });
    }
};
