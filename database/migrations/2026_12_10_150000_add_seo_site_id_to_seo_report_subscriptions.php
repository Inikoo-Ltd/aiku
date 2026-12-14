<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('seo_report_subscriptions', function (Blueprint $table) {
            $table->unsignedInteger('seo_site_id')->nullable()->index();
            $table->foreign('seo_site_id')->references('id')->on('seo_sites')->cascadeOnDelete();
        });

        DB::statement("UPDATE seo_report_subscriptions SET seo_site_id = (SELECT MIN(seo_sites.id) FROM seo_sites WHERE seo_sites.shop_id = seo_report_subscriptions.shop_id AND seo_sites.ownership = 'internal') WHERE shop_id IS NOT NULL");
        DB::statement('DELETE FROM seo_report_subscriptions WHERE shop_id IS NOT NULL AND seo_site_id IS NULL');

        Schema::table('seo_report_subscriptions', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'shop_id']);
            $table->unique(['user_id', 'seo_site_id']);
        });
    }

    public function down(): void
    {
        Schema::table('seo_report_subscriptions', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'seo_site_id']);
            $table->unique(['user_id', 'shop_id']);
            $table->dropForeign(['seo_site_id']);
            $table->dropColumn('seo_site_id');
        });
    }
};
