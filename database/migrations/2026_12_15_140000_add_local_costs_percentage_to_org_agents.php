<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 15 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('org_agents', function (Blueprint $table) {
            $table->decimal('local_costs_percentage', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('org_agents', function (Blueprint $table) {
            $table->dropColumn('local_costs_percentage');
        });
    }
};
