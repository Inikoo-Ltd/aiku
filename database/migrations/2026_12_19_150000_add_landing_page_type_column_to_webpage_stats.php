<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * WebpageHydrateChildWebpages writes one column per WebpageTypeEnum case; landing_page was
     * added to website_stats only, so the hydrator failed on any page with a parent.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('webpage_stats', 'number_child_webpages_type_landing_page')) {
            Schema::table('webpage_stats', function (Blueprint $table) {
                $table->unsignedSmallInteger('number_child_webpages_type_landing_page')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('webpage_stats', 'number_child_webpages_type_landing_page')) {
            Schema::table('webpage_stats', function (Blueprint $table) {
                $table->dropColumn('number_child_webpages_type_landing_page');
            });
        }
    }
};
