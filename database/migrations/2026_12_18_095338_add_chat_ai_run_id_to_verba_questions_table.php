<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 17:50:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('verba_questions', function (Blueprint $table) {
            $table->unsignedBigInteger('chat_ai_run_id')->nullable()->comment('The Verba agents run started for this question, which records its tokens');
        });
    }

    public function down(): void
    {
        Schema::table('verba_questions', function (Blueprint $table) {
            $table->dropColumn('chat_ai_run_id');
        });
    }
};
