<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain'   => env('MAILGUN_DOMAIN'),
        'secret'   => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme'   => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key'               => env('AWS_ACCESS_KEY_ID'),
        'secret'            => env('AWS_SECRET_ACCESS_KEY'),
        'region'            => env('AWS_DEFAULT_REGION', 'eu-west-1'),
        'configuration_set' => env('AWS_CONFIGURATION_SET'),

        /* Average billed cost per thousand messages in USD, SNS event notifications included.
           Used to estimate what a mailshot cost. */
        'cost_per_thousand_usd' => env('SES_COST_PER_THOUSAND_USD', 0.1023),
    ],

    'tiktok'    => [
        'url'           => env('TIKTOK_BUSINESS_URL', 'https://business-api.tiktok.com'),
        'base_url'      => env('TIKTOK_BASE_URL', 'https://open-api.tiktokglobalshop.com'),
        'auth_url'      => env('TIKTOK_AUTH_URL', 'https://auth.tiktok-shops.com'),
        'redirect_uri'  => env('TIKTOK_REDIRECT_URI', '/dropshipping/tiktok/callback'),
        'client_id'     => env('TIKTOK_CLIENT_ID'),
        'client_secret' => env('TIKTOK_CLIENT_SECRET'),
        'scopes'        => env('TIKTOK_SCOPES', 'catalog:read,catalog:write,user.info.basic')
    ],
    'allegro'   => [
        'base_url'      => env('ALLEGRO_BASE_URL'),
        'auth_url'      => env('ALLEGRO_AUTH_URL'),
        'client_id'     => env('ALLEGRO_CLIENT_ID'),
        'client_secret' => env('ALLEGRO_CLIENT_SECRET')
    ],
    'wix'       => [
        'api_url'     => env('WIX_API_URL', 'https://www.wixapis.com'),
        'install_url' => env('WIX_INSTALL_URL', 'https://www.wix.com/app-installer'),
        'app_id'      => env('WIX_APP_ID'),
        'app_secret'  => env('WIX_APP_SECRET'),
        'public_key'  => str_replace('\\n', "\n", (string) env('WIX_PUBLIC_KEY')) ?: null,
    ],
    'ebay'      => [
        'client_id'       => env('EBAY_CLIENT_ID'),
        'client_secret'   => env('EBAY_CLIENT_SECRET'),
        'sandbox'         => env('APP_ENV') === 'production' ? env('EBAY_SANDBOX', true) : true,
        'redirect_uri'    => env('EBAY_REDIRECT_URI'),
        'redirect_uri_es' => env('EBAY_REDIRECT_URI_ES'),
    ],
    'amazon'    => [
        'client_id'     => env('AMAZON_CLIENT_ID'),
        'app_id'        => env('AMAZON_APP_ID'),
        'client_secret' => env('AMAZON_CLIENT_SECRET'),
        'region'        => env('AMAZON_REGION', 'na'),
        'sandbox'       => env('APP_ENV') === 'production' ? env('AMAZON_SANDBOX', true) : true
    ],
    'apple_pay' => [
        'verification_string' => env('APPLE_PAY_VERIFICATION_STRING'),
    ],
    'google'    => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],
    'google_ads' => [
        'developer_token' => env('GOOGLE_ADS_DEVELOPER_TOKEN'),
        'client_id'       => env('GOOGLE_CLIENT_ID'),
        'client_secret'   => env('GOOGLE_CLIENT_SECRET'),
    ],
    'gmail' => [
        'client_id'     => env('GMAIL_CLIENT_ID'),
        'client_secret' => env('GMAIL_CLIENT_SECRET'),
    ],
    'google_calendar' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri'  => env('GOOGLE_CALENDAR_REDIRECT_URI'),
    ],
    'meta_ads'  => [
        /* A Business Manager system user token, which does not expire and normally covers every ad
           account in the business. A shop may override it in settings.meta_ads.access_token when its
           account belongs to somebody else's business, e.g. an agency's. */
        'access_token' => env('META_ADS_ACCESS_TOKEN'),
        'api_version'  => env('META_ADS_API_VERSION', 'v21.0'),
    ],
    'webpush'   => [
        'subject'     => env('VAPID_SUBJECT', 'mailto:dev@aw-advantage.com'),
        'public_key'  => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],
    'fcm'       => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'project_id'  => env('FIREBASE_PROJECT_ID'),
    ],
    'slack'     => [
        'signing_secret'  => env('SLACK_SIGNING_SECRET'),
        'client_id'       => env('SLACK_CLIENT_ID'),
        'client_secret'   => env('SLACK_CLIENT_SECRET'),
        'team_id'         => env('SLACK_TEAM_ID'),
        'connect_redirect_path' => env('SLACK_CONNECT_REDIRECT_PATH', '/vx/slack-connect/callback'),
        'ticket_reaction' => env('SLACK_TICKET_REACTION', 'ticket'),
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel'              => env('SLACK_CHANNEL', '#general'),
            'tickets_channel'      => env('SLACK_TICKETS_CHANNEL'),
        ],
        'other_workspaces' => [
            [
                'team_id'        => env('SLACK_AWA_TEAM_ID'),
                'bot_token'      => env('SLACK_AWA_BOT_TOKEN'),
                'signing_secret' => env('SLACK_AWA_SIGNING_SECRET'),
                'client_id'      => env('SLACK_AWA_CLIENT_ID'),
                'client_secret'  => env('SLACK_AWA_CLIENT_SECRET'),
                'name_suffix'    => 'awa',
                'name'           => 'AW Advantage',
            ],
        ],
    ],
    // Atlassian Jira Service Desk (embedded widget)
    'jsd'       => [
        'widget_key' => env('JSD_WIDGET_KEY'),
    ],

    'geocoding' => [
        'provider' => env('GEOCODING_PROVIDER', 'nominatim'), // nominatim, google,
    ],

    'nominatim' => [
        'url'        => env('NOMINATIM_URL', 'https://nominatim.openstreetmap.org'),
        'user_agent' => env('NOMINATIM_USER_AGENT'),
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'dataforseo' => [
        'login'    => env('DATAFORSEO_LOGIN'),
        'password' => env('DATAFORSEO_PASSWORD'),
    ],

    'seo_api' => [
        'monthly_budget' => (float) env('SEO_API_MONTHLY_BUDGET', 250),
    ],

    'openai' => [
        'api_key' => env('CHATGPT_TRANSLATIONS_API_KEY')
    ],
    'openrouter' => [
        'api_key'        => env('OPENROUTER_API_KEY'),
        'decision_model' => env('OPENROUTER_DECISION_MODEL', '~typesafe/jev-latest'),
        'low_credit_alert' => (float) env('OPENROUTER_LOW_CREDIT_ALERT', 5),
        // Sent with every request to these models. DeepSeek V4.1 Flash thinks first by default: 40 seconds and five times the price for the same answer.
        'embedding_model' => env('OPENROUTER_EMBEDDING_MODEL', 'baai/bge-m3'),
        'model_options' => [
            'deepseek/deepseek-v4.1-flash' => ['reasoning' => ['enabled' => false], 'provider' => ['data_collection' => 'deny']],
        ],
    ],
    'competitor_intel' => [
        'extraction_model' => env('COMPETITOR_INTEL_EXTRACTION_MODEL', 'anthropic/claude-sonnet-5.5'),
        'briefing_model' => env('COMPETITOR_INTEL_BRIEFING_MODEL', 'anthropic/claude-opus-5.5'),
    ],
    'financna_sprava' => [
        'url'     => env('FINANCNA_SPRAVA_URL', 'https://iz.opendata.financnasprava.sk/api'),
        'api_key' => env('FINANCNA_SPRAVA_API_KEY'),
    ],
    'softip' => [
        'url'             => env('SOFTIP_URL'),
        'api_key'         => env('SOFTIP_API_KEY'),
        'organization_id' => env('SOFTIP_ORGANIZATION_ID'),
    ],
    'verba_assistant' => [
        'model'              => env('VERBA_ASSISTANT_MODEL', 'anthropic/claude-opus-5.5'),
        'max_model_calls'    => 5,
        'timeout'            => 25,
        'daily_limit_person' => 1,
        'daily_limit_total'  => 10,
        'routine'            => [
            'username' => env('VERBA_ROUTINE_USERNAME'),
            'id'       => env('VERBA_ROUTINE_ID'),
            'token'    => env('VERBA_ROUTINE_TOKEN'),
        ],
    ],
    'shopping_assistant' => [
        'model'           => env('SHOPPING_ASSISTANT_MODEL', 'anthropic/claude-opus-5.5'),
        'follow_up_model' => env('SHOPPING_ASSISTANT_FOLLOW_UP_MODEL'),
        'premium_model'   => env('SHOPPING_ASSISTANT_PREMIUM_MODEL', 'anthropic/claude-fable-5.2'),
        'light_model'     => env('SHOPPING_ASSISTANT_LIGHT_MODEL', 'anthropic/claude-haiku-5.5'),
        'plain_search'    => env('SHOPPING_ASSISTANT_PLAIN_SEARCH', true),
        'premium_customer_sales'        => 10000,
        'premium_member_customer_sales' => 5000,
        'premium_min_words'             => 8,
        'routing_confidence'            => 0.8,
        'name'            => 'Merlin',
        'max_model_calls' => 5,
        'timeout'         => 90,
        'attribution_days' => 7,
        'monthly_budget'   => 30,
        'non_buyer_monthly_budget' => 1,
        'heavy_customer_share'     => 0.2,
        'sales_lead_threshold_eur'  => 2000,
        'sales_lead_reminder_hours' => 4,
        'retention_months'          => 24,
        'challenges_model'          => env('SHOPPING_ASSISTANT_CHALLENGES_MODEL', 'anthropic/claude-haiku-5.5'),
    ],
    'product_development_artwork_check' => [
        'model' => env('PRODUCT_DEVELOPMENT_ARTWORK_CHECK_MODEL', 'anthropic/claude-opus-5.5'),
    ],
    'stock_delivery_documents' => [
        'readers' => explode(',', env('STOCK_DELIVERY_DOCUMENT_READERS', 'anthropic/claude-opus-5.5,openai/gpt-5.6-sol')),
    ],
    'pastpay' => [
        'demo_api_key' => env('PASTPAY_DEMO_API_KEY'),
        'base_url' => env('PASTPAY_BASE_URL'),
        'sandbox_url' => env('PASTPAY_SANDBOX_URL'),
    ],
    'max_mind' => [
        'enabled' => env('MAXMIND_ENABLED', false),
        'account_id' => env('MAXMIND_ACCOUNT_ID'),
        'license_key' => env('MAXMIND_LICENSE_KEY'),
    ],
    'discord' => [
        'webhook_url' => env('DISCORD_WEBHOOK_URL'),
        'bot_token'   => env('DISCORD_BOT_TOKEN'),
        'guild_id'    => env('DISCORD_GUILD_ID'),
    ],
    'server_alerts' => [
        'token' => env('SERVER_ALERTS_TOKEN'),
    ],
    'github' => [
        'token' => env('GITHUB_TOKEN'),
        'repo' => env('GITHUB_REPO', 'Inikoo-Ltd/aiku'),
        'webhook_secret' => env('GITHUB_WEBHOOK_SECRET'),
    ],
    'klipy' => [
        'key' => env('KLIPY_API_KEY'),
    ],
    'indexnow' => [
        'key' => env('INDEXNOW_KEY'),
    ],
    'timesfm' => [
        'url'   => env('TIMESFM_URL'),
        'token' => env('TIMESFM_TOKEN'),
    ],
    'livekit' => [
        'url'        => env('LIVEKIT_URL'),
        'api_key'    => env('LIVEKIT_API_KEY'),
        'api_secret' => env('LIVEKIT_API_SECRET'),
        'recording'  => (bool) env('LIVEKIT_RECORDING', false),
    ],

    'sentry_issues_url' => env('SENTRY_ISSUES_URL', 'https://inikoo-ltd.sentry.io/issues/'),

];
