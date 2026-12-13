<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 09:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * HELP-5255: a video gets its own blog page on a website (blog category Videos), so it needs the
     * text shown under it, its length for the search engine video data, and a count column per website
     * and webpage, since WebsiteHydrateWebpages and WebpageHydrateChildWebpages write one per sub type.
     */
    private const STATS_COLUMNS = [
        'website_stats' => 'number_webpages_sub_type_videos',
        'webpage_stats' => 'number_child_webpages_sub_type_videos',
    ];

    public function up(): void
    {
        Schema::table('hosted_videos', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
        });

        foreach (self::STATS_COLUMNS as $tableName => $column) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $column) {
                if (!Schema::hasColumn($tableName, $column)) {
                    $table->unsignedSmallInteger($column)->default(0);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('hosted_videos', function (Blueprint $table) {
            $table->dropColumn(['description', 'duration_seconds']);
        });

        foreach (self::STATS_COLUMNS as $tableName => $column) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $column) {
                if (Schema::hasColumn($tableName, $column)) {
                    $table->dropColumn($column);
                }
            });
        }
    }
};
