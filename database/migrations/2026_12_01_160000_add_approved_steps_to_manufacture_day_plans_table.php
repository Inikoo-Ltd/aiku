<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('manufacture_day_plans', function (Blueprint $table) {
            $table->jsonb('approved_steps')->nullable()->comment('the work given out when the plan was approved, never changed afterwards');
        });
    }

    public function down(): void
    {
        Schema::table('manufacture_day_plans', function (Blueprint $table) {
            $table->dropColumn('approved_steps');
        });
    }
};
