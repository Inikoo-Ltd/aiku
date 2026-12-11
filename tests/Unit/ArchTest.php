<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 24 Apr 2023 19:36:03 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

//test('globals')
//    ->expect(['dd', 'dump'])
//    ->not->toBeUsedIn([
//
//        'App\Actions',
//        'App\Adapter',
//        'App\Concerns',
//        'App\Console',
//        'App\Enums',
//        'App\Events',
//        'App\Exceptions',
//        'App\Exports',
//        'App\Helpers',
//        'App\Http',
//        'App\Imports',
//        'App\InertiaTable',
//        'App\Models',
//        'App\Notifications',
//        'App\Rules',
//        'App\Services',
//        'App\Stubs',
//    ]);

test('feature test files that write to the database restore it first, so they never inherit rows from the file that ran before them in the same worker', function () {
    $writesToDatabase = '/factory\(|(?<!Request)::create\(|createShop|createGroup|createOrganisation|->save\(|::make\(\)->action/';

    $missing = collect(\Illuminate\Support\Facades\File::allFiles(base_path('tests/Feature')))
        ->filter(fn ($file) => str_ends_with($file->getFilename(), 'Test.php'))
        ->filter(fn ($file) => preg_match($writesToDatabase, $file->getContents()) && !str_contains($file->getContents(), 'loadDB()'))
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

test('columns that hold credentials are left out when a record is serialised', function (string $model, array $columns) {
    expect(array_values(array_diff($columns, (new $model())->getHidden())))->toBe([]);
})->with([
    [App\Models\SysAdmin\Group::class, ['settings']],
    [App\Models\SysAdmin\Organisation::class, ['settings']],
    [App\Models\Catalogue\Shop::class, ['settings']],
    [App\Models\Web\Website::class, ['settings', 'cloudflare_token']],
    [App\Models\Dispatching\Shipper::class, ['settings']],
    [App\Models\Dispatching\ShipperAccount::class, ['credentials']],
    [App\Models\Accounting\PaymentAccount::class, ['data']],
    [App\Models\Accounting\MitSavedCard::class, ['token']],
    [App\Models\Dropshipping\TiktokUser::class, ['access_token', 'refresh_token']],
    [App\Models\Dropshipping\AllegroUser::class, ['access_token', 'refresh_token']],
    [App\Models\Dropshipping\WixUser::class, ['access_token']],
    [App\Models\Dropshipping\WooCommerceUser::class, ['consumer_key', 'consumer_secret', 'settings']],
    [App\Models\Dropshipping\MagentoUser::class, ['password', 'settings']],
    [App\Models\Dropshipping\EbayUser::class, ['settings']],
    [App\Models\Dropshipping\AmazonUser::class, ['settings']],
    [App\Models\Dropshipping\ShopifyUser::class, ['password', 'shopify_offline_refresh_token']],
    [App\Models\CRM\WebUser::class, ['password', 'data']],
    [App\Models\SysAdmin\User::class, ['password', 'google2fa_secret', 'legacy_password', 'password_history']],
    [App\Models\Fulfilment\FulfilmentCustomer::class, ['click_and_drop_api_key', 'webhook_access_key']],
    [App\Models\HumanResources\ClockingMachine::class, ['kiosk_token']],
    [App\Models\SysAdmin\UserPushSubscription::class, ['auth_token']],
]);
