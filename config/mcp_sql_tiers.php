<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 09 Oct 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/*
 * Who reads what through MCP SQL. Every MCP SQL query logs in as a PostgreSQL role that is a
 * member of the user's tiers only, so PostgreSQL itself refuses any table or column the tiers
 * were not granted. A user's tiers come from their job positions. Applied to the database by
 * `php artisan mcp:sync-sql-roles`, which every deploy runs after migrating. Patterns are shell
 * globs on table names; a table matched by `never` is granted to no tier whatever else matches it.
 */

return [

    /*
     * Credentials, card tokens, private messages: no tier, not even engineering.
     */
    'never' => [
        'oauth_*', 'mcp_oauth_attempts', 'personal_access_tokens', 'passkeys', 'password_resets', 'web_user_password_resets',
        'mit_saved_cards', 'fcm_tokens', 'user_push_subscriptions', 'user_failed_log_ins', 'web_user_failed_logins',
        'allegro_users', 'amazon_users', 'ebay_users', 'magento_users', 'shopify_users', 'tiktok_users', 'wix_users', 'woo_commerce_users',
        'shopify_user_has_fulfilments', 'tiktok_user_has_*',
        'shipper_accounts', 'carrier_rate_cards', 'carrier_invoice_lines', 'staff_messages', 'staff_message_*', 'staff_notes', 'staff_note_keys', 'staff_plain_notes', 'staff_note_categories', 'staff_call_recording*', 'slack_*', 'email_archive_messages', 'staff_meeting_guests', 'staff_team_referendum_votes', 'verba_approvals', 'claude_routines',
        'bank_connections', 'bank_transactions', 'bank_transactions_masked', 'bank_balances', 'bank_payees', 'bank_payee_aliases', 'bank_payee_tax_ids', 'received_e_invoices',
        'telescope_*', 'migrations', 'pg_stat_statements*',
    ],

    /*
     * Columns that hold, or whose JSON can hold, passwords, keys or tokens. No read only login reads them: not the
     * tiers, not unrestricted users, not `other_read_only_logins` or `credentials_only_logins`. PostgreSQL cannot hide one key inside a JSON
     * column, so the whole column is hidden. Add every new one here: a test looks for names that look like one.
     * bank_connections.sync_data is here for another reason: it keeps the last balances read from the banks.
     */
    'credential_columns' => [
        'users'                    => ['password', 'legacy_password', 'password_history', 'remember_token', 'google2fa_secret'],
        'web_users'                => ['password', 'remember_token', 'data'],
        'employees'                => ['pin'],
        'password_resets'          => ['token'],
        'web_user_password_resets' => ['token'],
        'personal_access_tokens'   => ['token'],
        'oauth_clients'            => ['secret'],
        'oauth_device_codes'       => ['user_code'],
        'passkeys'                 => ['credential_id', 'credential'],
        'fcm_tokens'               => ['fcm_token'],
        'user_push_subscriptions'  => ['endpoint', 'auth_token'],
        'staff_meeting_guests'     => ['secret_hash'],
        'staff_meetings'           => ['code'],
        'supplier_share_links'     => ['token_hash', 'code_hash'],
        'clocking_machines'        => ['kiosk_token'],
        'qr_scan_logs'             => ['qr_token'],
        'clocking_machine_qr_codes' => ['hash'],
        'groups'                   => ['settings'],
        'organisations'            => ['settings'],
        'shops'                    => ['settings'],
        'websites'                 => ['cloudflare_token', 'settings'],
        'shippers'                 => ['settings', 'data'],
        'shipper_accounts'         => ['credentials', 'settings', 'data'],
        'payment_accounts'         => ['data'],
        'payment_account_shop'     => ['data'],
        'bank_connections'         => ['credentials', 'sync_data'],
        'mit_saved_cards'          => ['token', 'data'],
        'fulfilment_customers'     => ['webhook_access_key', 'click_and_drop_api_key'],
        'competitors'              => ['feed_url', 'price_feed_url', 'username', 'password', 'cookies'],
        'allegro_users'            => ['access_token', 'refresh_token'],
        'amazon_users'             => ['settings', 'data'],
        'ebay_users'               => ['settings'],
        'magento_users'            => ['password', 'settings', 'data'],
        'shopify_users'            => ['password', 'remember_token', 'shopify_offline_refresh_token'],
        'tiktok_users'             => ['access_token', 'refresh_token'],
        'wix_users'                => ['access_token'],
        'woo_commerce_users'       => ['consumer_key', 'consumer_secret', 'settings'],
        'fetch_records'            => ['model_data'],
        'slack_connections'        => ['token'],
        'claude_routines'          => ['api_key'],
        'print_stations'           => ['pairing_code_hash', 'token_hash'],
    ],

    /*
     * Tables readable only with some columns left out (column-level GRANT SELECT), besides credential_columns.
     */
    'hidden_columns' => [
        'print_station_jobs' => ['pdf_base64'],
        'users'             => ['reset_password'],
        'web_users'         => ['reset_password'],
        'employees'         => ['salary', 'religion', 'identity_document_type', 'identity_document_number', 'identity_document_issued_by', 'insurance_number', 'bank_account_name', 'bank_account_number'],
        'manufacture_pay_bands'     => ['hourly_rate'],
        'manufacture_task_sessions' => ['hourly_rate', 'bonus', 'operative_reward_amount', 'pay', 'task_work_cost'],
        'manufacture_tasks'         => ['operative_reward_amount'],
    ],

    /*
     * Hidden columns a tier may read after all. A column-only tier: it grants no tables.
     */
    'shown_columns' => [
        'payroll' => [
            'employees'                 => ['salary', 'bank_account_name', 'bank_account_number'],
            'manufacture_pay_bands'     => ['hourly_rate'],
            'manufacture_task_sessions' => ['hourly_rate', 'bonus', 'operative_reward_amount', 'pay', 'task_work_cost'],
            'manufacture_tasks'         => ['operative_reward_amount'],
        ],
        'hr_records' => [
            'employees' => ['identity_document_type', 'identity_document_number', 'identity_document_issued_by', 'insurance_number'],
        ],
    ],

    /*
     * Tables no read only login reads whole, not even the one of unrestricted users: who is paid what, wages included
     * (Raul, 30 Nov 2026). They read bank_transactions_masked instead, where money paid out shows a payee number in
     * place of the name; the name of a line is looked up on screen by somebody allowed to see it. What the banks hold
     * (bank_balances) is read by no SQL login either: only through bank-balances-tool, by the people given it one by
     * one (Raul, 14 Dec 2026, HELP-5259). The masked view still gives every line with its amount, so the lines of a
     * bank with its whole history in aiku add up to about what it holds. The invoices received (received_e_invoices,
     * with the whole document) are read on screen only, by the people given the organisation's sensitive information
     * (Raul, 23 Dec 2026). My notes are read by their author only (INI-788).
     */
    'unrestricted_hidden_tables' => ['bank_transactions', 'bank_balances', 'bank_payees', 'bank_payee_aliases', 'bank_payee_tax_ids', 'received_e_invoices', 'staff_notes', 'staff_note_keys', 'staff_plain_notes', 'staff_note_categories'],

    /*
     * Other read only logins of the database that lose the tables above and credential_columns, besides the one of
     * unrestricted users.
     */
    'other_read_only_logins' => ['claude_ro', 'ro_devels'],

    /*
     * Read only logins that lose credential_columns and nothing else changes for them: the lists above also give a
     * login the masked bank view.
     */
    'credentials_only_logins' => [],

    /*
     * Columns the full read only login of unrestricted users (mcp_sql_unrestricted) cannot read either, besides
     * credential_columns: what staff wrote to each other. Ids, times, authors, members, channel names (private ones too) and counts stay readable for fixing things
     * (Raul, 26 Nov 2026, INI-427; names and members confirmed 27 Nov, INI-435). And what staff are paid: the login is
     * shared by the engineers, who are not chosen one by one to read salaries (Raul, 23 Dec 2026).
     */
    'unrestricted_hidden_columns' => [
        'employees'                  => ['salary', 'bank_account_name', 'bank_account_number'],
        'staff_messages'             => ['body', 'file', 'attachments'],
        'staff_message_schedules'    => ['text', 'failure_reason'],
        'staff_message_translations' => ['body'],
        'staff_message_stories'      => ['headline', 'blurb'],
        'staff_message_access_requests' => ['subject_user_id', 'reason_details', 'tell_forbidden', 'tell_forbidden_basis'],
        'slack_messages'             => ['text', 'data', 'search_vector'],
        'slack_message_versions'     => ['text', 'data'],
        'slack_files'                => ['name', 'data'],
        'staff_call_recordings'      => ['transcript', 'summary'],
        'staff_call_recording_tracks' => ['speaker'],
        'verba_approvals'            => ['arguments'],
    ],

    /*
     * Tables the broad base globs (*_stats, product_*) would hand to everyone, that belong to
     * one tier instead: per person activity, HR and money totals, customer links.
     */
    'not_base' => [
        'user_*', 'employee_*', 'guest_*', '*_human_resources_stats', '*_accounting_stats', 'payment_*_stats',
        'org_payment_service_provider_stats', 'product_has_exclusive_customers', 'product_last_seens',
    ],

    /*
     * Tables the procurement globs (supplier_*, agent_*, stock_deliver*) would hand to everyone who reads purchase
     * orders, that belong to purchase_invoices instead: what suppliers, agents and carriers invoice and what agents
     * were paid (Raul, 23 Dec 2026).
     */
    'not_procurement' => ['supplier_invoices', 'agent_invoices', 'agent_monthly_invoices', 'agent_payments', 'stock_delivery_service_invoice*'],

    'tiers' => [

        /*
         * Everyone with SQL: reference data, the catalogue, stock, and the stats and time
         * series behind every dashboard (they carry sales totals, which every shopkeeper sees).
         */
        'base' => [
            'groups', 'organisations', 'shops', 'warehouses', 'warehouse_areas', 'countries', 'country_*', 'currencies', 'currency_exchanges',
            'languages', 'timezones', 'tax_categories', 'tags', 'model_has_tags', 'translation_*',
            'products', 'product_*', 'assets', 'asset_*', 'historic_asset*', 'variants', 'variant_*', 'bundles', 'bundle_items', 'services', 'charges', 'charge_stats', 'rentals',
            'collections', 'collection_*', 'model_has_collections', 'brands', 'brand_*', 'model_has_brands', 'catalogue_*',
            'master_*', 'model_has_master_collections',
            'trade_units', 'trade_unit*', 'model_has_trade_units', 'ingredients', 'tariff_codes', 'barcodes', 'model_has_barcodes',
            'stocks', 'stock_families', 'stock_family_*', 'stock_stats', 'stock_time_series*', 'stock_has_supplier_products',
            'org_stocks', 'org_stock_families', 'org_stock_family_*', 'org_stock_stats', 'org_stock_time_series*', 'org_stock_has_org_supplier_products',
            'packagings', 'packaging_*', 'epr_*', 'leaflets', 'model_has_leaflets', 'boxes', 'artefact*', 'media', 'model_has_media', 'image_short_urls',
            '*_stats', '*_time_series', '*_time_series_records', '*tsr_*', 'sfsr_*', 'osfsr_*', 'pctr_*', 'mpctr_*', 'dashboard_time_series_aggregates',
            'shop_sales_targets', 'sales_target_tips', 'sales_channels', 'shop_has_sales_channels', 'platforms',
            'job_positions', 'job_position_categories', 'workplaces', 'work_areas', 'org_post_rooms', 'post_rooms',
            'offers', 'offer_campaigns', 'offer_allowances',
            'tickets', 'ticket_*', 'staff_tasks', 'staff_task_*',
        ],

        /*
         * Orders and invoices, without the people behind them.
         */
        'sales' => [
            'orders', 'transactions', 'transaction_has_*', 'order_has_*', 'upcoming_transactions', 'pre_orders',
            'invoices', 'invoice_transaction*', 'invoice_has_*', 'invoice_categories',
            'delivery_notes', 'delivery_note_*', 'partner_shipment*', 'partner_customs_invoice*', 'returns', 'return_*', 'unidentified_returns',
            'portfolios', 'platform_portfolio_logs', 'customer_sales_channels', 'download_portfolio_customer_sales_channel',
            'offer_has_customers', 'purged_orders', 'purges', 'checkout_abandonments', 'shopping_list_items', 'waiting_items',
            'retina_dashboard_basket_adds', 'favourites', 'back_in_stock_reminder*', 'segment_product_sales',
        ],

        /*
         * Who the customers are: names, addresses, emails, conversations.
         */
        'customers' => [
            'customers', 'customer_*', 'won_back_customer*', 'web_users', 'web_user_logins', 'web_user_requests', 'web_user_has_dispatched_emails',
            'addresses', 'model_has_addresses', 'model_has_fixed_addresses', 'email_addresses', 'prospects', 'prospect_has_dispatched_emails', 'appointment_types', 'appointment_type_user', 'appointment_type_dates', 'appointments', 'appointment_blocks',
            'product_has_exclusive_customers', 'product_last_seens', 'fulfilment_customers', 'ai_order_emails', 'subscriptions', 'subscription_events', 'preferred_shippings', 'tax_numbers',
        ],

        /*
         * What customers say about the products: chats, reviews, polls, delivery feedback.
         */
        'feedback' => [
            'chat_*', 'shopping_assistant_*', 'meta_chat_*', 'meta_channels', 'meta_message_templates', 'reviews', 'review_*', 'polls', 'poll_*',
            'feedbacks',
        ],

        'warehouse' => [
            'addresses', 'model_has_addresses', 'model_has_fixed_addresses',
            'locations', 'location_*', 'org_stock_movements*', 'org_stock_movement_batches', 'org_stock_histories*', 'org_stock_audit*',
            'organisation_stock_histor*', 'group_stock_histories', 'lost_and_found_stocks', 'debug_stock_updates', 'stock_value_findings',
            'pickings', 'picking_*', 'packings', 'packing_benches', 'picked_bay*', 'trolleys', 'sowings', 'shipments', 'model_has_shipments',
            'shippers', 'shipping_*', 'fulfilments', 'fulfilment_*', 'pallet*', 'stored_item*', 'spaces',
            'recurring_bill*', 'model_has_recurring_bills', 'rental_agreement*', 'batch_codes', 'serial_references', 'scanner_ips',
        ],

        'procurement' => [
            'suppliers', 'supplier_*', 'packing_spec_lines', 'historic_supplier_product*', 'org_suppliers', 'org_supplier_*',
            'agents', 'agent_*', 'org_agents', 'org_partners', 'partner_shopping_list_items',
            'purchase_order*', 'stock_deliver*', 'deposit_request*', 'competitor*',
            'org_stock_discontinue_suggestions', 'procurement_notes',
        ],

        /*
         * Accounts, buyers and administrators: the tables of not_procurement.
         */
        'purchase_invoices' => [
            'supplier_invoices', 'agent_invoices', 'agent_monthly_invoices', 'agent_payments', 'stock_delivery_service_invoice*',
        ],

        'production' => [
            'productions', 'job_orders', 'job_order_*', 'manufacture_*', 'raw_materials', 'raw_material_stats', 'recipe_step_raw_materials',
            'artisan_assignments', 'artisan_exclusions', 'production_material_request*', 'production_drop_points',
        ],

        'marketing' => [
            'mailshot*', 'outbox*', 'email_*', 'emails', 'dispatched_emails', 'ses_*', 'sender_emails', '*_has_dispatched_emails', '*_email_recipient*',
            'model_has_dispatched_emails', 'meta_tracking_events', 'whatsapp_*', 'traffic_source*', 'model_has_traffic_sources', 'seo_*', 'search_console_*', 'crux_records',
            'crawl*', 'google_ads_media_assets', 'google_tag_manager_*', 'websites', 'website_*', 'webpages', 'webpage_*', 'family_page_score*', 'static_websites', 'static_website_*', 'static_webpages', 'web_block*', 'web_layout_templates',
            'model_has_web_blocks', 'model_has_contents', 'hosted_videos', 'banners', 'slides', 'snapshots', 'redirects', 'external_links', 'announcement*',
            'competitor*', 'marketing_*', 'customer_interests', 'customer_web_activities', 'customer_product_suggestions', 'ip_geolocations', 'search_logs', 'social_media_*',
        ],

        'finance' => [
            'payments', 'model_has_payments', 'payment_*', 'checkout_financial_actions', 'org_payment_service_provider*', 'credit_transactions', 'top_ups', 'top_up_*',
            'order_payment_api_points', 'adjustments', 'intrastat_*', '*_accounting_stats', 'invoice_transaction_date_repairs',
            'invoice_e_invoice_transmissions', 'cost_of_goods_months', 'cross_dispatch_charges', 'cross_dispatch_credits',
            'courier_invoices', 'courier_invoice_lines',
        ],

        'hr' => [
            'employees', 'employee_*', 'clockings', 'clocking_machine*', 'timesheets', 'time_trackers', 'attendance_adjustments',
            'leaves', 'leave_*', 'holiday*', 'overtime_*', 'work_schedule*', 'job_information', 'guests', 'qr_scan_logs',
            'restricted_*', 'guest_*', '*_human_resources_stats', 'calendar_events', 'calendar_event_user',
        ],

        /*
         * Engineers only: logs, users, permissions, infrastructure.
         */
        'engineering' => [
            'users', 'user_*', 'admins', 'roles', 'role_*', 'permissions', 'model_has_permissions', 'model_has_roles', 'job_position_role',
            'audits', 'failed_jobs', 'job_exceptions', 'job_statistics', 'queue_statistics', 'queries', 'query_has_models', 'scheduled_task_logs',
            'deployments', 'app_deployments', 'ci_runs', 'ci_metric_snapshots', 'committers', 'servers', 'server_metric*', 'disaster_recovery_rehearsals', 'debug_webhooks', 'payment_gateway_logs', 'print_station*',
            'fetch*', 'uploads', 'upload_records', 'mcp_*', 'ai_usages', 'notifications', 'retina_api_requests', 'aiku_*',
            'staff_conversations', 'staff_conversation_participants', 'staff_conversation_events', 'staff_app_devices', 'staff_team_referendums', 'staff_team_referendum_options', 'staff_calls', 'staff_call_participants', 'staff_call_invites', 'staff_meetings', 'staff_help_grants', 'verba_questions', 'verba_agents', 'staff_alerts', 'e_invoice_api_calls', 'mobile_offline_*',
            'model_has_attachments', 'external_subscriber_*', 'web_vital_samples', 'rail_usage', 'ui_usage', 'ui_usage_hours', 'appearance_usage', 'aura_button_usage', 'verba_join_usage', 'restricted_country_region_logs', 'subscription_events',
        ],
    ],

    /*
     * Job position codes => tiers. `base` is implied for every MCP SQL user. Engineering comes
     * with the group engineer and QA positions.
     */
    'positions' => [
        'group-admin'    => ['sales', 'customers', 'feedback', 'warehouse', 'procurement', 'production', 'marketing', 'finance', 'hr', 'purchase_invoices'],
        'sys-admin'      => ['sales', 'customers', 'feedback', 'warehouse', 'procurement', 'production', 'marketing', 'finance', 'hr', 'purchase_invoices'],
        'gp-hd'          => ['sales', 'customers', 'feedback', 'warehouse', 'procurement', 'production', 'marketing', 'finance', 'hr', 'engineering'],
        'gp-hd-m'        => ['sales', 'customers', 'feedback', 'warehouse', 'procurement', 'production', 'marketing', 'finance', 'hr', 'engineering'],
        'gp-qa'          => ['sales', 'customers', 'feedback', 'warehouse', 'procurement', 'finance', 'marketing', 'engineering'],
        'gp-mas'         => ['sales', 'marketing', 'customers', 'feedback', 'production'],
        'gp-wm'          => ['sales', 'marketing', 'customers', 'feedback', 'production'],
        'gp-md'          => ['sales', 'marketing', 'customers', 'feedback', 'production'],
        'gp-vw'          => ['sales', 'marketing', 'customers', 'feedback', 'production'],
        'gp-sc'          => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback', 'purchase_invoices'],
        'gp-sc-w'        => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback'],
        'gp-g'           => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback'],
        'gp-clk'         => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback'],
        'gp-cpl-m'       => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback'],
        'gp-cpl-s'       => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback'],
        'gp-cpl-w'       => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback'],
        'org-admin'      => ['sales', 'customers', 'warehouse', 'procurement', 'production', 'marketing', 'finance', 'feedback', 'hr', 'purchase_invoices'],
        'shop-admin'     => ['sales', 'customers', 'marketing', 'feedback'],
        'acc-m'          => ['finance', 'sales', 'customers', 'feedback', 'hr', 'procurement', 'production', 'warehouse', 'payroll', 'marketing', 'purchase_invoices'],
        'acc-c'          => ['finance', 'sales', 'customers', 'feedback', 'hr', 'procurement', 'production', 'warehouse', 'payroll', 'marketing', 'purchase_invoices'],
        'acc-o'          => ['finance', 'sales', 'customers', 'feedback', 'hr', 'procurement', 'production', 'warehouse', 'payroll', 'marketing', 'purchase_invoices'],
        'acc-v'          => ['finance', 'sales', 'customers', 'feedback', 'hr', 'procurement', 'production', 'warehouse', 'payroll', 'marketing', 'purchase_invoices'],
        'buy'            => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback', 'purchase_invoices'],
        'buy-v'          => ['procurement', 'warehouse', 'sales', 'customers', 'marketing', 'production', 'feedback'],
        'agt-m'          => ['procurement', 'warehouse', 'sales', 'feedback'],
        'agt-c'          => ['procurement', 'warehouse', 'sales', 'feedback'],
        'cus-m'          => ['sales', 'customers', 'warehouse', 'procurement', 'finance', 'marketing', 'feedback'],
        'cus-c'          => ['sales', 'customers', 'warehouse', 'procurement', 'finance', 'marketing', 'feedback'],
        'cus-call'       => ['sales', 'customers', 'warehouse', 'procurement', 'finance', 'marketing', 'feedback'],
        'cus-v'          => ['sales'],
        'shk-m'          => ['sales', 'marketing', 'customers', 'feedback', 'production'],
        'shk-c'          => ['sales', 'marketing', 'customers', 'feedback', 'production'],
        'mrk-m'          => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'mrk-c'          => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'ppc-shop'       => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'ppc-m'          => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'ppc-c'          => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'seo-m'          => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'seo-c'          => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'social-m'       => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'social-c'       => ['sales', 'customers', 'marketing', 'production', 'feedback'],
        'dist-m'         => ['sales', 'warehouse', 'production'],
        'dist-v'         => ['warehouse', 'sales', 'production'],
        'dist-excp-pick' => ['warehouse', 'sales', 'production'],
        'dist-pik'       => ['warehouse', 'sales', 'production'],
        'dist-pak'       => ['warehouse', 'sales', 'production'],
        'wah-m'          => ['warehouse', 'procurement', 'sales', 'production'],
        'wah-sc'         => ['warehouse', 'sales', 'production'],
        'wah-v'          => ['warehouse', 'sales', 'production'],
        'gi-m'           => ['warehouse', 'procurement', 'sales', 'production'],
        'gi-c'           => ['warehouse', 'sales', 'production'],
        'gi-v'           => ['warehouse', 'sales', 'production'],
        'ful-m'          => ['sales', 'customers', 'warehouse', 'feedback'],
        'ful-c'          => ['sales', 'customers', 'feedback'],
        'ful-wc'         => ['warehouse', 'sales', 'production'],
        'ful-v'          => ['warehouse', 'sales', 'production'],
        'prod-m'         => ['production', 'sales', 'procurement', 'warehouse', 'marketing', 'feedback', 'payroll'],
        'prod-d'         => ['production', 'sales', 'procurement', 'warehouse', 'marketing', 'feedback'],
        'prod-c'         => ['production', 'sales', 'procurement', 'warehouse', 'marketing', 'feedback'],
        'prod-p'         => ['production', 'sales', 'procurement', 'warehouse', 'marketing', 'feedback'],
        'prod-v'         => ['production', 'sales', 'procurement', 'warehouse', 'marketing', 'feedback'],
        'hr-m'           => ['hr', 'feedback', 'payroll', 'hr_records', 'production'],
        'hr-c'           => ['hr', 'feedback', 'payroll', 'hr_records', 'production'],
        'hr-v'           => ['hr', 'feedback', 'payroll', 'hr_records', 'production'],
    ],
];
