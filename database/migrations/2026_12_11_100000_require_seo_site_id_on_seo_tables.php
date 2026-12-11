<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Step 4 of INI-678 (INI-720): the SEO tables are keyed on the SEO site only. Every screen reads them
 * by seo_site_id since INI-711 to INI-719, so seo_site_id becomes required and the shop_id copies
 * go. Rows still without a site are filled from their shop or website first; what is left belongs
 * to a shop with no website and no SEO site, which no screen can show, and is deleted.
 */
return new class () extends Migration {
    /**
     * Tables that lose shop_id, with the shop's internal SEO site to fill seo_site_id from.
     */
    private const array BY_SHOP = ['seo_competitors', 'seo_tracked_keywords', 'seo_keywords', 'seo_ai_prompts', 'seo_ai_mentions', 'seo_keyword_tags'];

    /**
     * Tables keyed on a website, which keep website_id.
     */
    private const array BY_WEBSITE = ['crawl_schedules', 'seo_backlinks'];

    public function up(): void
    {
        foreach (self::BY_SHOP as $table) {
            DB::statement("UPDATE $table SET seo_site_id = (SELECT MIN(seo_sites.id) FROM seo_sites WHERE seo_sites.shop_id = $table.shop_id) WHERE seo_site_id IS NULL AND shop_id IS NOT NULL");
            $this->deleteOrphans($table);

            // CASCADE takes the shop_id foreign key and the shop_id unique keys with it
            DB::statement("ALTER TABLE $table DROP COLUMN shop_id CASCADE");
            DB::statement("ALTER TABLE $table ALTER COLUMN seo_site_id SET NOT NULL");
        }

        foreach (self::BY_WEBSITE as $table) {
            DB::statement("UPDATE $table SET seo_site_id = (SELECT MIN(seo_sites.id) FROM seo_sites WHERE seo_sites.website_id = $table.website_id) WHERE seo_site_id IS NULL AND website_id IS NOT NULL");
            $this->deleteOrphans($table);
            DB::statement("ALTER TABLE $table ALTER COLUMN seo_site_id SET NOT NULL");
        }

        // One schedule per SEO site, as there was one per website
        DB::statement('ALTER TABLE crawl_schedules DROP CONSTRAINT IF EXISTS crawl_schedules_website_id_unique');
        DB::statement('DROP INDEX IF EXISTS crawl_schedules_website_id_unique');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS crawl_schedules_seo_site_id_unique ON crawl_schedules (seo_site_id)');

        // The weekly report keeps a null site for the report of every website
        DB::statement('ALTER TABLE seo_report_subscriptions DROP COLUMN shop_id CASCADE');
    }

    private function deleteOrphans(string $table): void
    {
        $deleted = DB::delete("DELETE FROM $table WHERE seo_site_id IS NULL");

        if ($deleted) {
            echo "  $table: $deleted rows without an SEO site deleted\n";
        }
    }

    public function down(): void
    {
        foreach ([...self::BY_SHOP, 'seo_report_subscriptions'] as $table) {
            DB::statement("ALTER TABLE $table ADD COLUMN shop_id SMALLINT NULL REFERENCES shops(id) ON DELETE CASCADE");
            DB::statement("UPDATE $table SET shop_id = seo_sites.shop_id FROM seo_sites WHERE seo_sites.id = $table.seo_site_id");
        }

        foreach ([...self::BY_SHOP, ...self::BY_WEBSITE] as $table) {
            DB::statement("ALTER TABLE $table ALTER COLUMN seo_site_id DROP NOT NULL");
        }

        DB::statement('DROP INDEX IF EXISTS crawl_schedules_seo_site_id_unique');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS crawl_schedules_website_id_unique ON crawl_schedules (website_id)');
    }
};
