<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 22:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('verba_agents', function (Blueprint $table) {
            $table->jsonb('lookups')->nullable();
            $table->jsonb('staff_conversation_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('verba_agents', function (Blueprint $table) {
            $table->dropColumn(['lookups', 'staff_conversation_ids']);
        });
    }
};
