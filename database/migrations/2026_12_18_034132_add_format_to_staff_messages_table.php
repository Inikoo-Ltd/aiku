<?php

/*
 * Author: Louis Perez <https://github.com/louis-perez>
 * Created: Fri, 18 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Inikoo LTD
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->unsignedSmallInteger('format')->nullable()->comment('Verba text version of body (.ai/rules/verba-text.md): null written before v1, 1 for v1');
        });
    }

    public function down(): void
    {
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->dropColumn('format');
        });
    }
};
