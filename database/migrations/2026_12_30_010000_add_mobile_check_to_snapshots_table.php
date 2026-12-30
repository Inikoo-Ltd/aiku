<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('snapshots', function (Blueprint $table) {
            $table->dateTimeTz('mobile_checked_at')->nullable();
            $table->string('mobile_check_skip_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('snapshots', function (Blueprint $table) {
            $table->dropColumn(['mobile_checked_at', 'mobile_check_skip_reason']);
        });
    }
};
