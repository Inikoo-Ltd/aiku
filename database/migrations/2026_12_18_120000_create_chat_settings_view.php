<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    /**
     * The settings columns of groups, organisations and shops are hidden from every read only login because they
     * carry keys and tokens, and with them went what customer service set up for the inbox: courier domains,
     * blocked and labelled senders, opening hours. This view gives the chat part back, and from the Gmail part only
     * the address and the sender lists. Chat keys that read like a secret (slack_token, widget_key) are left out,
     * and so is anything Slack: a key added under chat later is shown unless its name says what it is.
     */
    public function up(): void
    {
        DB::statement("create or replace function chat_settings_without_secrets(chat jsonb) returns jsonb language sql immutable as $$
            select coalesce(jsonb_object_agg(key, value), '{}'::jsonb)
            from jsonb_each(case when jsonb_typeof(chat) = 'object' then chat else '{}'::jsonb end)
            where key !~* '(token|key|secret|passw|credential|webhook|slack)'
        $$");

        DB::statement("create view chat_settings with (security_barrier = true) as
            select 'group'::varchar as scope, g.id as group_id, null::smallint as organisation_id, null::smallint as shop_id, g.slug,
                chat_settings_without_secrets(g.settings->'chat') as chat, null::jsonb as gmail
            from groups g
            union all
            select 'organisation', o.group_id, o.id, null, o.slug,
                chat_settings_without_secrets(o.settings->'chat'), null
            from organisations o
            union all
            select 'shop', s.group_id, s.organisation_id, s.id, s.slug,
                chat_settings_without_secrets(s.settings->'chat'),
                nullif(jsonb_strip_nulls(jsonb_build_object(
                    'email', s.settings#>'{gmail,email}',
                    'sender_name', s.settings#>'{gmail,sender_name}',
                    'blocked_senders', s.settings#>'{gmail,blocked_senders}',
                    'labeled_senders', s.settings#>'{gmail,labeled_senders}',
                    'connected_at', s.settings#>'{gmail,connected_at}',
                    'revoked_at', s.settings#>'{gmail,revoked_at}',
                    'last_fetched_at', s.settings#>'{gmail,last_fetched_at}'
                )), '{}'::jsonb)
            from shops s");
    }

    public function down(): void
    {
        DB::statement('drop view if exists chat_settings');
        DB::statement('drop function if exists chat_settings_without_secrets(jsonb)');
    }
};
