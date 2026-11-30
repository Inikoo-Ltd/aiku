<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_call_participants', function (Blueprint $table) {
            $table->string('browser_session', 64)->nullable()->comment('sha256 of the session id of the browser that joined the call last: watched help only works in that one');
        });
    }

    public function down(): void
    {
        Schema::table('staff_call_participants', function (Blueprint $table) {
            $table->dropColumn('browser_session');
        });
    }
};
