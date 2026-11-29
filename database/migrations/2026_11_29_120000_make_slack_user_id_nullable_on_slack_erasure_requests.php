<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('slack_erasure_requests', function (Blueprint $table) {
            $table->string('slack_user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('slack_erasure_requests', function (Blueprint $table) {
            $table->string('slack_user_id')->nullable(false)->change();
        });
    }
};
