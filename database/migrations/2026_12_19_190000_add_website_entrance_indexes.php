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

    private array $indexes = [
        'website_visitors_website_id_visitor_hash_seen_index' => 'ON website_visitors (website_id, visitor_hash) INCLUDE (first_seen_at, last_seen_at, id)',
        'website_page_views_website_visitor_id_id_index'      => 'ON website_page_views (website_visitor_id, id)',
    ];

    public function up(): void
    {
        foreach ($this->indexes as $name => $definition) {
            $invalid = DB::selectOne('select 1 from pg_index join pg_class on pg_class.oid = pg_index.indexrelid where pg_class.relname = ? and not pg_index.indisvalid', [$name]);
            if ($invalid) {
                DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $name");
            }
            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS $name $definition");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $name");
        }
    }
};
