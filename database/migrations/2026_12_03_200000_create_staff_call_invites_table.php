<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_call_invites', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_call_id');
            $table->foreign('staff_call_id')->references('id')->on('staff_calls')->cascadeOnDelete();
            $table->unsignedInteger('user_id')->index();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('invited_by_user_id');
            $table->foreign('invited_by_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->timestampTz('rung_at');
            $table->timestampTz('declined_at')->nullable();
            $table->timestampTz('missed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['staff_call_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_call_invites');
    }
};
