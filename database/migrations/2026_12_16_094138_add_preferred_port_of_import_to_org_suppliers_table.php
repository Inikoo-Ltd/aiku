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
        Schema::table('org_suppliers', function (Blueprint $table) {
            $table->string('preferred_port_of_import')->nullable()->comment('the port this organisation prefers to import this supplier\'s goods through');
        });
    }

    public function down(): void
    {
        Schema::table('org_suppliers', function (Blueprint $table) {
            $table->dropColumn('preferred_port_of_import');
        });
    }
};
