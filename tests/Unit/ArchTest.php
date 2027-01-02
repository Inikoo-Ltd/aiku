<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 24 Apr 2023 19:36:03 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

test('feature test files that write to the database restore it first, so they never inherit rows from the file that ran before them in the same worker', function () {
    $writesToDatabase = '/factory\(|(?<!Request)::create\(|createShop|createGroup|createOrganisation|->save\(|::make\(\)->action/';

    $missing = collect(\Illuminate\Support\Facades\File::allFiles(base_path('tests/Feature')))
        ->filter(fn ($file) => str_ends_with($file->getFilename(), 'Test.php'))
        ->filter(fn ($file) => preg_match($writesToDatabase, $file->getContents()) && !preg_match('/loadDB(WithShop|WithWebsite)?\(\)/', $file->getContents()))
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
    [App\Models\Dispatching\TintaComputer::class, ['pairing_code_hash', 'token_hash']],
    [App\Models\Dispatching\TintaJob::class, ['pdf_base64']],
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

function appImportsWithoutAFileOfThatExactName(string $source, array $filePaths): array
{
    preg_match_all('/^\s*use\s+\\\\?(App\\\\[^;]+);/m', $source, $statements);

    $missing = [];
    foreach ($statements[1] as $statement) {
        [$prefix, $names] = preg_match('/^(.*)\{(.*)\}$/s', $statement, $group) ? [$group[1], $group[2]] : ['', $statement];

        foreach (array_filter(array_map('trim', explode(',', $names))) as $name) {
            if (preg_match('/^(function|const)\s/', $name)) {
                continue;
            }

            $class = $prefix.preg_split('/\s+as\s+/i', $name)[0];
            if (!isset($filePaths['app/'.str_replace('\\', '/', substr($class, strlen('App\\'))).'.php'])) {
                $missing[] = $class;
            }
        }
    }

    return $missing;
}

test('every imported app class has a file with exactly that name, letter case included, because production runs on Linux', function () {
    $filePaths = [];
    foreach (['app', 'routes'] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($folder), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $filePaths[substr($file->getPathname(), strlen(base_path('/')))] = true;
            }
        }
    }

    $wrongImports = [];
    foreach (array_keys($filePaths) as $filePath) {
        foreach (appImportsWithoutAFileOfThatExactName(file_get_contents(base_path($filePath)), $filePaths) as $class) {
            $wrongImports[] = "$filePath imports $class";
        }
    }

    expect($filePaths)->toHaveKey('app/Models/Billables/ShippingZone.php')
        ->and($wrongImports)->toBe([]);
});

test('an import with the wrong letter case or without a file is found in every form of use statement', function (string $source, array $expected) {
    $filePaths = [
        'app/Models/Billables/ShippingZone.php' => true,
        'app/Models/Billables/Charge.php'       => true,
    ];

    expect(appImportsWithoutAFileOfThatExactName("<?php\n\n$source\n", $filePaths))->toBe($expected);
})->with([
    'right name'         => ['use App\Models\Billables\ShippingZone;', []],
    'wrong letter case'  => ['use App\Models\Billables\shippingZone;', ['App\Models\Billables\shippingZone']],
    'wrong folder case'  => ['use App\Models\billables\ShippingZone;', ['App\Models\billables\ShippingZone']],
    'no such file'       => ['use App\Models\Billables\Gone;', ['App\Models\Billables\Gone']],
    'alias'              => ['use App\Models\Billables\ShippingZone as Zone;', []],
    'alias, wrong case'  => ['use App\Models\Billables\shippingZone as ShippingZone;', ['App\Models\Billables\shippingZone']],
    'group'              => ["use App\\Models\\Billables\\{\n    Charge,\n    shippingZone as Zone,\n};", ['App\Models\Billables\shippingZone']],
    'function and const' => ["use function App\\Models\\helper;\nuse const App\\Models\\LIMIT;\nuse App\\Models\\{function helper, const LIMIT};", []],
]);

test('a live message that cannot be sent never fails the request or job that sent it, except where the caller deals with that failure itself (INI-820)', function () {
    $callerDealsWithTheFailure = [
        App\Events\AppVersionWebsocketEvent::class => 'sending it is all deploy:refresh_vue does, and the deployment says so when it could not be sent',
    ];

    $notRescued = [];
    foreach (Illuminate\Support\Facades\File::allFiles(app_path()) as $file) {
        if (!str_contains($file->getContents(), 'ShouldBroadcastNow')) {
            continue;
        }

        $class = 'App\\'.str_replace('/', '\\', substr($file->getRelativePathname(), 0, -strlen('.php')));
        if (is_subclass_of($class, Illuminate\Contracts\Broadcasting\ShouldBroadcastNow::class) && !is_subclass_of($class, Illuminate\Contracts\Broadcasting\ShouldRescue::class)) {
            $notRescued[] = $class;
        }
    }

    expect($notRescued)->toEqualCanonicalizing(array_keys($callerDealsWithTheFailure));
});
