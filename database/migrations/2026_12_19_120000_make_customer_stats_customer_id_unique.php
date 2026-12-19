<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS customer_stats_customer_id_unique');
        DB::statement('CREATE UNIQUE INDEX CONCURRENTLY customer_stats_customer_id_unique ON customer_stats (customer_id)');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS customer_stats_customer_id_index');
    }

    public function down(): void
    {
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS customer_stats_customer_id_index ON customer_stats (customer_id)');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS customer_stats_customer_id_unique');
    }
};
