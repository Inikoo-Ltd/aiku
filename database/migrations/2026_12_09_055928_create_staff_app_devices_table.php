<?php

/*
 * Author Louis Perez
 * Created on 09-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_app_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedInteger('user_id')->index();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('app', 16);
            $table->string('platform', 16);
            $table->string('device_key', 80);
            $table->string('device_name', 120)->nullable();
            $table->string('os', 80)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampsTz();
            $table->unique(['user_id', 'app', 'platform', 'device_key']);
            $table->index(['app', 'platform', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_app_devices');
    }
};
