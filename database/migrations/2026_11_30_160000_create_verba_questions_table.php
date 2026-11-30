<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('verba_questions', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreignId('staff_message_id')->unique()->constrained('staff_messages')->cascadeOnDelete();
            $table->string('route');
            $table->string('status');
            $table->boolean('is_private_answer')->default(false);
            $table->foreignId('answer_message_id')->nullable()->constrained('staff_messages')->nullOnDelete();
            $table->foreignId('shared_message_id')->nullable()->constrained('staff_messages')->nullOnDelete();
            $table->string('failure')->nullable();
            $table->string('model')->nullable();
            $table->unsignedSmallInteger('model_calls')->default(0);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->decimal('cost', 12, 6)->default(0);
            $table->jsonb('tools')->default('{}');
            $table->timestampTz('routine_started_at')->nullable();
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('shared_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'route', 'status']);
            $table->index(['route', 'created_at']);
        });

        Schema::table('staff_messages', function (Blueprint $table) {
            $table->foreignId('verba_question_id')->nullable()->index()->constrained('verba_questions')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_use_verba_ai')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('can_use_verba_ai');
        });

        Schema::table('staff_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verba_question_id');
        });

        Schema::dropIfExists('verba_questions');
    }
};
