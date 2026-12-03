<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->jsonb('file')->nullable()->comment('{name, size, mime} of an attached document; the file itself is the media of media_id');
        });
    }

    public function down(): void
    {
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->dropColumn('file');
        });
    }
};
