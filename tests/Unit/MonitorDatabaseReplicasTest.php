<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 11 Oct 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\DevOps\MonitorDatabaseReplicas;
use App\Actions\Traits\WithArchiveOperations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

function databaseReplica(string $slot, array $overrides = []): object
{
    return (object) [
        'slot_name'          => $slot,
        'active'             => true,
        'wal_status'         => 'reserved',
        'retained_bytes'     => 12 * 1024 * 1024,
        'client_addr'        => '10.0.0.2',
        'state'              => 'streaming',
        'unapplied_bytes'    => 0,
        ...$overrides,
    ];
}

beforeEach(function () {
    Http::fake();
    $this->alerts = recordDeveloperAlerts();
    Cache::forget('monitor:database_replicas:alerted');
});

afterEach(function () {
    MonitorDatabaseReplicas::clearFake();
    Cache::forget(MonitorDatabaseReplicas::PGBACKREST_MISSING_SINCE_CACHE_KEY);
    Cache::forget(MonitorDatabaseReplicas::PGBACKREST_CACHE_KEY);
    Cache::forget(MonitorDatabaseReplicas::PROBLEMS_CACHE_KEY);
    Cache::forget('monitor:database_replicas:alerted');
});

test('connected replicas that keep up are healthy, including a delayed one with hours of changes waiting', function () {
    $report = MonitorDatabaseReplicas::make()->report(collect([
        databaseReplica('replica_litio'),
        databaseReplica('replica_helio_delayed', ['unapplied_bytes' => 45 * 1024 ** 3]),
    ]), MonitorDatabaseReplicas::EXPECTED_SLOTS);

    expect(collect($report)->pluck('status')->all())->toBe(['healthy', 'healthy'])
        ->and(collect($report)->pluck('issue')->filter()->all())->toBe([])
        ->and($report[1]['label'])->toBe('12 hour delayed replica on helio')
        ->and($report[1]['unapplied_bytes'])->toBe(45 * 1024 ** 3);
});

test('a disconnected replica is broken and says how much the primary is holding for it', function () {
    $report = MonitorDatabaseReplicas::make()->report(collect([
        databaseReplica('replica_helio_delayed', ['active' => false, 'retained_bytes' => 30 * 1024 ** 3, 'client_addr' => null, 'state' => null]),
    ]), []);

    expect($report[0]['status'])->toBe('broken')
        ->and($report[0]['issue'])->toContain('replica_helio_delayed')->toContain('disconnected')->toContain('30.0 GB');
});

test('the delayed replica disconnected by a restart of the primary or the replica in the last 13 hours is catching up, not broken, and does not alert', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 05:00:00 UTC'));
    $disconnected = ['active' => false, 'retained_bytes' => 10 * 1024 ** 3, 'client_addr' => null, 'state' => null];

    $report = collect(MonitorDatabaseReplicas::make()->report(collect([
        databaseReplica('replica_helio_delayed', [...$disconnected, 'inactive_since' => '2026-10-20 01:59:26+00']),
        databaseReplica('replica_litio', [...$disconnected, 'inactive_since' => '2026-10-20 01:59:26+00']),
    ]), []))->keyBy('slot');

    expect($report['replica_helio_delayed']['status'])->toBe('catching_up')
        ->and($report['replica_helio_delayed']['issue'])->toBeNull()
        ->and($report['replica_helio_delayed']['note'])->toContain('Disconnected at 20 Oct 01:59 UTC')->toContain('around 13:59 UTC')->toContain('10.0 GB')
        ->and($report['replica_helio_delayed']['reconnects_at'])->toBe('2026-10-20T13:59:26+00:00')
        ->and($report['replica_litio']['status'])->toBe('broken');

    $this->travelTo(CarbonImmutable::parse('2026-10-20 15:00:00 UTC'));
    $late = MonitorDatabaseReplicas::make()->report(collect([
        databaseReplica('replica_helio_delayed', [...$disconnected, 'inactive_since' => '2026-10-20 01:59:26+00']),
    ]), []);

    expect($late[0]['status'])->toBe('broken')
        ->and($late[0]['note'])->toBeNull()
        ->and($late[0]['reconnects_at'])->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-10-20 05:00:00 UTC'));
    $recentlyDropped = [...$disconnected, 'inactive_since' => '2026-10-20 01:59:26+00'];
    $keepsDropping   = MonitorDatabaseReplicas::make()->report(collect([databaseReplica('replica_helio_delayed', [...$recentlyDropped, 'retained_bytes' => 80 * 1024 ** 3])]), []);
    $aboutToBeCutOff = MonitorDatabaseReplicas::make()->report(collect([databaseReplica('replica_helio_delayed', [...$recentlyDropped, 'wal_status' => 'unreserved'])]), []);

    expect($keepsDropping[0]['status'])->toBe('broken')
        ->and($keepsDropping[0]['issue'])->toContain('80.0 GB')
        ->and($aboutToBeCutOff[0]['status'])->toBe('broken')
        ->and($aboutToBeCutOff[0]['issue'])->toContain('disconnected');
});

test('a replica the primary cut off, one about to be, and one far behind are told apart', function () {
    $report = collect(MonitorDatabaseReplicas::make()->report(collect([
        databaseReplica('cut_off', ['active' => false, 'wal_status' => 'lost']),
        databaseReplica('nearly', ['wal_status' => 'unreserved', 'retained_bytes' => 99 * 1024 ** 3]),
        databaseReplica('behind', ['retained_bytes' => 60 * 1024 ** 3]),
        databaseReplica('at_the_limit', ['retained_bytes' => MonitorDatabaseReplicas::BEHIND_WARNING_BYTES]),
    ]), []))->keyBy('slot');

    expect($report['cut_off']['status'])->toBe('broken')
        ->and($report['cut_off']['issue'])->toContain('copied again')
        ->and($report['nearly']['status'])->toBe('warning')
        ->and($report['nearly']['issue'])->toContain('about to be cut off')
        ->and($report['behind']['status'])->toBe('warning')
        ->and($report['behind']['issue'])->toContain('60.0 GB')
        ->and($report['at_the_limit']['status'])->toBe('healthy');
});

test('an expected replica whose slot is gone is reported, and none is expected outside production', function () {
    $monitor = MonitorDatabaseReplicas::make();

    $report = $monitor->report(collect([databaseReplica('replica_litio')]), MonitorDatabaseReplicas::EXPECTED_SLOTS);

    expect($report)->toHaveCount(2)
        ->and($report[1]['slot'])->toBe('replica_helio_delayed')
        ->and($report[1]['status'])->toBe('broken')
        ->and($report[1]['issue'])->toContain('no longer exists')
        ->and($monitor->report(collect()))->toBe([]);
});

test('a primary whose replication state cannot be read is itself an alert', function () {
    MonitorDatabaseReplicas::partialMock()->shouldReceive('replicas')->andThrow(new RuntimeException('permission denied for view'));

    expect(MonitorDatabaseReplicas::run()[0])->toContain('cannot be read')->toContain('permission denied');
    expect($this->alerts)->toHaveCount(1);
});

test('WAL archiving is quiet while off or recent, and alerts when it stalls or fails', function () {
    $monitor  = MonitorDatabaseReplicas::make();
    $archiver = fn (string $mode, ?string $archived, ?string $failed = null) => (object) ['archive_mode' => $mode, 'last_archived_time' => $archived, 'last_failed_time' => $failed];

    $this->travelTo('2026-10-20 10:00:00');

    expect($monitor->archiveIssues($archiver('off', null)))->toBe([])
        ->and($monitor->archiveIssues($archiver('on', '2026-10-20 09:50:00', '2026-10-20 09:55:00')))->toBe([])
        ->and($monitor->archiveIssues($archiver('on', '2026-10-20 09:40:00'))[0])->toContain('since 20 Oct 09:40 UTC')->not->toContain('failed')
        ->and($monitor->archiveIssues($archiver('on', '2026-10-20 09:40:00', '2026-10-20 09:59:00'))[0])->toContain('last attempts failed')
        ->and($monitor->archiveIssues($archiver('on', null))[0])->toContain('No WAL has reached the pgBackRest repositories ever');
});

test('a stalled WAL archive alerts alongside healthy replicas', function () {
    $mock = MonitorDatabaseReplicas::partialMock();
    $mock->shouldReceive('replicas')->andReturn(collect());
    $mock->shouldReceive('archiver')->andReturn((object) ['archive_mode' => 'on', 'last_archived_time' => now()->subHour()->toDateTimeString(), 'last_failed_time' => null, 'archived_count' => 10, 'failed_count' => 0]);
    Cache::put(MonitorDatabaseReplicas::PGBACKREST_CACHE_KEY, ['received_at' => now()->toIso8601String(), 'stanzas' => [[
        'name' => 'aiku', 'status_code' => 0, 'status_message' => 'ok', 'backup_running' => false,
        'backups' => [['label' => 'F', 'type' => 'full', 'started_at' => now()->subHours(2)->timestamp, 'finished_at' => now()->subHour()->timestamp, 'size' => 1, 'repo_size' => 1, 'repo_delta' => 1, 'error' => false]],
    ]]]);

    expect(MonitorDatabaseReplicas::run())->toHaveCount(1);
    expect($this->alerts)->toHaveCount(1)
        ->and($this->alerts[0])->toContain('pgBackRest repositories');
});

test('the backup report flags a silent litio, a missing backup and a stale one, and stays quiet while archive_mode is off', function () {
    $monitor  = MonitorDatabaseReplicas::make();
    $archiver = (object) ['archive_mode' => 'on', 'last_archived_time' => '2026-10-20 09:59:00', 'last_failed_time' => null, 'archived_count' => 900, 'failed_count' => 0];
    $report   = fn (string $receivedAt, array $backups, int $statusCode = 0) => ['received_at' => $receivedAt, 'stanzas' => [[
        'name' => 'aiku', 'status_code' => $statusCode, 'status_message' => 'no valid backups', 'backup_running' => false, 'backups' => $backups,
    ]]];
    $backup = fn (string $label, string $type, string $finishedAt) => [
        'label' => $label, 'type' => $type, 'started_at' => CarbonImmutable::parse($finishedAt)->subMinutes(30)->timestamp, 'finished_at' => CarbonImmutable::parse($finishedAt)->timestamp,
        'size' => 1, 'repo_size' => 1, 'repo_delta' => 1, 'error' => false,
    ];

    $this->travelTo('2026-10-20 10:00:00');

    $healthy = $monitor->backupReport($archiver, $report('2026-10-20 09:55:00', [$backup('F', 'full', '2026-10-17 12:45:00'), $backup('I', 'incr', '2026-10-20 02:10:00')]));
    expect($healthy['issues'])->toBe([])
        ->and($healthy['backups'][0]['label'])->toBe('I')
        ->and($healthy['backups'][0]['duration_seconds'])->toBe(1800)
        ->and($healthy['restore_from'])->toBe(CarbonImmutable::parse('2026-10-17 12:45:00')->toIso8601String());

    expect($monitor->backupReport($archiver, null)['backup_issue'])->toContain('has not reported')
        ->and($monitor->backupReport($archiver, $report('2026-10-20 09:20:00', []))['backup_issue'])->toContain('since 20 Oct 09:20 UTC')
        ->and($monitor->backupReport($archiver, $report('2026-10-20 09:55:00', [], 2))['backup_issue'])->toContain('no pgBackRest backup')
        ->and($monitor->backupReport($archiver, $report('2026-10-20 09:55:00', [$backup('F', 'full', '2026-10-19 07:00:00')]))['backup_issue'])->toContain('19 Oct 07:00 UTC')
        ->and($monitor->backupReport((object) [...(array) $archiver, 'archive_mode' => 'off'], null)['issues'])->toBe([]);
});

test('a fresh backup in one pgBackRest repository does not hide another that stops getting them', function () {
    $monitor  = MonitorDatabaseReplicas::make();
    $archiver = (object) ['archive_mode' => 'on', 'last_archived_time' => '2026-10-20 09:59:00', 'last_failed_time' => null, 'archived_count' => 900, 'failed_count' => 0];
    $backup   = fn (int $repo, string $finishedAt) => [
        'repo' => $repo, 'label' => "F$repo", 'type' => 'full', 'started_at' => CarbonImmutable::parse($finishedAt)->subMinutes(30)->timestamp, 'finished_at' => CarbonImmutable::parse($finishedAt)->timestamp,
        'size' => 1, 'repo_size' => 1, 'repo_delta' => 1, 'error' => false,
    ];
    $report = fn (array $backups, int $awsStatus = 0) => ['received_at' => '2026-10-20 09:55:00', 'stanzas' => [[
        'name' => 'aiku', 'status_code' => 0, 'status_message' => 'ok', 'backup_running' => false, 'backups' => $backups,
        'repos' => [['key' => 1, 'status_code' => 0, 'status_message' => 'ok'], ['key' => 2, 'status_code' => $awsStatus, 'status_message' => 'missing stanza path']],
    ]]];

    $this->travelTo('2026-10-20 10:00:00');

    $healthy = $monitor->backupReport($archiver, $report([$backup(1, '2026-10-20 02:30:00'), $backup(2, '2026-10-20 03:10:00')]));
    expect($healthy['issues'])->toBe([])
        ->and($healthy['backups'][0]['repo_name'])->toBe('pgBackRest repository 2');

    expect($monitor->backupReport($archiver, $report([$backup(1, '2026-10-20 02:30:00'), $backup(2, '2026-10-18 03:10:00')]))['issues'])->toBe(['The newest pgBackRest backup in pgBackRest repository 2 finished 18 Oct 03:10 UTC: the nightly backup on litio has not run or failed. See /var/log/pgbackrest/aiku-backup.log on litio.'])
        ->and($monitor->backupReport($archiver, $report([$backup(1, '2026-10-20 02:30:00')]))['backup_issue'])->toContain('no pgBackRest backup in pgBackRest repository 2')->not->toContain('AWS S3 Frankfurt')
        ->and($monitor->backupReport($archiver, $report([$backup(1, '2026-10-20 02:30:00'), $backup(2, '2026-10-20 03:10:00')], 1))['backup_issue'])->toBe('pgBackRest reports for pgBackRest repository 2: missing stanza path.');
});

test('a backup report lost in a restart is waited for before it alerts', function () {
    $mock = MonitorDatabaseReplicas::partialMock();
    $mock->shouldReceive('replicas')->andReturn(collect());
    $mock->shouldReceive('archiver')->andReturnUsing(fn () => (object) ['archive_mode' => 'on', 'last_archived_time' => now()->toDateTimeString(), 'last_failed_time' => null, 'archived_count' => 10, 'failed_count' => 0]);
    Cache::forget(MonitorDatabaseReplicas::PGBACKREST_CACHE_KEY);

    expect(MonitorDatabaseReplicas::run())->toBe([]);
    $this->travel(MonitorDatabaseReplicas::BACKUP_REPORT_STALE_MINUTES - 1)->minutes();
    expect(MonitorDatabaseReplicas::run())->toBe([])
        ->and($this->alerts)->toHaveCount(0);

    $this->travel(2)->minutes();
    expect(MonitorDatabaseReplicas::run()[0])->toContain('has not reported the pgBackRest backups yet')
        ->and($this->alerts)->toHaveCount(1);
});

test('the problems found are kept for the menu badge', function () {
    $mock = MonitorDatabaseReplicas::partialMock();
    $mock->shouldReceive('replicas')->andReturn(collect([databaseReplica('replica_helio_delayed', ['active' => false])]));
    $mock->shouldReceive('archiver')->andReturn((object) ['archive_mode' => 'off', 'last_archived_time' => null, 'last_failed_time' => null, 'archived_count' => 0, 'failed_count' => 0]);

    MonitorDatabaseReplicas::run();

    expect(Cache::get(MonitorDatabaseReplicas::PROBLEMS_CACHE_KEY))->toHaveCount(1)
        ->and(Cache::get(MonitorDatabaseReplicas::PROBLEMS_CACHE_KEY)[0])->toContain('disconnected');
});

function archiverSeeingReplicas(array $states): object
{
    return new class ($states) {
        use WithArchiveOperations;

        public string $archiveConnection = 'archive';

        public function __construct(private array $states)
        {
        }

        protected function replicationState(): ?object
        {
            return (object) (count($this->states) > 1 ? array_shift($this->states) : $this->states[0]);
        }

        public function wait(): void
        {
            $this->waitForReplication(null);
        }
    };
}

test('an archive run does not wait for a replica that keeps up', function () {
    Sleep::fake();

    archiverSeeingReplicas([['slots' => 2, 'inactive' => 0, 'retained_bytes' => 0]])->wait();

    Sleep::assertNeverSlept();
});

test('an archive run waits for a replica that reconnects and then fetches what it missed', function () {
    Sleep::fake();

    $disconnected = ['slots' => 2, 'inactive' => 1, 'retained_bytes' => 33 * 1024 ** 3];

    archiverSeeingReplicas([
        ...array_fill(0, 30, $disconnected),
        ...array_fill(0, 149, [...$disconnected, 'inactive' => 0]),
        ['slots' => 2, 'inactive' => 0, 'retained_bytes' => 0],
    ])->wait();

    Sleep::assertSleptTimes(179);
});

test('an archive run stops instead of waiting for hours for a disconnected replica', function () {
    Sleep::fake();

    $archiver = archiverSeeingReplicas([['slots' => 2, 'inactive' => 1, 'retained_bytes' => 14 * 1024 ** 3]]);

    expect(fn () => $archiver->wait())->toThrow(Exception::class, '1 replication slot(s) disconnected after waiting 30 minutes');

    Sleep::assertSleptTimes(180);
});
