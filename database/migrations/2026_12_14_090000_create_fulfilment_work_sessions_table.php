<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('fulfilment_work_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('organisation_id')->index();
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->unsignedSmallInteger('fulfilment_id');
            $table->foreign('fulfilment_id')->references('id')->on('fulfilments');
            $table->unsignedSmallInteger('employee_id')->index();
            $table->foreign('employee_id')->references('id')->on('employees');
            $table->string('activity')->index();
            $table->unsignedInteger('fulfilment_customer_id')->nullable()->index();
            $table->foreign('fulfilment_customer_id')->references('id')->on('fulfilment_customers')->nullOnDelete();
            $table->dateTimeTz('started_at');
            $table->dateTimeTz('ended_at')->nullable();
            $table->string('note')->nullable();
            $table->unsignedInteger('recorded_by_user_id')->nullable();
            $table->dateTimeTz('left_running_at')->nullable();
            $table->timestampsTz();
            $table->index(['fulfilment_id', 'started_at']);
        });

        DB::statement('CREATE UNIQUE INDEX fulfilment_work_sessions_one_open_per_employee ON fulfilment_work_sessions (employee_id) WHERE ended_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('fulfilment_work_sessions');
    }
};
