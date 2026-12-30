<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('print_stations', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->string('name');
            $table->string('computer_name')->nullable();
            $table->string('pairing_code_hash', 64)->nullable()->unique();
            $table->timestampTz('pairing_code_expires_at')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestampTz('paired_at')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampsTz();
            $table->unique(['group_id', 'name']);
        });

        Schema::create('print_station_printers', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->unsignedBigInteger('print_station_id');
            $table->foreign('print_station_id')->references('id')->on('print_stations')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_connected')->default(true);
            $table->jsonb('papers')->default('{}');
            $table->unsignedBigInteger('printnode_printer_id')->nullable()->unique()->comment('The PrintNode printer this one takes over from, and falls back to');
            $table->boolean('is_enabled')->default(false);
            $table->timestampsTz();
            $table->unique(['print_station_id', 'name']);
        });

        Schema::create('print_station_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->unsignedBigInteger('print_station_printer_id');
            $table->foreign('print_station_printer_id')->references('id')->on('print_station_printers')->cascadeOnDelete();
            $table->unsignedBigInteger('printnode_printer_id');
            $table->string('title');
            $table->string('state')->index();
            $table->longText('pdf_base64')->nullable()->comment('Kept only until the job is printed or has fallen back');
            $table->jsonb('options')->default('{}');
            $table->text('error')->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
            $table->index(['print_station_printer_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_station_jobs');
        Schema::dropIfExists('print_station_printers');
        Schema::dropIfExists('print_stations');
    }
};
