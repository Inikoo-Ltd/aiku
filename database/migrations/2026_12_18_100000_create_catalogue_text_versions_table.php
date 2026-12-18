<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('catalogue_text_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('shop_id')->index();
            $table->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedInteger('model_id');
            $table->string('field');
            $table->text('text')->nullable();
            $table->string('source');
            $table->unsignedSmallInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('review_reason')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampsTz();
            $table->index(['model_type', 'model_id', 'field', 'id']);
            $table->index(['shop_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogue_text_versions');
    }
};
