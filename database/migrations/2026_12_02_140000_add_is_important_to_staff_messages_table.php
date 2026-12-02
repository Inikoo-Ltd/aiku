<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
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
            $table->boolean('is_important')->default(false)
                ->comment('a message written as Aiku (aa): pushed, and shown in a modal until the person has read it');
        });
        DB::statement('CREATE INDEX staff_messages_is_important_index ON staff_messages (staff_conversation_id) WHERE is_important');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS staff_messages_is_important_index');
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->dropColumn('is_important');
        });
    }
};
