<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 19 Jul 2023 12:02:40 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

use App\Providers\GDriveServiceProvider;
use App\Providers\NumberMacroServiceProvider;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application. This value is used when the
    | framework needs to place the application's name in a notification or
    | any other location as required by the application or its packages.
    |
    */

    'name' => env('APP_NAME', 'aiku'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool)env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | your application so that it is used when running Artisan tasks.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. We have gone
    | ahead and set this to a sensible default for you out of the box.
    |
    */

    'timezone' => 'UTC',

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by the translation service provider. You are free to set this value
    | to any of the locales which will be supported by the application.
    |
    */

    'locale' => 'en',

    /*
    |--------------------------------------------------------------------------
    | Application Fallback Locale
    |--------------------------------------------------------------------------
    |
    | The fallback locale determines the locale to use when the current one
    | is not available. You may change the value to correspond to any of
    | the language folders that are provided through your application.
    |
    */

    'fallback_locale' => 'en',

    /*
    |--------------------------------------------------------------------------
    | Faker Locale
    |--------------------------------------------------------------------------
    |
    | This locale will be used by the Faker PHP library when generating fake
    | data for your database seeds. For example, this will be used to get
    | localized telephone numbers, street address information and more.
    |
    */

    'faker_locale' => 'en_GB',

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is used by the Illuminate encrypted service and should be set
    | to a random, 32-character string, otherwise these encrypted strings
    | will not be safe. Please do this before deploying an application!
    |
    */

    'key' => env('APP_KEY'),

    'cipher' => 'AES-256-CBC',

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => 'file',
        // 'store'  => 'redis',
    ],

    /*
    |--------------------------------------------------------------------------
    | Autoloaded Service Providers
    |--------------------------------------------------------------------------
    |
    | The service providers listed here will be automatically loaded on the
    | request to your application. Feel free to add your own services to
    | this array to grant expanded functionality to your applications.
    |
    */


    'providers' => ServiceProvider::defaultProviders()->merge([
        App\Providers\AppServiceProvider::class,
        App\Providers\AuthServiceProvider::class,
        App\Providers\BroadcastServiceProvider::class,
        App\Providers\EventServiceProvider::class,
        App\Providers\HorizonServiceProvider::class,
        App\Providers\RouteServiceProvider::class,
        App\Providers\MacroServiceProvider::class,
        GDriveServiceProvider::class,
        NumberMacroServiceProvider::class,

    ])->toArray(),

    /*
    'providers' => [



        Illuminate\Auth\AuthServiceProvider::class,
        Illuminate\Broadcasting\BroadcastServiceProvider::class,
        Illuminate\Bus\BusServiceProvider::class,
        Illuminate\Cache\CacheServiceProvider::class,
        Illuminate\Foundation\Providers\ConsoleSupportServiceProvider::class,
        Illuminate\Cookie\CookieServiceProvider::class,
        Illuminate\Database\DatabaseServiceProvider::class,
        Illuminate\Encryption\EncryptionServiceProvider::class,
        Illuminate\Filesystem\FilesystemServiceProvider::class,
        Illuminate\Foundation\Providers\FoundationServiceProvider::class,
        Illuminate\Hashing\HashServiceProvider::class,
        Illuminate\Comms\MailServiceProvider::class,
        Illuminate\Notifications\NotificationServiceProvider::class,
        Illuminate\Pagination\PaginationServiceProvider::class,
        Illuminate\Pipeline\PipelineServiceProvider::class,
        Illuminate\Queue\QueueServiceProvider::class,
        Illuminate\Redis\RedisServiceProvider::class,
        Illuminate\Auth\Passwords\PasswordResetServiceProvider::class,
        Illuminate\Session\SessionServiceProvider::class,
        Illuminate\Translation\TranslationServiceProvider::class,
        Illuminate\Validation\ValidationServiceProvider::class,
        Illuminate\View\ViewServiceProvider::class,


        App\Providers\AppServiceProvider::class,
        App\Providers\AuthServiceProvider::class,
        App\Providers\BroadcastServiceProvider::class,
        App\Providers\EventServiceProvider::class,
        App\Providers\HorizonServiceProvider::class,
        App\Providers\RouteServiceProvider::class,
        App\Providers\MacroServiceProvider::class,


    ],
*/
    /*
    |--------------------------------------------------------------------------
    | Class Aliases
    |--------------------------------------------------------------------------
    |
    | This array of class aliases will be registered when this application
    | is started. However, feel free to register as many as you wish as
    | the aliases are "lazy" loaded, so they don't hinder performance.
    |
    */

    'aliases' => Facade::defaultAliases()->merge([
        // 'ExampleClass' => App\Example\ExampleClass::class,
    ])->toArray(),

    'server_name' => env('SERVER_NAME'),
    'outgoing_ips' => env('OUTGOING_IPS', '65.109.156.60, 65.109.156.59, 2a01:4f9:3080:1324::2, 2a01:4f9:3080:1325::2, 65.109.156.41, 157.180.99.45'),

    'aurora_image_path' => env('AURORA_IMAGE_PATH'),

    'aurora' => [
        'domain'   => env('AURORA_DOMAIN', 'aurora.systems'),
        'unsubscribe_keys' => [
            1 => env('AURORA_UNSUBSCRIBE_KEY_1'),
            2 => env('AURORA_UNSUBSCRIBE_KEY_2'),
            3 => env('AURORA_UNSUBSCRIBE_KEY_3'),
            4 => env('AURORA_UNSUBSCRIBE_KEY_4'),
        ]
    ],

    'domain'                => env('APP_DOMAIN'),
    'cloudflare_api_token'  => env('CLOUDFLARE_API_TOKEN'),
    'cloudflare_api_url'    => env('CLOUDFLARE_API_URL'),
    'cloudflare_account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
    'local'                 => [
        'retina_fulfilment_domain'   => env('LOCAL_FULFILMENT_RETINA_DOMAIN'),
        'retina_dropshipping_domain' => env('LOCAL_DROPSHIPPING_RETINA_DOMAIN'),
        'retina_b2b_domain'          => env('LOCAL_B2B_RETINA_DOMAIN'),
        'ngrok_ds_domain'            => env('LOCAL_DS_NGROK_DOMAIN'),
    ],

    'analytics' => [
        'cloudflare' => [
            'api_token' => env('CLOUDFLARE_ANALYTICS_API_TOKEN'),
        ],
        'google'     => [
            'client_oauth_secret' => env('GOOGLE_OAUTH_CLIENT_SECRET'),
            'crux_api_key'        => env('GOOGLE_CRUX_API_KEY'),
        ],
    ],

    'currency_exchange' => [
        'pivot'     => env('EXCHANGE_PIVOT_CURRENCY', 'GBP'),
        'providers' => [
            'currency_beacon' => env('CURRENCY_EXCHANGE_CURRENCY_BEACON_API_KEYS')
        ]
    ],

    'with_user_legacy_passwords'     => env('WITH_USER_LEGACY_PASSWORDS', false),
    'with_web_user_legacy_passwords' => env('WITH_WEB_USER_LEGACY_PASSWORDS', false),

    'dice_bear'         => [
        'mock' => env('DICE_BEAR_MOCK', false),
        'url'  => env('DICE_BEAR_API_URL', 'https://api.dicebear.com/9.x'),
    ],
    'log_user_requests' => env('LOG_USER_REQUESTS', false),

    'default_outbox_builder'              => env('DEFAULT_OUTBOX_BUILDER', 'beefree'),
    'send_email_in_non_production_env'    => env('SEND_EMAIL_IN_NON_PRODUCTION_ENV', false),
    'email_address_in_non_production_env' => env('EMAIL_ADDRESS_IN_NON_PRODUCTION_ENV', 'dev@aiku.io'),
    'test_email_to_address'               => env('TEST_EMAIL_TO_ADDRESS'),
    'send_password_reset_to_recipient_in_non_production_env' => env('SEND_PASSWORD_RESET_TO_RECIPIENT_IN_NON_PRODUCTION_ENV', false),
    'unpaid_invoices_unknown_before'      => env('UNPAID_INVOICES_UNKNOWN_BEFORE'),
    'payment_settlement_tolerance'        => env('PAYMENT_SETTLEMENT_TOLERANCE', 0.05),

    'help_portal_url' => env('JIRA_HELP_PORTAL'),

    'sandbox' => [
        'translate' => env('TRANSLATE_ON_LOCAL', false),

        'shipper_itd_token'            => env('ITD_TOKEN'),
        'shipper_apc_token'            => env('APC_TOKEN'),
        'shipper_dpd_gb_token'         => env('DPD_GB_TOKEN'),
        'shipper_royal_mail_token'     => env('ROYAL_MAIL_TOKEN'),
        'shipper_gls_sk_token'         => env('GLS_SK_TOKEN'),
        'shipper_gls_es_token'         => env('GLS_ES_TOKEN'),
        'shipper_packeta_access_token' => env('PACKETA_ACCESS_TOKEN'),
        'shipper_vigo_token'           => env('VIGO_TOKEN'),
        'shipper_dx_token'             => env('DX_TOKEN'),

        'shipper_ctt_token' => json_decode(env('CTT_TOKEN', '{}'), true),

        'local_share_url' => env('SANDBOX_SHARE_URL'),
        'local_webhooks_url' => env('SANDBOX_LOCAL_WEBHOOKS_URL'),
        'checkout_com'    => [
            'public_key'      => env('CHECKOUT_COM_PUBLIC_KEY'),
            'secret_key'      => env('CHECKOUT_COM_SECRET_KEY'),
            'payment_channel' => env('CHECKOUT_COM_PAYMENT_CHANNEL'),
            'webhook_key'     => env('LOCAL_CHECKOUT_COM_WEBHOOK_KEY'),
            'webhook_signature_key' => env('LOCAL_CHECKOUT_COM_WEBHOOK_SIGNATURE_KEY'),
        ],
    ],
    'mobile_app_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('MOBILE_APP_KEYS', ''))))),
    'mobile_two_factor' => (bool) env('MOBILE_TWO_FACTOR', true),
    'mobile_versions' => [
        'android' => [
            'minimum_version_code' => env('MOBILE_ANDROID_MIN_VERSION_CODE', 1),
            'latest_version_code'  => env('MOBILE_ANDROID_LATEST_VERSION_CODE', 1),
            'latest_version_name'  => env('MOBILE_ANDROID_LATEST_VERSION_NAME', '0.1.0'),
            'update_url'           => env('MOBILE_ANDROID_UPDATE_URL'),
            'apps'                 => array_map(fn (string $app) => [
                'minimum_version_code' => env('MOBILE_ANDROID_'.$app.'_MIN_VERSION_CODE'),
                'latest_version_code'  => env('MOBILE_ANDROID_'.$app.'_LATEST_VERSION_CODE'),
                'latest_version_name'  => env('MOBILE_ANDROID_'.$app.'_LATEST_VERSION_NAME'),
                'update_url'           => env('MOBILE_ANDROID_'.$app.'_UPDATE_URL'),
            ], ['pika' => 'PIKA', 'hiru' => 'HIRU', 'verba' => 'VERBA']),
        ],
        'ios'     => [
            'minimum_version_code' => env('MOBILE_IOS_MIN_VERSION_CODE', 1),
            'latest_version_code'  => env('MOBILE_IOS_LATEST_VERSION_CODE', 1),
            'latest_version_name'  => env('MOBILE_IOS_LATEST_VERSION_NAME', '0.1.0'),
            'update_url'           => env('MOBILE_IOS_UPDATE_URL'),
            'apps'                 => array_map(fn (string $app) => [
                'minimum_version_code' => env('MOBILE_IOS_'.$app.'_MIN_VERSION_CODE'),
                'latest_version_code'  => env('MOBILE_IOS_'.$app.'_LATEST_VERSION_CODE'),
                'latest_version_name'  => env('MOBILE_IOS_'.$app.'_LATEST_VERSION_NAME'),
                'update_url'           => env('MOBILE_IOS_'.$app.'_UPDATE_URL'),
            ], ['pika' => 'PIKA', 'hiru' => 'HIRU', 'verba' => 'VERBA']),
        ],
    ],

    'verba_desktop' => [
        'minimum_version' => env('VERBA_DESKTOP_MIN_VERSION', '0.1.0'),
    ],

    'master'  => env('MASTER_SERVER', true),
    'slave'   => env('SLAVE_SERVER', true),
    'devops_token' => env('DEVOPS_TOKEN')

];
