<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('cross_dispatch_charges', function (Blueprint $table) {
            $table->unsignedInteger('invoice_id')->nullable()->index();
            $table->foreign('invoice_id')->references('id')->on('invoices')->nullOnDelete();
            $table->timestampTz('invoiced_at')->nullable();
        });

        Schema::create('cross_dispatch_credits', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('organisation_id')->index();
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->unsignedSmallInteger('ordering_organisation_id')->index();
            $table->foreign('ordering_organisation_id')->references('id')->on('organisations');
            $table->unsignedSmallInteger('org_partner_id')->nullable()->index();
            $table->foreign('org_partner_id')->references('id')->on('org_partners');
            $table->unsignedBigInteger('cross_dispatch_charge_id')->index();
            $table->foreign('cross_dispatch_charge_id')->references('id')->on('cross_dispatch_charges');
            $table->unsignedInteger('delivery_note_id')->index();
            $table->foreign('delivery_note_id')->references('id')->on('delivery_notes');
            $table->unsignedBigInteger('return_delivery_note_id')->unique();
            $table->foreign('return_delivery_note_id')->references('id')->on('return_delivery_notes');
            $table->unsignedInteger('order_id')->nullable()->index();
            $table->foreign('order_id')->references('id')->on('orders');
            $table->unsignedSmallInteger('shop_id')->index();
            $table->foreign('shop_id')->references('id')->on('shops');
            $table->timestampTz('credited_at')->index();
            $table->unsignedSmallInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies');
            $table->decimal('goods_amount', 16, 2);
            $table->jsonb('lines')->default('[]');
            $table->unsignedInteger('invoice_id')->nullable()->index();
            $table->foreign('invoice_id')->references('id')->on('invoices')->nullOnDelete();
            $table->timestampTz('invoiced_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cross_dispatch_credits');
        Schema::table('cross_dispatch_charges', function (Blueprint $table) {
            $table->dropForeign(['invoice_id']);
            $table->dropColumn(['invoice_id', 'invoiced_at']);
        });
    }
};
