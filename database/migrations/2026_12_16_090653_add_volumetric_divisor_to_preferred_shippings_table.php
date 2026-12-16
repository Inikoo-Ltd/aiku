<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('preferred_shippings', function (Blueprint $table) {
            $table->unsignedInteger('volumetric_divisor')->nullable()->comment('cm3 per kg: the weight band counts each parcel at the larger of its weight and length x width x height / this');
        });
    }

    public function down(): void
    {
        Schema::table('preferred_shippings', function (Blueprint $table) {
            $table->dropColumn('volumetric_divisor');
        });
    }
};
