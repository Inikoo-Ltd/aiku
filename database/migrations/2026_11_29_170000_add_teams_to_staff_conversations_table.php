<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->jsonb('team_job_position_codes')->nullable()->comment('Set on a V·Team: everyone holding one of these job positions is a member, nobody else');
            $table->jsonb('team_organisation_ids')->nullable()->comment('V·Team region: only holders in these organisations; null = group-wide');
            $table->string('team_region')->nullable()->comment('Badge of a V·Team that declared independence, e.g. UK');
            $table->unsignedBigInteger('team_parent_id')->nullable()->index()->comment('The group-wide V·Team a regional one broke away from');
            $table->foreign('team_parent_id')->references('id')->on('staff_conversations')->nullOnDelete();
            $table->jsonb('crest')->nullable()->comment('V·Team crest drawn by aiku: colour, icon, initials');
            $table->unsignedInteger('image_id')->nullable()->comment('V·Team crest logo uploaded by a Verba admin, used instead of the drawn crest');
            $table->timestampTz('team_archived_at')->nullable();
        });

        Schema::table('staff_conversation_participants', function (Blueprint $table) {
            $table->timestampTz('muted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff_conversation_participants', function (Blueprint $table) {
            $table->dropColumn('muted_at');
        });

        Schema::table('staff_conversations', function (Blueprint $table) {
            $table->dropForeign(['team_parent_id']);
            $table->dropColumn(['team_job_position_codes', 'team_organisation_ids', 'team_region', 'team_parent_id', 'crest', 'image_id', 'team_archived_at']);
        });
    }
};
