<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('checkout_financial_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('organisation_id');
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->string('entity_id');
            $table->string('report_id')->index();
            $table->date('report_date');
            $table->string('action_id');
            $table->string('action_type');
            $table->string('payment_reference')->nullable()->index();
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->foreign('payment_id')->references('id')->on('payments')->nullOnDelete();
            $table->string('payout_id')->nullable()->index();
            $table->string('reference')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->unsignedSmallInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies');
            $table->decimal('amount', 20, 8)->default(0);
            $table->decimal('fee_amount', 20, 8)->default(0);
            $table->string('processing_currency', 3)->nullable();
            $table->decimal('processing_amount', 20, 8)->default(0);
            $table->jsonb('breakdown');
            $table->timestampsTz();
            $table->unique(['entity_id', 'report_date', 'action_id']);
            $table->index(['organisation_id', 'report_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_financial_actions');
    }
};
