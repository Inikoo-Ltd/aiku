<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:02
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    private const array PURCHASING_CONTACT_USERNAMES = [
        'aw' => ['kristy'],
        'es' => ['toni', 'quentin'],
        'sk' => ['tomas', 'juraj'],
    ];

    public function up(): void
    {
        Schema::table('org_suppliers', function (Blueprint $table) {
            $table->jsonb('purchasing_contact_user_ids')->default('[]')->comment('purchasing staff the supplier portal lists for this organisation, beside the buyer');
        });

        foreach (self::PURCHASING_CONTACT_USERNAMES as $organisationSlug => $usernames) {
            $organisation = DB::table('organisations')->where('slug', $organisationSlug)->first(['id', 'group_id']);
            if (!$organisation) {
                continue;
            }

            $userIds = collect($usernames)
                ->map(fn (string $username) => DB::table('users')->where('group_id', $organisation->group_id)->where('username', $username)->where('status', true)->value('id'))
                ->filter()
                ->values();
            if ($userIds->isEmpty()) {
                continue;
            }

            DB::table('org_suppliers')->where('organisation_id', $organisation->id)->update(['purchasing_contact_user_ids' => json_encode($userIds->all())]);
        }
    }

    public function down(): void
    {
        Schema::table('org_suppliers', function (Blueprint $table) {
            $table->dropColumn('purchasing_contact_user_ids');
        });
    }
};
