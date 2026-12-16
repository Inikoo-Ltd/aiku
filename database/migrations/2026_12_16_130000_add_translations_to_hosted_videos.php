<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * HELP-5315: a video's title and the text under it in each website language. title and description stay the
     * English ones.
     */
    public function up(): void
    {
        Schema::table('hosted_videos', function (Blueprint $table) {
            $table->jsonb('title_i8n')->nullable();
            $table->jsonb('description_i8n')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hosted_videos', function (Blueprint $table) {
            $table->dropColumn(['title_i8n', 'description_i8n']);
        });
    }
};
