<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use App\Actions\Web\Seo\SyncSeoSites;
use App\Models\SysAdmin\Group;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        $group = Group::orderBy('id')->first();

        if (!$group) {
            return;
        }

        foreach (SyncSeoSites::GROUP_DOMAINS as $domain) {
            SyncSeoSites::make()->syncGroupDomain($group, $domain);
        }
    }

    public function down(): void
    {
    }
};
