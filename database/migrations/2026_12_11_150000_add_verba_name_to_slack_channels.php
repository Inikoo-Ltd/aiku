<?php

/*
 * Author: Louis Perez <https://github.com/louis-perez>
 * Created: Fri, 11 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Inikoo LTD
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('slack_channels', function (Blueprint $table) {
            $table->string('verba_name')->nullable()->comment('The name given in Verba: shown in aiku instead of Slack\'s, which Slack keeps');
        });
    }

    public function down(): void
    {
        Schema::table('slack_channels', function (Blueprint $table) {
            $table->dropColumn('verba_name');
        });
    }
};
