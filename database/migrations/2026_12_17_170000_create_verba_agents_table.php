<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('verba_agents', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id');
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->string('handle');
            $table->string('name');
            $table->text('instructions')->nullable();
            $table->boolean('is_on')->default(false);
            $table->timestampsTz();
            $table->unique(['group_id', 'handle']);
        });

        Schema::table('verba_questions', function (Blueprint $table) {
            $table->foreignId('verba_agent_id')->nullable()->constrained('verba_agents')->nullOnDelete();
            $table->string('agent_run_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('verba_questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verba_agent_id');
            $table->dropColumn('agent_run_hash');
        });

        Schema::dropIfExists('verba_agents');
    }
};
