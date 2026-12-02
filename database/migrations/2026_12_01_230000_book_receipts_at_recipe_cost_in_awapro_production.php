<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        DB::table('productions')->where('slug', 'awapro')->update([
            'settings' => DB::raw("coalesce(settings, '{}')::jsonb || '{\"receipts_at_recipe_cost\": true}'::jsonb"),
        ]);
    }

    public function down(): void
    {
        DB::table('productions')->where('slug', 'awapro')->update([
            'settings' => DB::raw("settings::jsonb - 'receipts_at_recipe_cost'"),
        ]);
    }
};
