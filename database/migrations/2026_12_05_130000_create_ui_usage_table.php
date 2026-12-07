<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('ui_usage', function (Blueprint $table) {
            $table->date('date');
            $table->unsignedInteger('user_id');
            $table->string('route', 150);
            $table->string('element', 160)->default('');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->primary(['date', 'user_id', 'route', 'element']);
            $table->index(['date', 'route']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ui_usage');
    }
};
