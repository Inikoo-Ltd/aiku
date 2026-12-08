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
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->timestampTz('pinned_at', 6)->nullable();
            $table->unsignedInteger('pinned_by_user_id')->nullable();
            $table->foreign('pinned_by_user_id')->references('id')->on('users')->nullOnDelete();
        });
        DB::statement('CREATE INDEX staff_messages_pinned_index ON staff_messages (staff_conversation_id) WHERE pinned_at IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX staff_messages_pinned_index');
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->dropForeign(['pinned_by_user_id']);
            $table->dropColumn(['pinned_at', 'pinned_by_user_id']);
        });
    }
};
