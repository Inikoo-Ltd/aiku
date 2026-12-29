<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 11 Oct 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Watches the replicas of the production database from the primary (INI-071).
 * A replica that stops is silent: the primary keeps up to 100 GB of changes for
 * it, then cuts it off, and from then on the 12 hour delayed replica on helio,
 * the only way to undo a bad DELETE, has to be copied again before it protects
 * anything. Asked from the primary so a dead replica host is noticed too.
 *
 * Also watches the primary's WAL archiving with pgBackRest to AWS S3 Frankfurt
 * (INI-113, INI-132), the only copy that allows a restore to a chosen minute.
 */
class MonitorDatabaseReplicas
{
    use AsAction;

    public const int BEHIND_WARNING_BYTES = 50 * 1024 * 1024 * 1024;

    public const int ARCHIVE_STALE_MINUTES = 15;

    public const int BACKUP_STALE_HOURS = 26;

    public const int BACKUP_REPORT_STALE_MINUTES = 30;

    public const int DELAYED_CATCH_UP_HOURS = 13;

    public const int DELAYED_CATCH_UP_MAX_BYTES = 70 * 1024 * 1024 * 1024;

    public const string DELAYED_SLOT = 'replica_helio_delayed';

    public const string STANZA = 'aiku';

    /** @var array<int, string> pgBackRest repoN of devops/postgres/pgbackrest-aiku.conf */
    public const array REPOSITORIES = [
        1 => 'AWS S3 Frankfurt',
    ];

    public const string PGBACKREST_CACHE_KEY = 'devops:pgbackrest';

    public const string PGBACKREST_MISSING_SINCE_CACHE_KEY = 'devops:pgbackrest:missing_since';

    public const string PROBLEMS_CACHE_KEY = 'devops:problems';

    public const string ALERT_KEY = 'monitor:database_replicas';

    /** @var array<string, string> */
    public const array EXPECTED_SLOTS = [
        'replica_litio'         => 'Live replica on litio',
        'replica_helio_delayed' => '12 hour delayed replica on helio',
    ];

    public string $commandSignature = 'monitor:database_replicas';
    public string $commandDescription = 'Alert developers when a database replica is disconnected, cut off or missing';

    /**
     * @return array<int, string> list of problems found
     */
    public function handle(?Command $command = null): array
    {
        Nightwatch::dontSample();

        try {
            $report              = $this->report();
            $backups             = $this->backupReport();
            $awaitingFirstReport = $this->awaitingFirstBackupReport($backups);
            $backupIssues        = $awaitingFirstReport ? array_filter([$backups['archive_issue']]) : $backups['issues'];
        } catch (\Exception $e) {
            $issues = ['The replication state of the primary cannot be read: '.$e->getMessage()];
            Cache::put(self::PROBLEMS_CACHE_KEY, $issues, now()->addMinutes(15));
            $this->alert($issues, 'unreadable', $command);

            return $issues;
        }

        $issues = [...collect($report)->pluck('issue')->filter()->values()->all(), ...$backupIssues];
        Cache::put(self::PROBLEMS_CACHE_KEY, $issues, now()->addMinutes(15));

        if ($issues) {
            $this->alert($issues, md5(preg_replace('/[\d.]+ GB/', '', implode('|', $issues))), $command);
        } elseif ($awaitingFirstReport) {
            $command?->info('Waiting for the first pgBackRest report from litio');
        } else {
            Cache::forget($this->throttleKey());
            $command?->info(count($report).' database replicas healthy');
            SendDeveloperAlert::clear(self::ALERT_KEY, 'Database replicas and backups healthy again', 10);
        }

        return $issues;
    }

    /**
     * A restart of boro empties the cache and the last report with it, and litio only sends the next one within
     * 10 minutes. No report at all is a problem only once it has been missing as long as a late one may be.
     *
     * @param  array{archive_mode: bool, reported_at: string|null}  $backups
     */
    protected function awaitingFirstBackupReport(array $backups): bool
    {
        if (!$backups['archive_mode'] || $backups['reported_at']) {
            Cache::forget(self::PGBACKREST_MISSING_SINCE_CACHE_KEY);

            return false;
        }

        $missingSince = Cache::rememberForever(self::PGBACKREST_MISSING_SINCE_CACHE_KEY, fn () => now()->timestamp);

        return $missingSince > now()->subMinutes(self::BACKUP_REPORT_STALE_MINUTES)->timestamp;
    }

    public function asCommand(Command $command): int
    {
        return $this->handle($command) === [] ? 0 : 1;
    }

    /**
     * @return Collection<int, object{slot_name: string, active: bool, wal_status: string|null, retained_bytes: int|null, client_addr: string|null, state: string|null, unapplied_bytes: int|null, inactive_since: string|null}>
     */
    public function replicas(): Collection
    {
        return collect(DB::select("
            select s.slot_name,
                   s.active,
                   s.wal_status,
                   pg_wal_lsn_diff(pg_current_wal_lsn(), s.restart_lsn)::bigint as retained_bytes,
                   host(r.client_addr) as client_addr,
                   r.state,
                   pg_wal_lsn_diff(r.flush_lsn, r.replay_lsn)::bigint as unapplied_bytes,
                   s.inactive_since
            from pg_replication_slots s
            left join pg_stat_replication r on r.pid = s.active_pid
            where s.slot_type = 'physical'
            order by s.slot_name
        "));
    }

    /**
     * @param  array<string, string>|null  $expectedSlots
     * @return array<int, array{slot: string, label: string, status: string, issue: string|null, note: string|null, reconnects_at: string|null, active: bool, wal_status: string|null, retained_bytes: int|null, client_addr: string|null, state: string|null, unapplied_bytes: int|null}>
     */
    public function report(?Collection $replicas = null, ?array $expectedSlots = null): array
    {
        $replicas      ??= $this->replicas();
        $expectedSlots ??= app()->isProduction() ? self::EXPECTED_SLOTS : [];

        $report = $replicas->map(function (object $replica) use ($expectedSlots) {
            $label         = $expectedSlots[$replica->slot_name] ?? $replica->slot_name;
            $retainedBytes = $replica->retained_bytes === null ? null : (int) $replica->retained_bytes;
            $retained      = $this->gigabytes($retainedBytes);
            $reconnectsAt  = $this->delayedReconnectsAt($replica);

            [$status, $issue] = match (true) {
                $replica->wal_status === 'lost'               => ['broken', "$label (`$replica->slot_name`) fell too far behind and the primary cut it off. It has to be copied again from the primary."],
                $reconnectsAt !== null                        => ['catching_up', null],
                !$replica->active                             => ['broken', "$label (`$replica->slot_name`) is disconnected. The primary is keeping $retained of changes for it and cuts it off at 100 GB."],
                $replica->wal_status === 'unreserved'         => ['warning', "$label (`$replica->slot_name`) is $retained behind and about to be cut off by the primary."],
                $retainedBytes > self::BEHIND_WARNING_BYTES   => ['warning', "$label (`$replica->slot_name`) is connected but has not received $retained of changes."],
                default                                       => ['healthy', null],
            };

            return [
                'slot'               => $replica->slot_name,
                'label'              => $label,
                'status'             => $status,
                'issue'              => $issue,
                'note'               => $reconnectsAt ? 'Disconnected at '.CarbonImmutable::parse($replica->inactive_since)->utc()->format('j M H:i')." UTC, after a restart of the primary or of the replica. The replica first applies the 12 hours of changes it already holds, then reconnects by itself around {$reconnectsAt->utc()->format('H:i')} UTC. The primary is keeping $retained of changes for it." : null,
                'reconnects_at'      => $reconnectsAt?->toIso8601String(),
                'active'             => (bool) $replica->active,
                'wal_status'         => $replica->wal_status,
                'retained_bytes'     => $retainedBytes,
                'client_addr'        => $replica->client_addr,
                'state'              => $replica->state,
                'unapplied_bytes'    => $replica->unapplied_bytes === null ? null : (int) $replica->unapplied_bytes,
            ];
        });

        foreach (array_diff_key($expectedSlots, $replicas->keyBy('slot_name')->all()) as $slot => $label) {
            $report->push([
                'slot'               => $slot,
                'label'              => $label,
                'status'             => 'broken',
                'issue'              => "$label (`$slot`) no longer exists on the primary. It has to be copied again from the primary.",
                'note'               => null,
                'reconnects_at'      => null,
                'active'             => false,
                'wal_status'         => null,
                'retained_bytes'     => null,
                'client_addr'        => null,
                'state'              => null,
                'unapplied_bytes'    => null,
            ]);
        }

        return $report->values()->all();
    }

    /**
     * @return object{archive_mode: string, last_archived_time: string|null, last_failed_time: string|null, archived_count: int, failed_count: int}
     */
    public function archiver(): object
    {
        return DB::selectOne("select current_setting('archive_mode') as archive_mode, last_archived_time, last_failed_time, archived_count, failed_count from pg_stat_archiver");
    }

    /**
     * @param  array{received_at: string, stanzas: array<int, array<string, mixed>>}|null  $pgBackRest
     * @return array{archive_mode: bool, last_archived_at: string|null, last_failed_at: string|null, archived_count: int, failed_count: int, reported_at: string|null, backup_running: bool, backups: array<int, array<string, mixed>>, restore_from: string|null, restore_to: string|null, archive_issue: string|null, backup_issue: string|null, issues: array<int, string>}
     */
    public function backupReport(?object $archiver = null, ?array $pgBackRest = null): array
    {
        $archiver   ??= $this->archiver();
        $pgBackRest ??= Cache::get(self::PGBACKREST_CACHE_KEY);

        $stanza     = collect($pgBackRest['stanzas'] ?? [])->firstWhere('name', self::STANZA);
        $receivedAt = isset($pgBackRest['received_at']) ? CarbonImmutable::parse($pgBackRest['received_at']) : null;
        $backups    = collect($stanza['backups'] ?? [])
            ->reject(fn (array $backup) => $backup['error'] || !$backup['finished_at'])
            ->sortByDesc('finished_at')
            ->map(fn (array $backup) => [
                ...$backup,
                'repo'             => $backup['repo'] ?? 1,
                'repo_name'        => $this->repositoryName($backup['repo'] ?? 1),
                'started_at'       => CarbonImmutable::createFromTimestamp($backup['started_at'])->toIso8601String(),
                'finished_at'      => CarbonImmutable::createFromTimestamp($backup['finished_at'])->toIso8601String(),
                'duration_seconds' => $backup['finished_at'] - $backup['started_at'],
            ])
            ->values();
        $isArchiving = $archiver->archive_mode !== 'off';

        $archiveIssue = $this->archiveIssues($archiver)[0] ?? null;
        $backupIssues = [];

        if ($isArchiving) {
            $backupIssues = !$receivedAt || $receivedAt->isBefore(now()->subMinutes(self::BACKUP_REPORT_STALE_MINUTES))
                ? ['litio has not reported the pgBackRest backups '.($receivedAt ? 'since '.$receivedAt->utc()->format('j M H:i').' UTC' : 'yet').'. Check the report line in /etc/cron.d/pgbackrest-aiku on litio.']
                : $this->repositoryIssues($stanza, $backups);
        }

        $backupIssue = $backupIssues ? implode(' ', $backupIssues) : null;

        return [
            'archive_mode'     => $isArchiving,
            'last_archived_at' => $archiver->last_archived_time ? CarbonImmutable::parse($archiver->last_archived_time)->toIso8601String() : null,
            'last_failed_at'   => $archiver->last_failed_time ? CarbonImmutable::parse($archiver->last_failed_time)->toIso8601String() : null,
            'archived_count'   => (int) ($archiver->archived_count ?? 0),
            'failed_count'     => (int) ($archiver->failed_count ?? 0),
            'reported_at'      => $receivedAt?->toIso8601String(),
            'backup_running'   => (bool) ($stanza['backup_running'] ?? false),
            'backups'          => $backups->all(),
            'restore_from'     => $backups->last()['finished_at'] ?? null,
            'restore_to'       => $archiver->last_archived_time ? CarbonImmutable::parse($archiver->last_archived_time)->toIso8601String() : null,
            'archive_issue'    => $archiveIssue,
            'backup_issue'     => $backupIssue,
            'issues'           => array_values(array_filter([$archiveIssue, ...$backupIssues])),
        ];
    }

    /**
     * Each repository is checked on its own: a fresh backup in one must not hide another
     * that stopped receiving them.
     *
     * @param  array<string, mixed>|null  $stanza
     * @param  Collection<int, array<string, mixed>>  $backups  newest first
     * @return array<int, string>
     */
    public function repositoryIssues(?array $stanza, Collection $backups): array
    {
        $repos = collect($stanza['repos'] ?? [])->keyBy('key');
        if ($repos->isEmpty()) {
            $repos = collect([1 => ['key' => 1, 'status_code' => $stanza['status_code'] ?? 0, 'status_message' => $stanza['status_message'] ?? null]]);
        }

        return $repos->map(function (array $repo) use ($backups) {
            $name   = $this->repositoryName($repo['key']);
            $newest = $backups->firstWhere('repo', $repo['key']);
            $newestFinishedAt = $newest ? CarbonImmutable::parse($newest['finished_at']) : null;

            return match (true) {
                !$newestFinishedAt                                                     => "There is no pgBackRest backup in $name, so the WAL archived there cannot be restored. Run a full backup to it on litio.",
                $newestFinishedAt->isBefore(now()->subHours(self::BACKUP_STALE_HOURS)) => "The newest pgBackRest backup in $name finished ".$newestFinishedAt->utc()->format('j M H:i').' UTC: the nightly backup on litio has not run or failed. See /var/log/pgbackrest/aiku-backup.log on litio.',
                ($repo['status_code'] ?? 0) !== 0                                      => "pgBackRest reports for $name: ".$repo['status_message'].'.',
                default                                                                => null,
            };
        })->filter()->values()->all();
    }

    public function repositoryName(int $key): string
    {
        return self::REPOSITORIES[$key] ?? "pgBackRest repository $key";
    }

    /**
     * @return array<int, string>
     */
    public function archiveIssues(?object $archiver = null): array
    {
        $archiver ??= $this->archiver();

        if ($archiver->archive_mode === 'off') {
            return [];
        }

        $lastArchived = $archiver->last_archived_time ? CarbonImmutable::parse($archiver->last_archived_time) : null;
        $lastFailed   = $archiver->last_failed_time ? CarbonImmutable::parse($archiver->last_failed_time) : null;

        if ($lastArchived?->isAfter(now()->subMinutes(self::ARCHIVE_STALE_MINUTES))) {
            return [];
        }

        $since   = $lastArchived ? 'since '.$lastArchived->utc()->format('j M H:i').' UTC' : 'ever';
        $failing = $lastFailed && (!$lastArchived || $lastFailed->isAfter($lastArchived)) ? ' and the last attempts failed' : '';

        return ["No WAL has reached the pgBackRest repositories $since$failing. Point-in-time recovery stops at that moment, and boro keeps the unsent WAL on its disk. Check `pgbackrest --stanza=aiku check` on boro."];
    }

    /**
     * A restart of the primary or of the replica drops the delayed replica's connection,
     * and it only reconnects once it has applied the 12 hours of WAL it already received.
     * A replica that keeps dropping restarts that clock, so more retained WAL than one
     * catch-up produces is broken however recent the last drop was.
     */
    protected function delayedReconnectsAt(object $replica): ?CarbonImmutable
    {
        if ($replica->slot_name !== self::DELAYED_SLOT || $replica->active || $replica->wal_status === 'unreserved' || empty($replica->inactive_since) || $replica->retained_bytes > self::DELAYED_CATCH_UP_MAX_BYTES) {
            return null;
        }

        $disconnectedAt = CarbonImmutable::parse($replica->inactive_since);

        return $disconnectedAt->isAfter(now()->subHours(self::DELAYED_CATCH_UP_HOURS)) ? $disconnectedAt->addHours(12) : null;
    }

    protected function gigabytes(?int $bytes): string
    {
        return number_format(($bytes ?? 0) / 1024 ** 3, 1).' GB';
    }

    protected function throttleKey(): string
    {
        return 'monitor:database_replicas:alerted';
    }

    /**
     * @param  array<int, string>  $issues
     */
    protected function alert(array $issues, string $fingerprint, ?Command $command = null): void
    {
        foreach ($issues as $issue) {
            $command?->error($issue);
        }

        // ponytail: a stopped replica stays stopped, so the same set of problems
        // alerts once every 6 hours; a new or different problem alerts at once.
        if (Cache::get($this->throttleKey()) === $fingerprint) {
            return;
        }
        Cache::put($this->throttleKey(), $fingerprint, now()->addHours(6));

        SendDeveloperAlert::run(
            '🛟 **Database Replica Alert** 🛟',
            '- '.implode("\n- ", $issues)."\n\nUntil it is back, a mistake on production may not be recoverable. See the Devops dashboard.",
            $command,
            self::ALERT_KEY
        );
    }
}
