<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('recurring_bill_transactions', function (Blueprint $table) {
            $table->decimal('discount_percentage', 9, 6)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('recurring_bill_transactions', function (Blueprint $table) {
            $table->decimal('discount_percentage')->default(0)->change();
        });
    }
};
