<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 27 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public $withinTransaction = false;

    private array $indexes = [
        'delivery_notes_organisation_id_dispatched_at_live_index' => 'ON delivery_notes (organisation_id, dispatched_at) WHERE deleted_at IS NULL',
        'delivery_notes_group_id_dispatched_at_live_index'        => 'ON delivery_notes (group_id, dispatched_at) WHERE deleted_at IS NULL',
        'slack_messages_replies_sent_at_index'                    => 'ON slack_messages (sent_at) WHERE thread_ts IS NOT NULL AND thread_ts <> ts AND deleted_at IS NULL',
        'slack_messages_mentions_sent_at_index'                   => "ON slack_messages (sent_at) WHERE text LIKE '%<@%' AND deleted_at IS NULL",
        'slack_messages_without_words_index'                      => 'ON slack_messages (slack_channel_id, slack_user_id) INCLUDE (subtype) WHERE data IS NULL AND deleted_at IS NULL',
        'notifications_ticket_notifiable_created_at_index'        => "ON notifications (notifiable_type, notifiable_id, created_at) WHERE (data::jsonb)->>'type' = 'ticket'",
        'invoice_transactions_master_family_id_date_index'        => 'ON invoice_transactions (master_family_id, date)',
        'website_search_logs_website_id_created_at_index'         => 'ON website_search_logs (website_id, created_at) INCLUDE (clicked_at, keyword_results_count, web_user_id)',
        'website_search_logs_website_id_query_index'              => 'ON website_search_logs (website_id, lower(trim(query)))',
        'partner_shopping_list_items_stock_id_state_index'        => 'ON partner_shopping_list_items (stock_id, state) WHERE deleted_at IS NULL',
    ];

    public function up(): void
    {
        foreach ($this->indexes as $name => $definition) {
            $this->build('INDEX', $name, $definition);
        }

        $this->build('UNIQUE INDEX', 'order_stats_order_id_unique', 'ON order_stats (order_id)');
        if ($this->isValid('order_stats_order_id_unique')) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS order_stats_order_id_index');
        }
    }

    public function down(): void
    {
        $this->build('INDEX', 'order_stats_order_id_index', 'ON order_stats (order_id)');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS order_stats_order_id_unique');

        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $name");
        }
    }

    private function build(string $kind, string $name, string $definition): void
    {
        if ($this->isValid($name) === false) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $name");
        }

        DB::statement("CREATE $kind CONCURRENTLY IF NOT EXISTS $name $definition");
    }

    private function isValid(string $name): ?bool
    {
        return DB::scalar('select indisvalid from pg_index where indexrelid = to_regclass(?)', [$name]);
    }
};
