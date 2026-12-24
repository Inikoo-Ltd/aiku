<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('won_back_customer_months', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('shop_id');
            $table->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
            $table->date('month');
            $table->unsignedInteger('number_won_back')->default(0);
            $table->unsignedInteger('number_new')->default(0);
            $table->dateTimeTz('locked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['shop_id', 'month']);
        });

        Schema::create('won_back_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('won_back_customer_month_id');
            $table->foreign('won_back_customer_month_id')->references('id')->on('won_back_customer_months')->cascadeOnDelete();
            $table->boolean('is_new');
            $table->unsignedInteger('customer_id')->index();
            $table->unsignedInteger('order_id');
            $table->string('order_reference');
            $table->dateTimeTz('ordered_at');
            $table->decimal('net_amount', 16);
            $table->unsignedInteger('previous_order_id')->nullable();
            $table->string('previous_order_reference')->nullable();
            $table->unsignedSmallInteger('previous_shop_id')->nullable();
            $table->dateTimeTz('previous_ordered_at')->nullable();
            $table->unsignedInteger('days_since_previous')->nullable();
            $table->unique(['won_back_customer_month_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('won_back_customers');
        Schema::dropIfExists('won_back_customer_months');
    }
};
