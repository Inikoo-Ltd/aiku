<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->boolean('is_forwarded')->default(false)
                ->comment('a copy of another message, shown as Forwarded; where it came from is never kept');
        });
    }

    public function down(): void
    {
        Schema::table('staff_messages', function (Blueprint $table) {
            $table->dropColumn('is_forwarded');
        });
    }
};
