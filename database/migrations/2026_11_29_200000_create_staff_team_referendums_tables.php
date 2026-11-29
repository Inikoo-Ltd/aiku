<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_team_referendums', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedInteger('staff_conversation_id')->index();
            $table->foreign('staff_conversation_id')->references('id')->on('staff_conversations')->cascadeOnDelete();
            $table->string('kind');
            $table->unsignedSmallInteger('organisation_id')->nullable();
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->unsignedInteger('proposer_id');
            $table->foreign('proposer_id')->references('id')->on('users');
            $table->timestampTz('proposals_close_at');
            $table->timestampTz('votes_close_at')->index();
            $table->timestampTz('decided_at')->nullable();
            $table->string('outcome')->nullable();
            $table->unsignedBigInteger('winning_option_id')->nullable();
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX staff_team_referendums_one_open ON staff_team_referendums (staff_conversation_id, kind, coalesce(organisation_id, 0)) WHERE decided_at IS NULL');

        Schema::create('staff_team_referendum_options', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_team_referendum_id')->index();
            $table->foreign('staff_team_referendum_id')->references('id')->on('staff_team_referendums')->cascadeOnDelete();
            $table->unsignedSmallInteger('group_id');
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users');
            $table->boolean('is_keep')->default(false);
            $table->string('name', 64)->nullable();
            $table->jsonb('crest')->nullable();
            $table->unsignedInteger('image_id')->nullable();
            $table->string('region', 12)->nullable();
            $table->timestampsTz();
        });

        Schema::create('staff_team_referendum_votes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_team_referendum_id');
            $table->foreign('staff_team_referendum_id')->references('id')->on('staff_team_referendums')->cascadeOnDelete();
            $table->unsignedBigInteger('staff_team_referendum_option_id')->index();
            $table->foreign('staff_team_referendum_option_id')->references('id')->on('staff_team_referendum_options')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users');
            $table->timestampsTz();
            $table->unique(['staff_team_referendum_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_team_referendum_votes');
        Schema::dropIfExists('staff_team_referendum_options');
        Schema::dropIfExists('staff_team_referendums');
    }
};
