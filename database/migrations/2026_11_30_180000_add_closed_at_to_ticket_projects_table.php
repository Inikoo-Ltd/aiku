<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Enums\Helpers\Ticket\TicketProjectStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('ticket_projects', function (Blueprint $table) {
            $table->timestampTz('closed_at')->nullable();
        });

        DB::table('ticket_projects')
            ->whereIn('status', TicketProjectStatusEnum::closedValues())
            ->update(['closed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('ticket_projects', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });
    }
};
