<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('slack_emojis', function (Blueprint $table) {
            $table->boolean('is_from_slack')->default(true)->index()->comment('false = made in Verba, Slack does not know it');
            $table->unsignedSmallInteger('created_by_user_id')->nullable();
            $table->foreign('created_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampTz('removed_at')->nullable()->comment('a Verba emoji removed in Verba; kept so old messages still show it');
        });
    }

    public function down(): void
    {
        Schema::table('slack_emojis', function (Blueprint $table) {
            $table->dropForeign(['created_by_user_id']);
            $table->dropColumn(['is_from_slack', 'created_by_user_id', 'removed_at']);
        });
    }
};
