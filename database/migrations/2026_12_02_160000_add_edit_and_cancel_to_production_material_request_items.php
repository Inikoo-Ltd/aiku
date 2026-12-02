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
        Schema::table('production_material_request_items', function (Blueprint $table) {
            $table->string('previous_bring')->nullable();
            $table->timestampTz('edited_at')->nullable();
            $table->unsignedSmallInteger('edited_by_user_id')->nullable();
            $table->foreign('edited_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->unsignedSmallInteger('cancelled_by_user_id')->nullable();
            $table->foreign('cancelled_by_user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('production_material_request_items', function (Blueprint $table) {
            $table->dropForeign(['edited_by_user_id']);
            $table->dropForeign(['cancelled_by_user_id']);
            $table->dropColumn(['previous_bring', 'edited_at', 'edited_by_user_id', 'cancelled_at', 'cancelled_by_user_id']);
        });
    }
};
