<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_note_keys', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->uuid('key_id')->comment('Changes when the person resets the key');
            $table->unsignedInteger('revision')->default(1)->comment('Goes up on every change of this row');
            $table->unsignedSmallInteger('format')->default(1);
            $table->unsignedInteger('iterations')->comment('PBKDF2-SHA256');
            $table->string('salt', 64);
            $table->string('passphrase_nonce', 32);
            $table->string('passphrase_wrapped_key', 128);
            $table->string('recovery_nonce', 32);
            $table->string('recovery_wrapped_key', 128);
            $table->string('write_proof_hash', 64)->comment('SHA-256 of what only a device holding the key can send');
            $table->timestampsTz();
        });

        Schema::create('staff_notes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedInteger('user_id')->index();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->uuid('key_id');
            $table->unsignedInteger('version')->default(1);
            $table->string('nonce', 32);
            $table->text('ciphertext');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_notes');
        Schema::dropIfExists('staff_note_keys');
    }
};
