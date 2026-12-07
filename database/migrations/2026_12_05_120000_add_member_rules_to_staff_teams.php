<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->boolean('team_everyone')->default(false)->comment('V·Team: every active staff member of its organisations (or the group) is a member');
            $table->jsonb('team_departments')->nullable()->comment('V·Team: HR departments (employees.department) whose staff are members');
            $table->jsonb('team_user_ids')->nullable()->comment('V·Team: people a Verba admin put in by hand, for private and project channels');
            $table->boolean('team_is_project')->default(false)->comment('V·Team: a project channel, archived after weeks with no messages');
        });
    }

    public function down(): void
    {
        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->dropColumn(['team_everyone', 'team_departments', 'team_user_ids', 'team_is_project']);
        });
    }
};
