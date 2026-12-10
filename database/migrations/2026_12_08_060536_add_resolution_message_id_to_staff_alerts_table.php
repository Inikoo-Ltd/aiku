<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 14:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_alerts', function (Blueprint $table) {
            $table->foreignId('resolution_message_id')->nullable()->after('resolved_at')->constrained('staff_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('staff_alerts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolution_message_id');
        });
    }
};
