<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('manufacture_day_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('organisation_id')->index();
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->unsignedSmallInteger('production_id')->index();
            $table->foreign('production_id')->references('id')->on('productions');
            $table->date('date');
            $table->string('state')->default('draft')->index();
            $table->jsonb('off_employee_ids')->default('[]')->comment('artisans the manager marked off for the day');
            $table->timestampTz('proposed_at')->nullable();
            $table->unsignedSmallInteger('proposed_by_user_id')->nullable();
            $table->foreign('proposed_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->unsignedSmallInteger('approved_by_user_id')->nullable();
            $table->foreign('approved_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['production_id', 'date']);
        });

        Schema::create('manufacture_day_plan_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manufacture_day_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('job_order_item_task_id')->index();
            $table->foreign('job_order_item_task_id')->references('id')->on('job_order_item_tasks')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->index()->comment('the step this one is worked with, whose row holds the time; null when it is the lead')->constrained('manufacture_day_plan_steps')->cascadeOnDelete();
            $table->unsignedSmallInteger('employee_id')->nullable()->index();
            $table->foreign('employee_id')->references('id')->on('employees')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0)->comment('order in the artisan\'s day');
            $table->decimal('quantity', 16, 3)->default(0)->comment('left to make when proposed');
            $table->unsignedInteger('minutes')->nullable()->comment('for all of the quantity; null when nothing says how long it takes');
            $table->unsignedInteger('planned_minutes')->nullable()->comment('the part that fits in the day');
            $table->string('minutes_source')->nullable();
            $table->string('unplaced_reason')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->jsonb('data')->default('{}');
            $table->timestampsTz();
            $table->unique(['manufacture_day_plan_id', 'job_order_item_task_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacture_day_plan_steps');
        Schema::dropIfExists('manufacture_day_plans');
    }
};
