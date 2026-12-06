<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->boolean('is_alerts_feed')->default(false);
        });
        DB::statement('CREATE UNIQUE INDEX staff_conversations_one_alerts_feed_per_group ON staff_conversations (group_id) WHERE is_alerts_feed');

        Schema::create('staff_alerts', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->foreignId('staff_message_id')->unique()->constrained('staff_messages')->cascadeOnDelete();
            $table->string('key')->nullable();
            $table->string('status');
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestampTz('last_seen_at');
            $table->unsignedInteger('acknowledged_by_user_id')->nullable();
            $table->foreign('acknowledged_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->unsignedInteger('resolved_by_user_id')->nullable();
            $table->foreign('resolved_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("CREATE UNIQUE INDEX staff_alerts_one_open_per_key ON staff_alerts (group_id, key) WHERE key IS NOT NULL AND status <> 'resolved'");
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_alerts');
        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->dropColumn('is_alerts_feed');
        });
    }
};
