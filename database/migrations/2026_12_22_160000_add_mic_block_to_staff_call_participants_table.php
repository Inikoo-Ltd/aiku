<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-12h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_call_participants', function (Blueprint $table) {
            $table->timestampTz('mic_blocked_at')->nullable()->comment('The host muted them: they cannot unmute until the host lets them speak');
        });

        Schema::table('staff_meeting_guests', function (Blueprint $table) {
            $table->timestampTz('mic_blocked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff_meeting_guests', function (Blueprint $table) {
            $table->dropColumn('mic_blocked_at');
        });

        Schema::table('staff_call_participants', function (Blueprint $table) {
            $table->dropColumn('mic_blocked_at');
        });
    }
};
