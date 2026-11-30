<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:20:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        if (DB::table('users')->whereRaw("lower(nickname) = 'aiku'")->exists()) {
            return;
        }

        $assistantId = DB::table('users')->where('username', 'aiku-assistant')->min('id');
        if ($assistantId) {
            DB::table('users')->where('id', $assistantId)->update(['nickname' => 'Aiku']);
        }
    }

    public function down(): void
    {
        DB::table('users')->where('username', 'aiku-assistant')->where('nickname', 'Aiku')->update(['nickname' => null]);
    }
};
