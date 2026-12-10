<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('job_order_item_task_allotments', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('job_order_item_task_id')->index();
            $table->foreign('job_order_item_task_id')->references('id')->on('job_order_item_tasks')->cascadeOnDelete();
            $table->unsignedSmallInteger('employee_id')->index();
            $table->foreign('employee_id')->references('id')->on('employees');
            $table->decimal('quantity', 16, 3);
            $table->timestampsTz();
            $table->unique(['job_order_item_task_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_order_item_task_allotments');
    }
};
