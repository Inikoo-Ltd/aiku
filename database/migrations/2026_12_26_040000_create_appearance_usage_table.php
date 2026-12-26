<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 26 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('appearance_usage', function (Blueprint $table) {
            $table->date('date');
            $table->unsignedInteger('user_id');
            $table->string('choice', 6);
            $table->string('shown', 5);
            $table->unsignedInteger('seconds')->default(0);
            $table->primary(['date', 'user_id', 'choice', 'shown']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appearance_usage');
    }
};
