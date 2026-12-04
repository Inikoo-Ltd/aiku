<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_task_tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('staff_task_id');
            $table->foreign('staff_task_id')->references('id')->on('staff_tasks')->cascadeOnDelete();
            $table->unsignedInteger('ticket_id')->index();
            $table->foreign('ticket_id')->references('id')->on('tickets')->cascadeOnDelete();
            $table->unsignedInteger('created_by_id')->nullable();
            $table->foreign('created_by_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['staff_task_id', 'ticket_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_task_tickets');
    }
};
