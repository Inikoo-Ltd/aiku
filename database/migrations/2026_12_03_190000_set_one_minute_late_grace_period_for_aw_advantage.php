<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        DB::table('organisations')->where('slug', 'awa')->update(['late_grace_period_minutes' => 1]);
    }

    public function down(): void
    {
        DB::table('organisations')->where('slug', 'awa')->update(['late_grace_period_minutes' => 15]);
    }
};
