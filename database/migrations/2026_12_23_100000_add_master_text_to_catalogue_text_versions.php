<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('catalogue_text_versions', function (Blueprint $table) {
            $table->text('master_text')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalogue_text_versions', function (Blueprint $table) {
            $table->dropColumn('master_text');
        });
    }
};
