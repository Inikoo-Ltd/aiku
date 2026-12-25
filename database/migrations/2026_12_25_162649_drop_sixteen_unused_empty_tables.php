<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 25 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public $withinTransaction = false;

    private const array UNUSED_EMPTY_TABLES = [
        'country_language',
        'master_shop_has_master_assets',
        'luna_clients',
        'collection_product',
        'location_raw_materials',
        'role_blueprints',
        'stock_transfers',
        'delivery_note_item_has_feedback',
        'invoice_has_no_invoice_transaction_offer_allowances',
        'order_has_no_transaction_offer_allowances',
        'chunks',
        'email_pushes',
        'shipper_account_stats',
        'new_products',
        'employee_overtime_allowances',
        'organisation_review_stats',
    ];

    public function up(): void
    {
        foreach (self::UNUSED_EMPTY_TABLES as $unusedEmptyTable) {
            DB::transaction(function () use ($unusedEmptyTable) {
                DB::statement("SET LOCAL lock_timeout = '5s'");
                Schema::dropIfExists($unusedEmptyTable);
            });
        }
    }

    public function down(): void
    {
    }
};
