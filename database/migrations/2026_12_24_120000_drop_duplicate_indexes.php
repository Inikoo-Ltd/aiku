<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public $withinTransaction = false;

    private const array TWIN_INDEXES = [
        'transaction_has_offer_components_offer_component_id_index' => ['twin' => 'transaction_has_offer_allowances_offer_allowance_id_index', 'definition' => 'transaction_has_offer_allowances (offer_allowance_id)'],
        'invoices_source_id_index'                                  => ['twin' => 'invoices_source_id_unique', 'definition' => 'invoices (source_id)'],
        'product_categories_name_idx'                               => ['twin' => 'product_categories_name_idx2', 'definition' => 'product_categories USING gin (name gin_trgm_ops)'],
        'product_categories_name_idx1'                              => ['twin' => 'product_categories_name_idx2', 'definition' => 'product_categories USING gin (name gin_trgm_ops)'],
        'stocks_name_idx'                                           => ['twin' => 'stocks_name_idx1', 'definition' => 'stocks USING gin (name gin_trgm_ops)'],
        'redirects_redirection_index'                               => ['twin' => 'redirects_url_index', 'definition' => 'redirects (from_url)'],
    ];

    public function up(): void
    {
        foreach (self::TWIN_INDEXES as $index => ['twin' => $twin]) {
            if ($this->isUsable($twin)) {
                DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $index");
            }
        }
    }

    public function down(): void
    {
        foreach (self::TWIN_INDEXES as $index => ['definition' => $definition]) {
            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS $index ON $definition");
        }
    }

    private function isUsable(string $index): bool
    {
        return (bool)DB::selectOne('select 1 from pg_index where indexrelid = to_regclass(?) and indisvalid', [$index]);
    }
};
