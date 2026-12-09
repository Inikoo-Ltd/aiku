<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-09 10:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('supplier_order_proposals', function (Blueprint $table) {
            $table->unsignedSmallInteger('horizon_months')->nullable()->comment('months ahead the suggestion covered when proposed');
            $table->decimal('proposed_unit_cost', 16, 4)->nullable()->comment('supplier price offered with the proposal, null when unchanged');
            $table->unsignedInteger('proposed_minimum_carton_order')->nullable()->comment('MOQ in cartons offered with the proposal, null when unchanged');
            $table->unsignedInteger('supplier_submission_id')->nullable()->comment('price change applied when the buyer accepted the offered price');
            $table->foreign('supplier_submission_id')->references('id')->on('supplier_submissions')->nullOnDelete();
            $table->dateTimeTz('escalated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('supplier_order_proposals', function (Blueprint $table) {
            $table->dropForeign(['supplier_submission_id']);
            $table->dropColumn(['horizon_months', 'proposed_unit_cost', 'proposed_minimum_carton_order', 'supplier_submission_id', 'escalated_at']);
        });
    }
};
