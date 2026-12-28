<?php

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('action-commands:cache', function (): int {
    $actions = AppServiceProvider::scanActionCommands();
    $path    = AppServiceProvider::actionCommandsCachePath();
    $content = '<?php return '.var_export($actions, true).';'.PHP_EOL;

    File::replace($path, $content);

    if (File::get($path) !== $content) {
        File::delete($path);
        $this->components->error('The list of action commands could not be written.');

        return 1;
    }

    $this->components->info(count($actions).' action commands listed.');

    return 0;
})->purpose('List the command actions of app/Actions once, so starting artisan does not load every file there to find them');

Artisan::command('action-commands:clear', function (): void {
    File::delete(AppServiceProvider::actionCommandsCachePath());
    $this->components->info('The list of action commands was removed.');
})->purpose('Remove the list written by action-commands:cache');
