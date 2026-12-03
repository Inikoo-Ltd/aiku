<?php

/*
 * Author: Steven Wicca stewicalf@gmail.com
 * Created: Wed, 02 Dec 2026 Central Indonesia Time, Lembeng Beach, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('website_cookie_consent_stats', function (Blueprint $table) {
            $table->unsignedInteger('changed_accepted_all')->default(0)->comment('Later changes from Cookie settings to every category granted');
            $table->unsignedInteger('changed_rejected_all')->default(0)->comment('Later changes from Cookie settings to no category granted');
            $table->unsignedInteger('changed_partial')->default(0)->comment('Later changes from Cookie settings to some categories granted');
        });

        DB::statement("COMMENT ON TABLE website_cookie_consent_stats IS 'Daily counts from our own cookie banner (INI-572), anonymous: no visitor, IP or cookie id is kept. Ignored = shown - (accepted_all + rejected_all + partial). Later changes from Cookie settings are counted apart in changed_* (INI-627)'");
    }

    public function down(): void
    {
        Schema::table('website_cookie_consent_stats', function (Blueprint $table) {
            $table->dropColumn(['changed_accepted_all', 'changed_rejected_all', 'changed_partial']);
        });

        DB::statement("COMMENT ON TABLE website_cookie_consent_stats IS 'Daily counts from our own cookie banner (INI-572), anonymous: no visitor, IP or cookie id is kept. Ignored = shown - (accepted_all + rejected_all + partial). Changes made later from Cookie settings are not counted'");
    }
};
