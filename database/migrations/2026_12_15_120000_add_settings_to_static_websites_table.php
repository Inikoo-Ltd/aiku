<?php

/*
 * Author: Yudhistira Arya
 * Created: Tue, 15 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('static_websites', function (Blueprint $table) {
            $table->jsonb('settings')->default('{}');
        });
    }

    public function down(): void
    {
        Schema::table('static_websites', function (Blueprint $table) {
            $table->dropColumn('settings');
        });
    }
};
