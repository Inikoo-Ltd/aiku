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
        'addresses_normalised_postal_code_index' => "ON addresses ((regexp_replace(lower(postal_code), '[^a-z0-9]', '', 'g')) text_pattern_ops)",
        'orders_customer_id_submitted_at_index'  => 'ON orders (customer_id, submitted_at) WHERE deleted_at IS NULL',
        'customers_shop_id_slug_index'           => 'ON customers (shop_id, slug) WHERE deleted_at IS NULL',
        'customers_organisation_id_slug_index'   => 'ON customers (organisation_id, slug) WHERE deleted_at IS NULL',
    ];

    public function up(): void
    {
        foreach ($this->indexes as $name => $definition) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $name");
            DB::statement("CREATE INDEX CONCURRENTLY $name $definition");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $name");
        }
    }
};
