<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->unsignedSmallInteger('monthly_billing_organisation_id')->nullable();
            $table->string('agent_fee_billing')->default('container');
            $table->string('monthly_billing_mode')->nullable();
            $table->foreign('monthly_billing_organisation_id')->references('id')->on('organisations')->nullOnDelete();
            $table->unsignedSmallInteger('monthly_billing_currency_id')->nullable();
            $table->foreign('monthly_billing_currency_id')->references('id')->on('currencies')->nullOnDelete();
            $table->boolean('charges_retainer')->default(false);
            $table->decimal('monthly_retainer_amount', 16, 2)->nullable();
            $table->unsignedSmallInteger('monthly_invoice_day')->nullable();
            $table->date('monthly_commission_from')->nullable();
        });

        Schema::create('agent_monthly_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('agent_id');
            $table->foreign('agent_id')->references('id')->on('agents');
            $table->unsignedSmallInteger('organisation_id')->index();
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->string('type');
            $table->date('month');
            $table->string('reference');
            $table->unsignedSmallInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies');
            $table->decimal('amount', 16, 2);
            $table->jsonb('data')->default('{}');
            $table->unsignedSmallInteger('issued_by')->nullable();
            $table->foreign('issued_by')->references('id')->on('users')->nullOnDelete();
            $table->date('paid_at')->nullable();
            $table->unsignedSmallInteger('paid_by')->nullable();
            $table->foreign('paid_by')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('payment_media_id')->nullable();
            $table->foreign('payment_media_id')->references('id')->on('media')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['agent_id', 'type', 'month', 'organisation_id']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('agent_monthly_invoice_id')->nullable()->index();
            $table->foreign('agent_monthly_invoice_id')->references('id')->on('agent_monthly_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['agent_monthly_invoice_id']);
            $table->dropColumn('agent_monthly_invoice_id');
        });

        Schema::dropIfExists('agent_monthly_invoices');

        Schema::table('agents', function (Blueprint $table) {
            $table->dropForeign(['monthly_billing_organisation_id']);
            $table->dropForeign(['monthly_billing_currency_id']);
            $table->dropColumn(['monthly_billing_organisation_id', 'agent_fee_billing', 'monthly_billing_mode', 'monthly_billing_currency_id', 'charges_retainer', 'monthly_retainer_amount', 'monthly_invoice_day', 'monthly_commission_from']);
        });
    }
};
