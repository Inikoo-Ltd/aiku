<?php

/*
 * Author Louis Perez
 * Created on 29-12-2026-10h-00m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_conversation_participants', function (Blueprint $table) {
            $table->timestampTz('stayed_out_at')->nullable();
        });
        Schema::table('slack_channel_members', function (Blueprint $table) {
            $table->timestampTz('left_in_verba_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff_conversation_participants', function (Blueprint $table) {
            $table->dropColumn('stayed_out_at');
        });
        Schema::table('slack_channel_members', function (Blueprint $table) {
            $table->dropColumn('left_in_verba_at');
        });
    }
};
