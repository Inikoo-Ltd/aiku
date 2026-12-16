<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    private array $statsTables = [
        'customer_stats',
        'shop_stats',
        'warehouse_stats',
        'organisation_procurement_stats',
        'group_procurement_stats',
    ];

    public function up(): void
    {
        Schema::table('return_delivery_notes', function (Blueprint $table) {
            $table->dateTimeTz('expected_at')->nullable();
            $table->dateTimeTz('received_at')->nullable();
        });

        foreach ($this->statsTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedInteger('number_return_delivery_notes_state_expected')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::table('return_delivery_notes', function (Blueprint $table) {
            $table->dropColumn(['expected_at', 'received_at']);
        });

        foreach ($this->statsTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('number_return_delivery_notes_state_expected');
            });
        }
    }
};
