<?php

/*
 * Author Louis Perez
 * Created on 29-12-2026-14h-00m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_note_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->text('categories')->comment('Encrypted with the app key');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_note_categories');
    }
};
