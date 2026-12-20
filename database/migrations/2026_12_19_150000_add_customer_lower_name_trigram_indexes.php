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

    private array $columns = ['company_name', 'name', 'contact_name'];

    public function up(): void
    {
        foreach ($this->columns as $column) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS customers_lower_{$column}_trgm_index");
            DB::statement("CREATE INDEX CONCURRENTLY customers_lower_{$column}_trgm_index ON customers USING gin ((lower($column::text) COLLATE \"C\") gin_trgm_ops)");
        }
        DB::statement('ANALYZE customers');
    }

    public function down(): void
    {
        foreach ($this->columns as $column) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS customers_lower_{$column}_trgm_index");
        }
    }
};
