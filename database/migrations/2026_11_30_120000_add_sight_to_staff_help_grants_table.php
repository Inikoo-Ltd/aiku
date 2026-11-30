<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_help_grants', function (Blueprint $table) {
            $table->string('mode', 16)->default('trust')->comment('seen: only while the granter sees the helper\'s screen, trust: carries on unseen');
            $table->jsonb('mode_log')->nullable()->comment('Every mode the granter chose and when');
            $table->unsignedBigInteger('staff_call_id')->nullable()->index()->comment('The call the help started in');
            $table->foreign('staff_call_id')->references('id')->on('staff_calls')->nullOnDelete();
            $table->timestampTz('sight_until')->nullable()->comment('In seen mode the helper has access until then; each "I can see it" moves it on a few seconds');
            $table->string('helper_session', 64)->nullable()->comment('sha256 of the session id of the one browser that pressed Start');
        });
    }

    public function down(): void
    {
        Schema::table('staff_help_grants', function (Blueprint $table) {
            $table->dropForeign(['staff_call_id']);
            $table->dropColumn(['mode', 'mode_log', 'staff_call_id', 'sight_until', 'helper_session']);
        });
    }
};
