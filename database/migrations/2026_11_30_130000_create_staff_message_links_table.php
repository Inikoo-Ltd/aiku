<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_message_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_message_id')->nullable();
            $table->foreign('staff_message_id')->references('id')->on('staff_messages')->cascadeOnDelete();
            $table->unsignedBigInteger('slack_message_id')->nullable();
            $table->foreign('slack_message_id')->references('id')->on('slack_messages')->cascadeOnDelete();
            $table->string('model_type')->comment('Ticket, StaffTask');
            $table->unsignedInteger('model_id');
            $table->string('type', 16)->comment('raised, added');
            $table->unsignedInteger('created_by_id')->nullable();
            $table->foreign('created_by_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['model_type', 'model_id']);
            $table->unique(['staff_message_id', 'model_type', 'model_id']);
            $table->unique(['slack_message_id', 'model_type', 'model_id']);
        });

        DB::statement('ALTER TABLE staff_message_links ADD CONSTRAINT staff_message_links_one_message CHECK (num_nonnulls(staff_message_id, slack_message_id) = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_message_links');
    }
};
