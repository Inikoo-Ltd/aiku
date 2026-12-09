<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What DataForSEO Domain Analytics knows of a domain (INI-682): the technologies its site is built
 * with and its WHOIS record, each with the date it was fetched, shared by every SEO site of the domain.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('seo_domain_profiles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('domain', 255)->unique();
            $table->jsonb('technologies')->nullable();
            $table->date('technologies_date')->nullable();
            $table->string('registrar')->nullable();
            $table->timestampTz('registered_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('whois_changed_at')->nullable();
            $table->date('whois_date')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_domain_profiles');
    }
};
