<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('print_stations', function (Blueprint $table) {
            $table->unsignedSmallInteger('organisation_id')->nullable()->index();
            $table->foreign('organisation_id')->references('id')->on('organisations')->nullOnDelete();
            $table->unsignedSmallInteger('warehouse_id')->nullable()->index()->comment('A warehouse computer: whoever may edit the packing benches manages it');
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->cascadeOnDelete();
            $table->unsignedSmallInteger('user_id')->nullable()->index()->comment('Somebody\'s own computer: only they manage it');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->boolean('is_shared')->default(false)->comment('Everyone in the organisation of its owner may print on it');
            $table->string('platform', 16)->nullable();
            $table->dropUnique(['group_id', 'name']);
        });

        DB::statement('CREATE UNIQUE INDEX print_stations_warehouse_name_unique ON print_stations (warehouse_id, name) WHERE warehouse_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX print_stations_user_name_unique ON print_stations (user_id, name) WHERE user_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX print_stations_group_name_unique ON print_stations (group_id, name) WHERE warehouse_id IS NULL AND user_id IS NULL');

        Schema::table('print_station_printers', function (Blueprint $table) {
            $table->string('paper')->nullable()->comment('Paper for a print that names none');
            $table->boolean('shrink_to_fit')->default(true);
            $table->timestampTz('switched_at')->nullable();
            $table->boolean('test_worked')->nullable()->comment('What people answered to: did the test label come out?');
        });

        Schema::table('print_station_jobs', function (Blueprint $table) {
            $table->unsignedSmallInteger('user_id')->nullable()->index();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('kind')->nullable();
            $table->boolean('printnode_failed')->default(false);
            $table->unsignedBigInteger('printnode_printer_id')->nullable()->change();
            $table->index(['print_station_printer_id', 'created_at']);
        });

        Schema::table('packing_benches', function (Blueprint $table) {
            $table->unsignedBigInteger('label_printer_id')->nullable()->comment('PrintNode printer id');
            $table->string('label_printer_name')->nullable();
            $table->unsignedBigInteger('leaflet_printer_id')->nullable()->comment('PrintNode printer id');
            $table->string('leaflet_printer_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('packing_benches', function (Blueprint $table) {
            $table->dropColumn(['label_printer_id', 'label_printer_name', 'leaflet_printer_id', 'leaflet_printer_name']);
        });

        DB::table('print_station_jobs')->whereNull('printnode_printer_id')->delete();

        Schema::table('print_station_jobs', function (Blueprint $table) {
            $table->dropIndex(['print_station_printer_id', 'created_at']);
            $table->dropForeign(['user_id']);
            $table->dropColumn(['user_id', 'kind', 'printnode_failed']);
            $table->unsignedBigInteger('printnode_printer_id')->nullable(false)->change();
        });

        Schema::table('print_station_printers', function (Blueprint $table) {
            $table->dropColumn(['paper', 'shrink_to_fit', 'switched_at', 'test_worked']);
        });

        DB::statement('DROP INDEX print_stations_warehouse_name_unique');
        DB::statement('DROP INDEX print_stations_user_name_unique');
        DB::statement('DROP INDEX print_stations_group_name_unique');

        DB::table('print_stations')->where(fn ($query) => $query->whereNotNull('warehouse_id')->orWhereNotNull('user_id'))->delete();

        Schema::table('print_stations', function (Blueprint $table) {
            $table->dropForeign(['organisation_id']);
            $table->dropForeign(['warehouse_id']);
            $table->dropForeign(['user_id']);
            $table->dropColumn(['organisation_id', 'warehouse_id', 'user_id', 'is_shared', 'platform']);
            $table->unique(['group_id', 'name']);
        });
    }
};
