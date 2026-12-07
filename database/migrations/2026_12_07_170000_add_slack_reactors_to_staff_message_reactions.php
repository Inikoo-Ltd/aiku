<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_message_reactions', function (Blueprint $table) {
            $table->string('slack_user_id')->nullable();
        });

        DB::statement('ALTER TABLE staff_message_reactions DROP CONSTRAINT staff_message_reactions_pkey');
        DB::statement('ALTER TABLE staff_message_reactions ADD COLUMN id bigserial PRIMARY KEY');
        DB::statement('ALTER TABLE staff_message_reactions ALTER COLUMN user_id DROP NOT NULL');
        DB::statement('ALTER TABLE staff_message_reactions ALTER COLUMN emoji TYPE varchar(100)');
        DB::statement('ALTER TABLE staff_message_reactions ADD CONSTRAINT staff_message_reactions_has_reactor CHECK (user_id IS NOT NULL OR slack_user_id IS NOT NULL)');
        DB::statement('CREATE UNIQUE INDEX staff_message_reactions_user_unique ON staff_message_reactions (staff_message_id, user_id, emoji) WHERE user_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX staff_message_reactions_slack_user_unique ON staff_message_reactions (staff_message_id, slack_user_id, emoji) WHERE user_id IS NULL');
    }

    public function down(): void
    {
        DB::statement('DELETE FROM staff_message_reactions WHERE user_id IS NULL');
        DB::statement('DROP INDEX staff_message_reactions_slack_user_unique');
        DB::statement('DROP INDEX staff_message_reactions_user_unique');
        DB::statement('ALTER TABLE staff_message_reactions DROP CONSTRAINT staff_message_reactions_has_reactor');
        DB::statement('ALTER TABLE staff_message_reactions ALTER COLUMN emoji TYPE varchar(16)');
        DB::statement('ALTER TABLE staff_message_reactions ALTER COLUMN user_id SET NOT NULL');
        DB::statement('ALTER TABLE staff_message_reactions DROP COLUMN id');
        DB::statement('ALTER TABLE staff_message_reactions ADD PRIMARY KEY (staff_message_id, user_id, emoji)');

        Schema::table('staff_message_reactions', function (Blueprint $table) {
            $table->dropColumn('slack_user_id');
        });
    }
};
