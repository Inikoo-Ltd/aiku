<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('courier_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('organisation_id')->index();
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->unsignedSmallInteger('fulfilment_id')->index();
            $table->foreign('fulfilment_id')->references('id')->on('fulfilments');
            $table->string('courier');
            $table->string('number');
            $table->date('date');
            $table->decimal('fuel_rate', 6, 3)->nullable();
            $table->decimal('fuel_amount', 12, 2)->default(0);
            $table->decimal('goods_amount', 12, 2);
            $table->unsignedInteger('user_id')->nullable();
            $table->timestampsTz();
            $table->unique(['fulfilment_id', 'courier', 'number']);
        });

        Schema::create('courier_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('courier_invoice_id')->index();
            $table->foreign('courier_invoice_id')->references('id')->on('courier_invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('fulfilment_id')->index();
            $table->unsignedSmallInteger('position');
            $table->string('kind');
            $table->string('consignment')->nullable()->index();
            $table->string('description')->nullable();
            $table->date('sent_on')->nullable();
            $table->string('your_ref')->nullable();
            $table->string('references_consignment')->nullable();
            $table->decimal('cost', 12, 2);
            $table->decimal('fuel', 12, 2)->default(0);
            $table->decimal('recharge_amount', 12, 2)->nullable();
            $table->unsignedInteger('fulfilment_customer_id')->nullable()->index();
            $table->foreign('fulfilment_customer_id')->references('id')->on('fulfilment_customers')->nullOnDelete();
            $table->unsignedInteger('pallet_return_id')->nullable()->index();
            $table->foreign('pallet_return_id')->references('id')->on('pallet_returns')->nullOnDelete();
            $table->string('state')->index();
            $table->string('review_reason')->nullable();
            $table->unsignedInteger('fulfilment_transaction_id')->nullable();
            $table->timestampsTz();
            $table->unique(['courier_invoice_id', 'position']);
        });

        Schema::table('fulfilment_customers', function (Blueprint $table) {
            $table->jsonb('courier_references')->default('[]');
        });
    }

    public function down(): void
    {
        Schema::table('fulfilment_customers', function (Blueprint $table) {
            $table->dropColumn('courier_references');
        });
        Schema::dropIfExists('courier_invoice_lines');
        Schema::dropIfExists('courier_invoices');
    }
};
