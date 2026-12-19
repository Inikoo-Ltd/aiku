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
        $invalid = DB::selectOne("select 1 from pg_index join pg_class on pg_class.oid = pg_index.indexrelid where pg_class.relname = 'org_stock_histories_org_stock_id_date_covering_index' and not pg_index.indisvalid");
        if ($invalid) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS org_stock_histories_org_stock_id_date_covering_index');
        }
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS org_stock_histories_org_stock_id_date_covering_index ON org_stock_histories (org_stock_id, date) INCLUDE (quantity_in_locations)');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS org_stock_histories_org_stock_id_date_index');
    }

    public function down(): void
    {
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS org_stock_histories_org_stock_id_date_index ON org_stock_histories (org_stock_id, date)');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS org_stock_histories_org_stock_id_date_covering_index');
    }
};
