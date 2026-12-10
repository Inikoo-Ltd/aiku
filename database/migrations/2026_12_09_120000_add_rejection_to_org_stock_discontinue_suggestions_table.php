<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('org_stock_discontinue_suggestions', function (Blueprint $table) {
            $table->timestampTz('rejected_at')->nullable()->index();
            $table->unsignedSmallInteger('rejected_by_user_id')->nullable();
            $table->foreign('rejected_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('org_stock_discontinue_suggestions', function (Blueprint $table) {
            $table->dropForeign(['rejected_by_user_id']);
            $table->dropColumn(['rejected_at', 'rejected_by_user_id', 'rejection_reason']);
        });
    }
};
