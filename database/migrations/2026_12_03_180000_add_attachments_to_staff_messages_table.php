<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->jsonb('attachments')->nullable()->comment('[{media_id, name, size, mime, is_image}], up to 5 pictures or documents sent together');
        });
    }

    public function down(): void
    {
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->dropColumn('attachments');
        });
    }
};
