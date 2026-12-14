<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('master_collection_product_positions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('master_collection_id')->index();
            $table->foreign('master_collection_id')->references('id')->on('master_collections')->cascadeOnDelete();
            $table->unsignedInteger('master_asset_id')->index();
            $table->foreign('master_asset_id')->references('id')->on('master_assets')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->timestampsTz();
            $table->unique(['master_collection_id', 'master_asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_collection_product_positions');
    }
};
