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
        'org_stock_audits',
        'wc_user_has_products',
        'invoice_transaction_has_feedback',
        'model_has_feedbacks',
        'aiku_scoped_section_stats',
        'platform_has_clients',
        'tiktok_user_has_orders',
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
