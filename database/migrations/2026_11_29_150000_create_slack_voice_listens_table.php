<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('slack_voice_listens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('slack_message_id');
            $table->foreign('slack_message_id')->references('id')->on('slack_messages')->cascadeOnDelete();
            $table->unsignedInteger('user_id')->index();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->timestampTz('listened_at');
            $table->unique(['slack_message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slack_voice_listens');
    }
};
