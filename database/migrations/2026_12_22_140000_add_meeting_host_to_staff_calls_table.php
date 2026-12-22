<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_calls', function (Blueprint $table) {
            $table->unsignedInteger('host_user_id')->nullable()->comment('Meetings only: the one person who may mute, remove, lock and stop a screen share');
            $table->foreign('host_user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('staff_call_participants', function (Blueprint $table) {
            $table->timestampTz('removed_at')->nullable()->comment('The host took them out: they cannot join this call again');
            $table->timestampTz('screen_share_blocked_at')->nullable()->comment('The host stopped their screen share: they cannot share again until allowed');
        });

        Schema::table('staff_meeting_guests', function (Blueprint $table) {
            $table->timestampTz('screen_share_blocked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff_meeting_guests', function (Blueprint $table) {
            $table->dropColumn('screen_share_blocked_at');
        });

        Schema::table('staff_call_participants', function (Blueprint $table) {
            $table->dropColumn(['removed_at', 'screen_share_blocked_at']);
        });

        Schema::table('staff_calls', function (Blueprint $table) {
            $table->dropForeign(['host_user_id']);
            $table->dropColumn('host_user_id');
        });
    }
};
