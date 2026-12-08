<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('supplier_payment_route')->default('via_agent');
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('supplier_payment_route')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn('supplier_payment_route');
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('supplier_payment_route');
        });
    }
};
