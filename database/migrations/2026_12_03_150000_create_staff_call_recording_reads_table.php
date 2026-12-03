<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_call_recording_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_call_recording_id');
            $table->foreign('staff_call_recording_id')->references('id')->on('staff_call_recordings')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
            $table->unique(['staff_call_recording_id', 'user_id']);
            $table->index(['user_id', 'read_at']);
        });

        Schema::table('staff_call_recordings', function (Blueprint $table) {
            $table->string('mixed_audio_path')->nullable()->comment('All speakers in one file, made only when the audio is kept');
        });
    }

    public function down(): void
    {
        Schema::table('staff_call_recordings', function (Blueprint $table) {
            $table->dropColumn('mixed_audio_path');
        });

        Schema::dropIfExists('staff_call_recording_reads');
    }
};
