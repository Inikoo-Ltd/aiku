<?php

/*
 * Fills the database named by DB_DATABASE with what loadDBWithShop() hands to a test file, and writes the list of project
 * files that were loaded to do it. Run by shopDatabaseTemplate() with APP_RUNNING_IN_CONSOLE=false, because the console
 * boot loads every class of app/Actions and the list would then hold them all.
 */

use App\Actions\Catalogue\Shop\Seeders\SeedShopOutboxes;
use App\Actions\Fulfilment\Fulfilment\SeedFulfilmentOutboxes;
use App\Actions\SysAdmin\Organisation\Seeders\SeedOrganisationOutboxes;
use App\Actions\Web\Website\SeedWebsiteOutboxes;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Models\Catalogue\Shop;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Facades\Actions;

$root = dirname(__DIR__, 2);
chdir($root);

require $root.'/vendor/autoload.php';
require __DIR__.'/BaseFixtureHelpers.php';

$app = require $root.'/bootstrap/app.php';
$app->instance('request', Request::create('http://localhost'));
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('testing') || !str_ends_with(DB::connection()->getDatabaseName(), '_building')) {
    fwrite(STDERR, 'Refusing to run on '.DB::connection()->getDatabaseName());
    exit(1);
}

/* From here on it is the console, as in the tests, which decides for instance what is audited. */
(new ReflectionProperty($app, 'isRunningInConsole'))->setValue($app, true);
foreach ([SeedShopOutboxes::class, SeedFulfilmentOutboxes::class, SeedOrganisationOutboxes::class, SeedWebsiteOutboxes::class] as $commandOfSeedEmailTemplates) {
    Actions::registerCommandsForAction($commandOfSeedEmailTemplates);
}
File::deleteDirectory(storage_path('media_test/shoptemplate'));

seedFaker('shop template');
$organisation = createOrganisation();
createAdminGuest($organisation->group);
StoreShop::run($organisation, Shop::factory()->definition());

$files = array_filter(
    array_map(fn (string $file): string => str_replace($root.'/', '', $file), get_included_files()),
    fn (string $file): bool => preg_match('#^(app|config|database|tests)/#', $file) === 1
);
sort($files);
file_put_contents($argv[1], json_encode($files));
