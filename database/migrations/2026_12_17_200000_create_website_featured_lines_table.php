<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('website_featured_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('website_id')->index();
            $table->foreign('website_id')->references('id')->on('websites')->cascadeOnDelete();
            $table->unsignedInteger('product_category_id')->index();
            $table->foreign('product_category_id')->references('id')->on('product_categories')->cascadeOnDelete();
            $table->string('audience', 3);
            $table->string('reason');
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_removed')->default(false);
            $table->date('until')->nullable();
            $table->unsignedSmallInteger('changed_by_user_id')->nullable();
            $table->foreign('changed_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['website_id', 'audience', 'product_category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_featured_lines');
    }
};
