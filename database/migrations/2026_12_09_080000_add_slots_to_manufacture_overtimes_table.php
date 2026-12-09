<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('manufacture_overtimes', function (Blueprint $table) {
            $table->jsonb('slots')->nullable()->comment('planned overtime slots [{start, end, rate: normal|time_and_half}] in UTC; null on decisions taken before HELP-5180');
        });
    }

    public function down(): void
    {
        Schema::table('manufacture_overtimes', function (Blueprint $table) {
            $table->dropColumn('slots');
        });
    }
};
