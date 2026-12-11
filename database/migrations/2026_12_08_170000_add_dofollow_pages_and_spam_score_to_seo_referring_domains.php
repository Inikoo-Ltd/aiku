<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Authority Rating counts only dofollow, non-spam referring domains (INI-672, INI-678).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_referring_domains', function (Blueprint $table) {
            $table->unsignedInteger('dofollow_pages')->nullable();
            $table->unsignedSmallInteger('spam_score')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seo_referring_domains', function (Blueprint $table) {
            $table->dropColumn(['dofollow_pages', 'spam_score']);
        });
    }
};
