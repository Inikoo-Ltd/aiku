<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('staff_message_access_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedInteger('subject_user_id')->index()->comment('Whose messages are opened');
            $table->foreign('subject_user_id')->references('id')->on('users');
            $table->unsignedInteger('requested_by_user_id');
            $table->foreign('requested_by_user_id')->references('id')->on('users');
            $table->string('reason')->comment('legal_obligation or formal_investigation');
            $table->text('reason_details');
            $table->jsonb('sources')->comment('verba, slack');
            $table->date('period_from');
            $table->date('period_to');
            $table->boolean('tell_forbidden')->default(false);
            $table->text('tell_forbidden_basis')->nullable();
            $table->string('status')->default('pending')->comment('pending, approved, refused or closed');
            $table->unsignedInteger('approved_by_user_id')->nullable();
            $table->foreign('approved_by_user_id')->references('id')->on('users');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->unsignedInteger('ended_by_user_id')->nullable();
            $table->foreign('ended_by_user_id')->references('id')->on('users');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('subject_told_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE staff_message_access_requests ADD CONSTRAINT staff_message_access_requests_two_people CHECK (requested_by_user_id <> subject_user_id AND (approved_by_user_id IS NULL OR (approved_by_user_id <> requested_by_user_id AND approved_by_user_id <> subject_user_id)))');

        Schema::create('staff_message_access_views', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_message_access_request_id')->index();
            $table->foreign('staff_message_access_request_id')->references('id')->on('staff_message_access_requests');
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users');
            $table->string('source')->nullable()->comment('verba or slack; null when only the list of conversations was seen');
            $table->unsignedBigInteger('conversation_id')->nullable()->comment('staff_conversations.id or slack_channels.id');
            $table->jsonb('message_ids');
            $table->jsonb('told_user_ids');
            $table->jsonb('untold_slack_user_ids')->comment('Members with no aiku account to tell');
            $table->string('ip_address', 45)->nullable();
            $table->timestampTz('viewed_at');
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION staff_message_access_views_are_permanent() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'The record of who opened messages cannot be changed or removed';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER staff_message_access_views_permanent BEFORE UPDATE OR DELETE ON staff_message_access_views
                FOR EACH ROW EXECUTE FUNCTION staff_message_access_views_are_permanent();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_message_access_views');
        Schema::dropIfExists('staff_message_access_requests');
        DB::unprepared('DROP FUNCTION IF EXISTS staff_message_access_views_are_permanent()');
    }
};
