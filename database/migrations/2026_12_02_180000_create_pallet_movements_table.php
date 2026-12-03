<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('pallet_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups')->nullOnDelete();
            $table->unsignedSmallInteger('organisation_id')->index();
            $table->foreign('organisation_id')->references('id')->on('organisations')->nullOnDelete();
            $table->unsignedInteger('org_stock_id')->index()->comment('the pallet type');
            $table->foreign('org_stock_id')->references('id')->on('org_stocks')->nullOnDelete();
            $table->string('type')->index();
            $table->dateTimeTz('date')->index();
            $table->integer('quantity')->comment('pallets moved; for a count, found (+) or missing (-)');
            $table->integer('floating_delta')->default(0)->comment('empty pallets, the same as the SKO stock');
            $table->integer('in_use_delta')->default(0)->comment('pallets holding stored goods');
            $table->integer('broken_delta')->default(0)->comment('broken pallets waiting to be collected');
            $table->integer('off_property')->default(0)->comment('pallets that left: dispatched, returned with a customer, collected');
            $table->decimal('amount', 12, 2)->nullable()->comment('credited or paid when broken pallets are collected');
            $table->string('parent_type')->nullable();
            $table->unsignedInteger('parent_id')->nullable();
            $table->unsignedInteger('org_stock_movement_id')->nullable()->comment('the movement that changed the SKO stock');
            $table->unsignedInteger('reversed_by_id')->nullable()->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->text('note')->nullable();
            $table->timestampsTz();
            $table->index(['parent_type', 'parent_id']);
            $table->index(['organisation_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pallet_movements');
    }
};
