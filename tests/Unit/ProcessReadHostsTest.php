<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 04 Oct 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;

beforeEach(function () {
    $this->configuredConnections = [
        'aiku'           => config('database.connections.aiku'),
        'aiku_no_sticky' => config('database.connections.aiku_no_sticky'),
    ];
    $this->configuredOctaneStateFile = config('octane.state_file');
    $this->actionCommandsList        = sys_get_temp_dir().'/action-commands-'.uniqid().'.php';
});

afterEach(function () {
    putenv('PROCESS_DB_READ_HOSTS');
    putenv('PROCESS_OCTANE_STATE_FILE');
    putenv('APP_ACTION_COMMANDS_CACHE');
    File::delete($this->actionCommandsList);
    config(['octane.state_file' => $this->configuredOctaneStateFile]);
    foreach ($this->configuredConnections as $connection => $configuration) {
        config(["database.connections.$connection" => $configuration]);
    }
});

test('processes read from the trimmed hosts in PROCESS_DB_READ_HOSTS on both connections', function () {
    putenv('PROCESS_DB_READ_HOSTS=10.0.0.8, 10.0.0.9,');

    (new AppServiceProvider(app()))->register();

    expect(config('database.connections.aiku.read.host'))->toBe(['10.0.0.8', '10.0.0.9'])
        ->and(config('database.connections.aiku_no_sticky.read.host'))->toBe(['10.0.0.8', '10.0.0.9'])
        ->and(config('database.connections.aiku.write.host'))->toBe($this->configuredConnections['aiku']['write']['host']);
});

test('without PROCESS_DB_READ_HOSTS the read hosts stay as configured', function () {
    (new AppServiceProvider(app()))->register();

    expect(config('database.connections.aiku.read.host'))->toBe($this->configuredConnections['aiku']['read']['host']);
});

test('each queued job starts reading the replica again even after an earlier job wrote', function () {
    putenv('PROCESS_DB_READ_HOSTS=10.0.0.8');
    (new AppServiceProvider(app()))->register();

    DB::connection('aiku')->recordsHaveBeenModified();

    event(new JobProcessing('redis', mock(Job::class)->shouldIgnoreMissing([])));

    expect(DB::connection('aiku')->hasModifiedRecords())->toBeFalse();
});

test('a second octane pool keeps its own state file from PROCESS_OCTANE_STATE_FILE', function () {
    putenv('PROCESS_OCTANE_STATE_FILE=logs/octane-replica-state.json');

    (new AppServiceProvider(app()))->register();

    expect(config('octane.state_file'))->toBe(storage_path('logs/octane-replica-state.json'));
});

test('without PROCESS_OCTANE_STATE_FILE the octane state file stays as configured', function () {
    (new AppServiceProvider(app()))->register();

    expect(config('octane.state_file'))->toBe($this->configuredOctaneStateFile);
});

test('the list written by action-commands:cache is the scanned list of command actions, in the same order', function () {
    putenv('APP_ACTION_COMMANDS_CACHE='.$this->actionCommandsList);
    $scanned = AppServiceProvider::scanActionCommands();

    $this->artisan('action-commands:cache')->assertSuccessful();

    expect(count($scanned))->toBeGreaterThan(1000)
        ->and(require $this->actionCommandsList)->toBe($scanned)
        ->and(AppServiceProvider::cachedActionCommands())->toBe($scanned)
        ->and(ServiceProvider::$optimizeClearCommands)->toContain('action-commands:clear');

    $this->artisan('action-commands:clear')->assertSuccessful();

    expect(is_file($this->actionCommandsList))->toBeFalse()
        ->and(AppServiceProvider::cachedActionCommands())->toBeNull();
});

test('a list of action commands is read as written while every class in it is still a command', function () {
    putenv('APP_ACTION_COMMANDS_CACHE='.$this->actionCommandsList);
    $listed = array_slice(AppServiceProvider::scanActionCommands(), 0, 3);
    File::put($this->actionCommandsList, '<?php return '.var_export($listed, true).';');

    expect(AppServiceProvider::cachedActionCommands())->toBe($listed);
});

test('a list of action commands naming a class that is not a command is ignored, so the commands are scanned', function (mixed $listed) {
    putenv('APP_ACTION_COMMANDS_CACHE='.$this->actionCommandsList);
    $commands = array_slice(AppServiceProvider::scanActionCommands(), 0, 3);
    File::put($this->actionCommandsList, '<?php return '.(is_string($listed) ? var_export([...$commands, $listed], true) : $listed[0]).';');

    expect(AppServiceProvider::cachedActionCommands())->toBeNull();
})->with([
    'a deleted class'                 => 'App\\Actions\\DeletedSinceTheListWasWritten',
    'a class that is not an action'   => AppServiceProvider::class,
    'an action without a command'     => \App\Actions\OrgAction::class,
    'an abstract action'              => \App\Actions\Dispatching\DeliveryNoteItem\UI\BaseIndexWaitingDeliveryNoteItems::class,
    'an empty list'                   => [['[]']],
    'not a list'                      => [['false']],
    'a half-written file'             => [['array (0 => "App']],
]);

test('every deploy lists the action commands of the release before it goes live and before the anchor gets it', function (string $file, string $pattern, array $laterSteps) {
    preg_match($pattern, file_get_contents(base_path($file)), $matches);
    $steps = $matches[1] ?? '';
    $list  = strpos($steps, 'action-commands:cache');

    expect($list)->not->toBeFalse();
    foreach ($laterSteps as $laterStep) {
        expect(strpos($steps, $laterStep))->toBeGreaterThan($list);
    }
})->with([
    'deploy'            => ['deploy/deploy.php', '/\$deploySteps = \[(.*?)\];/s', ["'deploy:migrate'", "'deploy:publish'", "'deploy:sync-octane-anchor'"]],
    'disaster recovery' => ['devops/dr/deploy-code.sh', '/log "caches"(.*)$/s', ['ln -sfn "$path" "$base/current"', 'anchor/octane']],
]);
