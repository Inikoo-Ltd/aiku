<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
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
            $table->unsignedInteger('slack_channel_id')->nullable()->unique();
            $table->foreign('slack_channel_id')->references('id')->on('slack_channels')->nullOnDelete();
        });

        Schema::table('staff_messages', function (Blueprint $table) {
            $table->string('slack_ts')->nullable();
            $table->string('slack_user_id')->nullable()->index();
            $table->unique(['staff_conversation_id', 'slack_ts']);
        });

        DB::statement('ALTER TABLE staff_messages ALTER COLUMN user_id DROP NOT NULL');
        DB::statement('ALTER TABLE staff_messages ADD CONSTRAINT staff_messages_has_author CHECK (user_id IS NOT NULL OR slack_user_id IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE staff_messages DROP CONSTRAINT staff_messages_has_author');
        DB::statement('ALTER TABLE staff_messages ALTER COLUMN user_id SET NOT NULL');

        Schema::table('staff_messages', function (Blueprint $table) {
            $table->dropUnique(['staff_conversation_id', 'slack_ts']);
            $table->dropColumn(['slack_ts', 'slack_user_id']);
        });

        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->dropForeign(['slack_channel_id']);
            $table->dropColumn('slack_channel_id');
        });
    }
};
