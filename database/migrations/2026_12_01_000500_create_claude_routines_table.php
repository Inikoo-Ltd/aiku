<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 00:05:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('claude_routines', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id');
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->string('job');
            $table->string('account', 64);
            $table->string('trigger_id')->unique();
            $table->text('api_key');
            $table->timestampTz('api_key_set_at');
            $table->boolean('is_on')->default(false);
            $table->boolean('helps_on_mondays')->default(false);
            $table->timestampTz('last_started_at')->nullable();
            $table->string('last_session_url')->nullable();
            $table->string('last_error')->nullable();
            $table->timestampTz('last_error_at')->nullable();
            $table->timestampTz('retry_after_at')->nullable();
            $table->timestampTz('stopped_at')->nullable();
            $table->timestampsTz();
            $table->unique(['group_id', 'job', 'account']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claude_routines');
    }
};
