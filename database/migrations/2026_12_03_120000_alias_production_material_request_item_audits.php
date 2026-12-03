<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        DB::table('audits')
            ->where('auditable_type', 'App\Models\Production\ProductionMaterialRequestItem')
            ->update(['auditable_type' => 'ProductionMaterialRequestItem']);
    }

    public function down(): void
    {
        DB::table('audits')
            ->where('auditable_type', 'ProductionMaterialRequestItem')
            ->update(['auditable_type' => 'App\Models\Production\ProductionMaterialRequestItem']);
    }
};
