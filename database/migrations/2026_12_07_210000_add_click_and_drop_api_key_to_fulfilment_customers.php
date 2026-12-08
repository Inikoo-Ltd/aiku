<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('fulfilment_customers', function (Blueprint $table) {
            $table->text('click_and_drop_api_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fulfilment_customers', function (Blueprint $table) {
            $table->dropColumn('click_and_drop_api_key');
        });
    }
};
