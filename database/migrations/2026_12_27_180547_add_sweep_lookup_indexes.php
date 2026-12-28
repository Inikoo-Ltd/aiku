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
        'chat_messages_gmail_message_id_index'  => "ON chat_messages ((metadata->>'gmail_message_id')) WHERE (metadata->>'gmail_message_id') IS NOT NULL",
        'upload_records_upload_id_status_index' => 'ON upload_records (upload_id, status)',
        'app_deployments_created_at_index'      => 'ON app_deployments (created_at)',
    ];

    public function up(): void
    {
        foreach ($this->indexes as $name => $definition) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $name");
            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS $name $definition");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS $name");
        }
    }
};
