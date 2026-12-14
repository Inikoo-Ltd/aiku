<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('fulfilment_work_sessions', function (Blueprint $table) {
            $table->unsignedInteger('recurring_bill_transaction_id')->nullable()->index();
            $table->foreign('recurring_bill_transaction_id')->references('id')->on('recurring_bill_transactions')->nullOnDelete();
            $table->unsignedInteger('charged_asset_id')->nullable();
            $table->decimal('charged_quantity', 10, 3)->nullable();
            $table->dateTimeTz('charged_at')->nullable();
            $table->unsignedInteger('charged_by_user_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fulfilment_work_sessions', function (Blueprint $table) {
            $table->dropForeign(['recurring_bill_transaction_id']);
            $table->dropColumn(['recurring_bill_transaction_id', 'charged_asset_id', 'charged_quantity', 'charged_at', 'charged_by_user_id']);
        });
    }
};
