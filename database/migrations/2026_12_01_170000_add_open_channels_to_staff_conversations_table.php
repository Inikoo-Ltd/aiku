<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->text('purpose')->nullable();
            $table->boolean('is_open')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'is_open']);
        });
    }
};
