<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 05:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('chat_ai_runs', function (Blueprint $table) {
            $table->jsonb('tokens')->nullable();
            $table->boolean('found_nothing')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('chat_ai_runs', function (Blueprint $table) {
            $table->dropColumn(['tokens', 'found_nothing']);
        });
    }
};
