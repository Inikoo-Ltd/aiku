<?php

use App\Models\Catalogue\Shop;
use Illuminate\Support\Facades\DB;

/**
 * Gives the test file its own fresh database, copied from a template that holds the restored dump. Copying takes about a
 * second and restoring the dump about ten, so the dump is restored only when it changed.
 */
function loadDB(): void
{
    $databaseName = useTestDatabase();
    copyTestDatabase(testDatabaseTemplate(...), $databaseName);
    shopFromTemplate(false);
    assertTestDumpHasAllMigrations($databaseName);
}

/**
 * loadDB() with a group, the acme organisation, its admin and one shop already in it, copied from a template too:
 * creating them takes over ten seconds. The first createShop() or createOwnShop() of the file gets that shop.
 */
function loadDBWithShop(): void
{
    $databaseName = useTestDatabase();
    copyTestDatabase(shopDatabaseTemplate(...), $databaseName);
    copyShopTemplateMedia();
    shopFromTemplate(true);
    assertTestDumpHasAllMigrations($databaseName);
}

/**
 * The template's shop, handed out once per loadDBWithShop(), or null when it was taken or the database has none.
 */
function shopFromTemplate(?bool $available = null): ?Shop
{
    static $isAvailable = false;

    if ($available !== null) {
        $isAvailable = $available;

        return null;
    }

    if (!$isAvailable) {
        return null;
    }
    $isAvailable = false;

    return Shop::orderBy('id')->first();
}

/**
 * How many fresh databases this process has been given: models remembered under another number belong to an older one.
 */
function testDatabaseCopies(bool $copied = false): int
{
    static $copies = 0;

    return $copied ? ++$copies : $copies;
}

function useTestDatabase(): string
{
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__.'/../../', '.env.testing');
    $dotenv->load();

    $databaseName = env('DB_DATABASE_TEST', 'aiku_test');
    if (env('TEST_TOKEN')) {
        $databaseName .= '_'.env('TEST_TOKEN');

        // The app boots and reads DB_DATABASE for its 'aiku'/'aiku_no_sticky'
        // connections after this runs, so the env var (not just the dump target)
        // must point at the token-suffixed database for TEST_TOKEN isolation to work.
        putenv("DB_DATABASE={$databaseName}");
        $_ENV['DB_DATABASE']    = $databaseName;
        $_SERVER['DB_DATABASE'] = $databaseName;
    }

    return $databaseName;
}

function testDatabaseServer(): PDO
{
    return new PDO(
        'pgsql:host='.env('DB_HOST').';port='.env('DB_PORT').';dbname=postgres',
        env('DB_USERNAME'),
        env('DB_PASSWORD')
    );
}

/**
 * Another run may replace the template, or a worker may reconnect to the old database, between two of these steps: try
 * again rather than failing the whole file.
 *
 * @param  Closure(): string  $template
 */
function copyTestDatabase(Closure $template, string $databaseName): void
{
    if (Illuminate\Support\Facades\Facade::getFacadeApplication()?->bound('db')) {
        config(['database.connections.aiku.database' => $databaseName]);
        config(['database.connections.aiku_no_sticky.database' => $databaseName]);
        DB::purge('aiku_no_sticky');
        DB::purge('aiku');
    }

    $server = testDatabaseServer();

    for ($attempt = 1; ; $attempt++) {
        try {
            $templateName = $template();
            $server->exec("drop database if exists \"$databaseName\" with (force)");
            $server->exec("create database \"$databaseName\" template \"$templateName\"");
            testDatabaseCopies(true);

            return;
        } catch (PDOException $exception) {
            if ($attempt === 5) {
                throw $exception;
            }
            sleep(1);
        }
    }
}

/**
 * The database holding the restored dump, named after the dump's content. It is built under another name and renamed when
 * complete, so an interrupted restore is never used, and the lock lets one of the parallel workers build it for all.
 */
function testDatabaseTemplate(): string
{
    $dump         = __DIR__.'/../datasets/db_dumps/aiku.dump';
    $script       = __DIR__.'/../../devops/devel/reset_test_database.sh';
    $templateName = 'aiku_test_template_'.substr(md5(md5_file($dump).md5_file($script)), 0, 12);
    $server       = testDatabaseServer();

    $lock = fopen(sys_get_temp_dir().'/aiku_test_template.lock', 'c');
    flock($lock, LOCK_EX);

    try {
        $templates = $server->query("select datname from pg_database where datname like 'aiku\\_test\\_template\\_%'")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array($templateName, $templates, true)) {
            return $templateName;
        }

        $buildName = 'aiku_test_template_building';
        exec(
            implode(' ', array_map(escapeshellarg(...), [
                $script,
                $buildName,
                (string) env('DB_PORT'),
                (string) env('DB_USERNAME'),
                (string) env('DB_PASSWORD'),
                (string) env('DB_HOST'),
                $dump,
                '8',
            ])).' 2>&1',
            $output,
            $exitCode
        );

        /* A silently half-restored database shows up much later as an unrelated test failing on a
           missing sequence or an empty table - fail here, where the cause is still readable. */
        if ($exitCode !== 0) {
            throw new RuntimeException("Restoring {$templateName} failed:\n".implode("\n", $output));
        }

        $server->exec("alter database \"$buildName\" rename to \"$templateName\"");

        foreach (array_diff($templates, [$buildName]) as $olderTemplate) {
            try {
                $server->exec("drop database if exists \"$olderTemplate\"");
            } catch (PDOException) {
                // still being copied by another run, the next build drops it
            }
        }

        return $templateName;
    } finally {
        flock($lock, LOCK_UN);
    }
}

/**
 * The database template of loadDBWithShop(), built by build_shop_template.php in a process of its own. That process writes
 * down every project file it loaded, and the template is built again when one of them, the seeders' images and data, the
 * packages or the day changed, so it never holds what older code created.
 */
function shopDatabaseTemplate(): string
{
    static $verified = null;

    $baseTemplate = testDatabaseTemplate();
    $root         = dirname(__DIR__, 2);
    $manifestPath = $root.'/storage/framework/testing/shop_template.json';
    $server       = testDatabaseServer();
    $exists       = fn (string $name): bool => (bool) $server->query("select 1 from pg_database where datname = '$name'")->fetchColumn();

    if ($verified !== null && $exists($verified)) {
        return $verified;
    }

    $lock = fopen($root.'/storage/framework/testing/shop_template.lock', 'c');
    flock($lock, LOCK_EX);

    try {
        $manifest = is_file($manifestPath) ? json_decode(file_get_contents($manifestPath), true) : null;
        if ($manifest && $manifest['fingerprint'] === shopTemplateFingerprint($baseTemplate, $manifest['files']) && $exists($manifest['database'])) {
            return $verified = $manifest['database'];
        }

        $prefix    = 'aiku_test_template_shop_'.substr(md5($root), 0, 6);
        $buildName = $prefix.'_building';
        $filesPath = $manifestPath.'.files';

        @unlink($filesPath);
        $server->exec("drop database if exists \"$buildName\" with (force)");
        $server->exec("create database \"$buildName\" template \"$baseTemplate\"");
        /* The routes come from a cache made here, as registering them loads every action that has a route. */
        $php        = escapeshellarg(PHP_BINARY).' -d xdebug.mode=off -d memory_limit=2G ';
        $routesPath = $manifestPath.'.routes.php';
        exec(
            'export APP_ROUTES_CACHE='.escapeshellarg($routesPath).' DB_DATABASE='.escapeshellarg($buildName).' TEST_TOKEN=shoptemplate; '
            .$php.escapeshellarg($root.'/artisan').' route:cache --env=testing 2>&1 && APP_RUNNING_IN_CONSOLE=false '
            .$php.escapeshellarg(__DIR__.'/build_shop_template.php').' '.escapeshellarg($filesPath).' 2>&1',
            $output,
            $exitCode
        );
        /* The build ends by writing its list of files: Laravel shows an exception and still exits with 0. */
        if ($exitCode !== 0 || !is_file($filesPath)) {
            throw new RuntimeException("Building the shop template failed:\n".implode("\n", $output));
        }

        $files       = json_decode(file_get_contents($filesPath), true);
        $fingerprint = shopTemplateFingerprint($baseTemplate, $files);
        $name        = $prefix.'_'.substr($fingerprint, 0, 12);

        $older = $server->query("select datname from pg_database where datname like '{$prefix}\\_%' and datname <> '$buildName'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($older as $olderTemplate) {
            try {
                $server->exec("drop database if exists \"$olderTemplate\"");
            } catch (PDOException $exception) {
                if ($olderTemplate === $name) {
                    throw $exception;
                }
            }
        }

        $server->exec("alter database \"$buildName\" rename to \"$name\"");
        file_put_contents($manifestPath, json_encode(['database' => $name, 'fingerprint' => $fingerprint, 'files' => $files]));

        return $verified = $name;
    } finally {
        flock($lock, LOCK_UN);
    }
}

/**
 * @param  array<int, string>  $files
 */
function shopTemplateFingerprint(string $baseTemplate, array $files): string
{
    $root  = dirname(__DIR__, 2);
    $parts = [$baseTemplate, date('Y-m-d')];

    foreach ([...$files, 'composer.lock', '.env.testing', 'tests/Support/build_shop_template.php'] as $file) {
        $parts[] = $file.':'.(is_file("$root/$file") ? md5_file("$root/$file") : '');
    }

    $dataFiles = [];
    foreach (['resources/art', 'database/seeders'] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$directory", FilesystemIterator::SKIP_DOTS)) as $file) {
            $dataFiles[] = $file->getPathname().':'.$file->getSize().':'.$file->getMTime();
        }
    }
    sort($dataFiles);

    return md5(implode("\n", [...$parts, ...$dataFiles]));
}

/**
 * The images of the template's group are files too, and every TEST_TOKEN has its own media folder.
 */
function copyShopTemplateMedia(): void
{
    $media = dirname(__DIR__, 2).'/storage/media_test';
    $target = env('TEST_TOKEN') ? $media.'/'.env('TEST_TOKEN') : $media;
    if (!is_dir($target)) {
        mkdir($target, 0777, true);
    }

    exec('cp -R '.escapeshellarg("$media/shoptemplate/.").' '.escapeshellarg($target).' 2>&1', $output, $exitCode);
    if ($exitCode !== 0) {
        throw new RuntimeException("Copying the shop template's media failed:\n".implode("\n", $output));
    }
}
