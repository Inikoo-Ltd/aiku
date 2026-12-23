<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        foreach (['product_developments', 'product_development_items'] as $tableName) {
            if (!Schema::hasColumn($tableName, 'costing')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->jsonb('costing')->default('{}');
                });
            }
        }

        if (!Schema::hasColumn('product_development_components', 'quantity_per_unit')) {
            Schema::table('product_development_components', function (Blueprint $table) {
                $table->decimal('quantity_per_unit', 12, 4)->default(1);
            });
        }

        if (!Schema::hasColumn('product_development_stats', 'number_required_missing_costing')) {
            Schema::table('product_development_stats', function (Blueprint $table) {
                $table->unsignedSmallInteger('number_required_missing_costing')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::table('product_developments', fn (Blueprint $table) => $table->dropColumn('costing'));
        Schema::table('product_development_items', fn (Blueprint $table) => $table->dropColumn('costing'));
        Schema::table('product_development_components', fn (Blueprint $table) => $table->dropColumn('quantity_per_unit'));
        Schema::table('product_development_stats', fn (Blueprint $table) => $table->dropColumn('number_required_missing_costing'));
    }
};
