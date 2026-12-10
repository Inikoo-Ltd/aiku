<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    private const array BUYER_USERNAMES = [
        'aw' => 'kristy',
        'es' => 'toni',
        'sk' => 'tomas',
    ];

    public function up(): void
    {
        Schema::table('org_suppliers', function (Blueprint $table) {
            $table->unsignedInteger('buyer_user_id')->nullable()->index()->comment('reviews the order plan of this supplier for the organisation');
            $table->foreign('buyer_user_id')->references('id')->on('users')->nullOnDelete();
        });

        foreach (self::BUYER_USERNAMES as $organisationSlug => $username) {
            $organisation = DB::table('organisations')->where('slug', $organisationSlug)->first(['id', 'group_id']);
            if (!$organisation) {
                continue;
            }

            $userId = DB::table('users')->where('group_id', $organisation->group_id)->where('username', $username)->where('status', true)->value('id');
            if (!$userId) {
                continue;
            }

            DB::table('org_suppliers')->where('organisation_id', $organisation->id)->whereNull('buyer_user_id')->update(['buyer_user_id' => $userId]);
        }

        DB::statement("
            update org_suppliers
            set buyer_user_id = latest.buyer_id
            from (
                select distinct on (po.parent_id) po.parent_id as org_supplier_id, po.buyer_id
                from purchase_orders po
                join users on users.id = po.buyer_id and users.status
                where po.parent_type = 'OrgSupplier' and po.deleted_at is null and po.submitted_at is not null and po.buyer_id is not null
                order by po.parent_id, po.submitted_at desc
            ) latest
            where org_suppliers.id = latest.org_supplier_id and org_suppliers.buyer_user_id is null
        ");
    }

    public function down(): void
    {
        Schema::table('org_suppliers', function (Blueprint $table) {
            $table->dropForeign(['buyer_user_id']);
            $table->dropColumn('buyer_user_id');
        });
    }
};
