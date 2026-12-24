<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('family_page_scores', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('product_category_id')->unique();
            $table->foreign('product_category_id')->references('id')->on('product_categories')->cascadeOnDelete();
            $table->unsignedSmallInteger('shop_id');
            $table->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
            $table->unsignedSmallInteger('score');
            $table->unsignedSmallInteger('webmaster_score');
            $table->jsonb('failed_checks');
            $table->boolean('is_active')->default(true);
            $table->boolean('was_below_100')->default(false);
            $table->timestampTz('webmaster_first_100_at')->nullable();
            $table->timestampTz('webmaster_reached_100_at')->nullable();
            $table->decimal('sales_1y', 16)->default(0);
            $table->timestampsTz();
            $table->index(['shop_id', 'is_active', 'webmaster_score']);
            $table->index(['shop_id', 'webmaster_reached_100_at']);
        });

        Schema::create('family_page_score_months', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('shop_id');
            $table->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
            $table->date('month');
            $table->unsignedInteger('pages');
            $table->unsignedInteger('pages_at_100');
            $table->unsignedInteger('pages_reached_100');
            $table->jsonb('reached_pages');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['shop_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_page_score_months');
        Schema::dropIfExists('family_page_scores');
    }
};
