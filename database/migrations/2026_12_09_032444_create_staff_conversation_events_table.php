<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 11:20:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_conversation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_conversation_id')->constrained('staff_conversations')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 32);
            $table->timestampTz('created_at', 6)->useCurrent();
            $table->index(['staff_conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_conversation_events');
    }
};
