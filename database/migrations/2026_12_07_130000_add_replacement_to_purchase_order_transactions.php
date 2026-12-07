<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-07 10:19
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('purchase_order_transactions', function (Blueprint $table) {
            $table->boolean('is_replacement')->default(false)->comment('INI-615 the supplier makes these units again for damaged units of replacement_of_purchase_order_transaction_id');
            $table->boolean('is_free_replacement')->default(false)->comment('INI-615 the supplier sends the replacement free: price 0, never repriced');
            $table->unsignedBigInteger('replacement_of_purchase_order_transaction_id')->nullable()->index()->comment('INI-615 the original PO line whose checked units were damaged');
            $table->foreign('replacement_of_purchase_order_transaction_id')->references('id')->on('purchase_order_transactions')->nullOnDelete();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('replacement_of_purchase_order_id')->nullable()->index()->comment('INI-615 set on <reference>-replacement orders: the order whose damaged units this one replaces. Such a draft is never the supplier\'s draft for normal lines');
            $table->foreign('replacement_of_purchase_order_id')->references('id')->on('purchase_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['replacement_of_purchase_order_id']);
            $table->dropColumn('replacement_of_purchase_order_id');
        });

        Schema::table('purchase_order_transactions', function (Blueprint $table) {
            $table->dropForeign(['replacement_of_purchase_order_transaction_id']);
            $table->dropColumn(['is_replacement', 'is_free_replacement', 'replacement_of_purchase_order_transaction_id']);
        });
    }
};
