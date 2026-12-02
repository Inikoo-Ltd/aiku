<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        DB::table('users')->whereRaw("jsonb_exists(settings::jsonb, 'jira')")->update([
            'settings' => DB::raw("settings::jsonb - 'jira'"),
        ]);
    }

    public function down(): void
    {
    }
};
