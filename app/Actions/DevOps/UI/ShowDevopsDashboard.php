<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 06 Jun 2026 09:22:41 Indochina Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps\UI;

use App\Actions\DevOps\MonitorDatabaseReplicas;
use App\Actions\DevOps\Server\StoreServerLiveMetric;
use App\Actions\DevOps\StaffApps\GetStaffAppsStatus;
use App\Actions\OrgAction;
use App\Models\DevOps\CiMetricSnapshot;
use App\Models\DevOps\DisasterRecoveryRehearsal;
use App\Models\DevOps\CiRun;
use App\Actions\DevOps\CiMetricSnapshot\StoreCoverageSnapshot;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Actions\UI\WithInertia;
use App\Models\Chat\StaffAlert;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowDevopsDashboard extends OrgAction
{
    use WithInertia;

    /** @var array<string, array{0: string, 1: string}> */
    public const array SERVER_ROLES = [
        'boro'  => ['Production', 'Primary'],
        'litio' => ['Production', 'Secondary'],
        'helio' => ['Ops support', 'CI & replica'],
        'erbio' => ['Ops support', 'Calls'],
    ];

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->hasGroupAccess();
    }

    public function handle(Group $group): Group
    {
        return $group;
    }

    public function asController(ActionRequest $request): Group
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    /** @return array<string, array{label: string, icon: string, route: string}> */
    public static function sections(): array
    {
        return [
            'servers'   => ['label' => __('Servers'), 'icon' => 'fa-server', 'route' => 'grp.devops.servers.index'],
            'delivery'  => ['label' => __('Delivery'), 'icon' => 'fa-rocket', 'route' => 'grp.devops.delivery'],
            'telemetry' => ['label' => __('Telemetry'), 'icon' => 'fa-chart-line', 'route' => 'grp.devops.telemetry'],
            'usage'     => ['label' => __('Usage'), 'icon' => 'fa-mouse-pointer', 'route' => 'grp.devops.usage'],
            'apps'      => ['label' => __('Apps'), 'icon' => 'fa-mobile', 'route' => 'grp.devops.apps'],
        ];
    }

    public function htmlResponse(Group $group, ActionRequest $request): Response|RedirectResponse
    {
        $section = $request->route('section');
        if (!$section) {
            return $this->redirectFromOldDashboard($request);
        }
        $title = self::sections()[$section]['label'];

        return Inertia::render(
            'Devops/'.ucfirst($section),
            [
                'breadcrumbs' => $this->getBreadcrumbs($section),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => [
                        'icon'  => ['fal', self::sections()[$section]['icon']],
                        'title' => $title,
                    ],
                ],
                ...match ($section) {
                    'servers'   => $this->getServersProps($request->user()),
                    'delivery'  => [
                        'ciRuns'     => $this->getCiRuns(),
                        'codeHealth' => Inertia::optional(fn () => $this->getCodeHealth()),
                    ],
                    'telemetry' => $this->getTelemetryProps($request),
                    'usage'     => $this->getUsageProps($request),
                    'apps'      => ['apps' => GetStaffAppsStatus::run()],
                },
            ]
        );
    }

    public function redirectFromOldDashboard(ActionRequest $request): RedirectResponse
    {
        $tab = $request->query('tab');

        return match (true) {
            in_array($tab, ['deployments', 'tests', 'code'], true) => redirect()->route('grp.devops.delivery', $request->query()),
            in_array($tab, ['telemetry', 'usage'], true)           => redirect()->route("grp.devops.$tab", $request->except('tab')),
            default                                                => redirect()->route('grp.devops.servers.index', $request->except('tab')),
        };
    }

    /** @return array<string, mixed> */
    public function getServersProps(?User $user = null): array
    {
        return [
            'alerts'           => $user ? $this->getAlerts($user) : null,
            'servers'          => $servers = $this->getServerSummaries(),
            'databaseReplicas' => rescue(fn () => MonitorDatabaseReplicas::make()->report(), []),
            'databaseBackups'  => rescue(fn () => MonitorDatabaseReplicas::make()->backupReport(), null),
            'disasterRecovery' => $this->getDisasterRecovery(),
            'liveReadings'     => $servers->mapWithKeys(fn (object $server) => [$server->slug => StoreServerLiveMetric::recentReadings($server->slug)]),
        ];
    }

    /**
     * Open alerts and those resolved in the last day. Alert text is message text, so only members of the Alerts feed see it.
     *
     * @return array{feed_ulid: string, alerts: array<int, array<string, mixed>>}|null
     */
    public function getAlerts(User $user): ?array
    {
        $feed = StaffConversation::where('group_id', $this->group->id)->where('is_alerts_feed', true)->first();
        if (!$feed || !$feed->isActiveParticipant($user)) {
            return null;
        }

        $alerts = StaffAlert::where('group_id', $this->group->id)
            ->where(fn ($query) => $query->where('status', '<>', StaffAlert::STATUS_RESOLVED)->orWhere('resolved_at', '>', now()->subDay()))
            ->with(['message:id,body', 'acknowledgedBy', 'resolvedBy'])
            ->orderByRaw('status = ? ', [StaffAlert::STATUS_RESOLVED])
            ->orderByDesc('last_seen_at')
            ->limit(50)
            ->get();

        return [
            'feed_ulid' => $feed->ulid,
            'alerts'    => $alerts->map(fn (StaffAlert $alert) => [...$alert->summary(), 'title' => mb_strimwidth(strtok((string) $alert->message?->body, "\n") ?: '', 0, 160, '…')])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function getUsageProps(ActionRequest $request): array
    {
        $zone     = $request->query('usage_tz') === 'utc' ? 'utc' : 'local';
        $timezone = $zone === 'utc' ? 'UTC' : ($request->user()->timezone_name ?: 'UTC');
        $days     = GetUiUsage::range($request->query('usage_range'));

        return [
            'usage'       => Inertia::optional(fn () => [
                ...app(GetUiUsage::class)->report(
                    $days,
                    collect(is_array($request->query('usage_users')) ? $request->query('usage_users') : explode(',', (string) $request->query('usage_users')))
                        ->map(fn (mixed $userId) => (int) $userId)->filter()->unique()->take(2)->values()->all(),
                    $timezone
                ),
                'zone' => $zone,
            ]),
            'usageDetail' => Inertia::optional(function () use ($request, $days, $timezone, $zone) {
                $detail = app(GetUiUsage::class)->detail(
                    (string) $request->query('usage_kind'),
                    is_string($request->query('usage_key')) ? $request->query('usage_key') : '',
                    $days,
                    $timezone
                );

                return $detail ? [...$detail, 'zone' => $zone] : null;
            }),
        ];
    }

    public function getTelemetryProps(ActionRequest $request): array
    {
        return [
            'telemetry'          => Inertia::optional(fn () => app(GetNightOwlTelemetry::class)->overview(GetNightOwlTelemetry::range($request->query('range')))),
            'telemetryException' => Inertia::optional(fn () => $request->filled('exception') ? app(GetNightOwlTelemetry::class)->exception((string) $request->query('exception'), $request->integer('occurrence') ?: null, $request->query('occurrence_at')) : null),
            'telemetryTrace'     => Inertia::optional(fn () => match (true) {
                $request->filled(['trace', 'id', 'at'])        => app(GetNightOwlTelemetry::class)->trace((string) $request->query('trace'), (int) $request->query('id'), (string) $request->query('at')),
                $request->filled(['trace', 'execution', 'at']) => app(GetNightOwlTelemetry::class)->traceOfExecution((string) $request->query('trace'), (string) $request->query('execution'), (string) $request->query('at')),
                default                                        => null,
            }),
            'telemetrySection'   => Inertia::optional(fn () => app(GetNightOwlTelemetry::class)->section((string) $request->query('section'), GetNightOwlTelemetry::range($request->query('range')))),
            'telemetryGroup'     => Inertia::optional(fn () => app(GetNightOwlTelemetry::class)->group((string) $request->query('section'), (string) $request->query('group'), GetNightOwlTelemetry::range($request->query('range')), $request->query('order'))),
            'telemetryLogs'      => Inertia::optional(fn () => app(GetNightOwlTelemetry::class)->logs(GetNightOwlTelemetry::range($request->query('range')), $request->query('level'), $request->query('search'))),
        ];
    }

    /** @return Collection<int, object{slug: string, name: string, recorded_at: string|null, cpu_percent: float|null, memory_percent: float|null, swap_percent: float|null, disk_percent: float|null, load_1: float|null, iowait_percent: float|null, inode_percent: float|null, net_rx_mbps: float|null, net_tx_mbps: float|null, disk_read_mbps: float|null, disk_write_mbps: float|null, processes: int|null, tcp_connections: int|null, cpu_cores: int|null, memory_total_mb: int|null, swap_total_mb: int|null, disks: string|null, top_processes: string|null, cpu_24h_max: float|null, memory_24h_max: float|null, group: string, role: string|null}> */
    public function getServerSummaries(): Collection
    {
        return DB::table('servers')->where('active', true)
            ->leftJoinLateral(
                DB::table('server_metrics')->whereColumn('server_metrics.server_id', 'servers.id')->orderByDesc('recorded_at')->limit(1),
                'latest'
            )
            ->leftJoinLateral(
                DB::table('server_metric_hours')->whereColumn('server_metric_hours.server_id', 'servers.id')->where('hour', '>', now()->subDay())
                    ->selectRaw('max(cpu_max) as cpu_24h_max, max(memory_max) as memory_24h_max'),
                'day'
            )
            ->select(
                'servers.slug',
                'servers.name',
                'latest.recorded_at',
                'latest.cpu_percent',
                'latest.memory_percent',
                'latest.swap_percent',
                'latest.disk_percent',
                'latest.load_1',
                'latest.iowait_percent',
                'latest.inode_percent',
                'latest.net_rx_mbps',
                'latest.net_tx_mbps',
                'latest.disk_read_mbps',
                'latest.disk_write_mbps',
                'latest.processes',
                'latest.tcp_connections',
                'latest.cpu_cores',
                'latest.memory_total_mb',
                'latest.swap_total_mb',
                'latest.disks',
                'latest.top_processes',
                'day.cpu_24h_max',
                'day.memory_24h_max'
            )
            ->get()
            ->map(function (object $server) {
                $server->group = self::SERVER_ROLES[$server->slug][0] ?? __('Other');
                $server->role  = self::SERVER_ROLES[$server->slug][1] ?? null;

                return $server;
            })
            ->sortBy(fn (object $server) => array_search($server->slug, array_keys(self::SERVER_ROLES)) === false ? PHP_INT_MAX : array_search($server->slug, array_keys(self::SERVER_ROLES)))
            ->values();
    }

    /** @return array{last: array{rehearsed_on: string, notes: string|null, user: string|null}|null, next_due_on: string|null, days_until_due: int|null, issue: string|null} */
    public function getDisasterRecovery(): array
    {
        $latest = DisasterRecoveryRehearsal::latestRehearsal();

        return [
            'last'           => $latest ? [
                'rehearsed_on' => $latest->rehearsed_on->toDateString(),
                'notes'        => $latest->notes,
                'user'         => $latest->user?->contact_name ?: $latest->user?->username,
            ] : null,
            'next_due_on'    => $latest?->next_due_on->toDateString(),
            'days_until_due' => $latest ? (int) today()->diffInDays($latest->next_due_on, false) : null,
            'issue'          => DisasterRecoveryRehearsal::issue(),
        ];
    }

    public const string DEPLOY_WORKFLOW = 'Deploy Aiku';

    public const string TESTS_WORKFLOW = 'Backend Tests';

    /** @var array<string, string> */
    /**
     * @return array{compare_days: int, coverage: array<string, mixed>|null, coverage_history: list<array{day: string, source: string, coverage: float|null}>, bundles: array<string, mixed>|null, bundle_history: list<array{day: string, bytes: int, gzip_bytes: int}>}
     */
    public function getCodeHealth(int $days = 180, int $compareDays = 30): array
    {
        $history = fn (string $type) => CiMetricSnapshot::where('type', $type)->where('measured_at', '>=', now()->subDays($days))
            ->orderBy('measured_at')->get(['measured_at', 'summary', 'github_run_id'])
            ->groupBy(fn (CiMetricSnapshot $snapshot) => $snapshot->measured_at->copy()->setTimezone('Asia/Kuala_Lumpur')->toDateString())
            ->map(fn (Collection $snapshots, string $day) => ['day' => $day, 'source' => $snapshots->last()->github_run_id ? 'aiku' : 'codecov', ...$snapshots->last()->summary])
            ->values();
        $latest   = fn (string $type) => CiMetricSnapshot::where('type', $type)->orderByDesc('measured_at')->first();
        $baseline = fn (string $type, CiMetricSnapshot $latest) => CiMetricSnapshot::where('type', $type)->whereNotNull('github_run_id')
            ->where('measured_at', '<=', $latest->measured_at->copy()->subDays($compareDays))->orderByDesc('measured_at')->first();

        $coverage = $latest(CiMetricSnapshot::COVERAGE);
        $bundles  = $latest(CiMetricSnapshot::BUNDLE_SIZE);

        return [
            'compare_days'     => $compareDays,
            'coverage'         => $coverage ? $this->coverageDetail($coverage, $baseline(CiMetricSnapshot::COVERAGE, $coverage)) : null,
            'coverage_history' => $history(CiMetricSnapshot::COVERAGE)->map(fn (array $day) => ['day' => $day['day'], 'source' => $day['source'], 'coverage' => $day['coverage'] ?? null])->all(),
            'bundles'          => $bundles ? $this->bundleDetail($bundles, $baseline(CiMetricSnapshot::BUNDLE_SIZE, $bundles)) : null,
            'bundle_history'   => $history(CiMetricSnapshot::BUNDLE_SIZE)->map(fn (array $day) => ['day' => $day['day'], 'bytes' => $day['bytes'] ?? 0, 'gzip_bytes' => $day['gzip_bytes'] ?? 0])->all(),
        ];
    }

    public function coverageDetail(CiMetricSnapshot $snapshot, ?CiMetricSnapshot $baseline): array
    {
        $coverageOf = fn (?array $totals) => $totals ? StoreCoverageSnapshot::percentage($totals['hits'], $totals['lines']) : null;

        return [
            'measured_at' => $snapshot->measured_at->toIso8601String(),
            'head_sha'    => $snapshot->head_sha ? substr($snapshot->head_sha, 0, 10) : null,
            'coverage'    => $snapshot->summary['coverage'] ?? null,
            'lines'       => $snapshot->summary['lines'] ?? 0,
            'hits'        => $snapshot->summary['hits'] ?? 0,
            'change'      => isset($snapshot->summary['coverage'], $baseline?->summary['coverage']) ? round($snapshot->summary['coverage'] - $baseline->summary['coverage'], 2) : null,
            'modules'     => collect($snapshot->breakdown)->map(fn (array $totals, string $module) => [
                'module'   => $module,
                'lines'    => $totals['lines'],
                'hits'     => $totals['hits'],
                'coverage' => $coverage = $coverageOf($totals),
                'change'   => $baseline && isset($baseline->breakdown[$module]) && $coverage !== null ? round($coverage - $coverageOf($baseline->breakdown[$module]), 2) : null,
            ])->sortByDesc('lines')->values()->all(),
        ];
    }

    public function bundleDetail(CiMetricSnapshot $snapshot, ?CiMetricSnapshot $baseline): array
    {
        return [
            'measured_at' => $snapshot->measured_at->toIso8601String(),
            'head_sha'    => $snapshot->head_sha ? substr($snapshot->head_sha, 0, 10) : null,
            'bytes'       => $snapshot->summary['bytes'] ?? 0,
            'gzip_bytes'  => $snapshot->summary['gzip_bytes'] ?? 0,
            'change'      => $baseline ? ($snapshot->summary['gzip_bytes'] ?? 0) - ($baseline->summary['gzip_bytes'] ?? 0) : null,
            'bundles'     => collect($snapshot->breakdown)->map(fn (array $bundle, string $name) => [
                'name'       => $name,
                'files'      => $bundle['files'],
                'js_bytes'   => $bundle['js_bytes'],
                'css_bytes'  => $bundle['css_bytes'],
                'gzip_bytes' => $bundle['gzip_bytes'],
                'change'     => $baseline && isset($baseline->breakdown[$name]) ? $bundle['gzip_bytes'] - $baseline->breakdown[$name]['gzip_bytes'] : null,
                'largest'    => array_slice($bundle['largest'] ?? [], 0, 5),
            ])->values()->all(),
        ];
    }

    public const array DEPLOY_HOST_NAMES = ['aiku' => 'boro', 'aiku_litio' => 'litio'];

    /** @return array{deploy: array<string, mixed>|null, tests: array<string, mixed>|null, recent_deploys: array<int, array<string, mixed>>, recent_tests: array<int, array<string, mixed>>, usual_deploy_seconds: int|null, usual_tests_seconds: int|null, test_stats: array<string, mixed>} */
    public function getCiRuns(): array
    {
        $recent = fn (string $workflow) => CiRun::where('workflow', $workflow)->orderByDesc('github_run_id')->limit(6)->get();

        $deploys = $recent(self::DEPLOY_WORKFLOW);
        $tests   = CiRun::where('workflow', self::TESTS_WORKFLOW)->where('branch', 'main')->orderByDesc('github_run_id')->limit(6)->get();

        return [
            'deploy'               => $deploys->first() ? $this->ciRunDetail($deploys->first()) : null,
            'tests'                => $tests->first() ? $this->ciRunDetail($tests->first()) : null,
            'recent_deploys'       => $deploys->skip(1)->map(fn (CiRun $ciRun) => $this->ciRunSummary($ciRun))->values()->all(),
            'recent_tests'         => $tests->skip(1)->map(fn (CiRun $ciRun) => $this->ciRunSummary($ciRun))->values()->all(),
            'usual_deploy_seconds' => $this->usualSeconds(self::DEPLOY_WORKFLOW),
            'usual_tests_seconds'  => $this->usualSeconds(self::TESTS_WORKFLOW, 'main'),
            'test_stats'           => $this->getTestStats(),
        ];
    }

    /** @return array{days: int, runs: int, runs_per_day: float, pass_rate: float|null, average_seconds: int|null, average_tests: int|null, daily: array<int, array{day: string, passed: int, failed: int}>} */
    public function getTestStats(int $days = 14): array
    {
        $runs = CiRun::where('workflow', self::TESTS_WORKFLOW)->where('branch', 'main')
            ->where('started_at', '>=', now()->subDays($days)->startOfDay())
            ->where('status', 'completed')->whereIn('conclusion', ['success', 'failure'])
            ->get(['started_at', 'completed_at', 'conclusion', 'test_results']);

        $passed = $runs->where('conclusion', 'success');
        $tests  = $runs->map(fn (CiRun $ciRun) => $ciRun->test_results['tests'] ?? null)->filter();

        return [
            'days'            => $days,
            'runs'            => $runs->count(),
            'runs_per_day'    => round($runs->count() / $days, 1),
            'pass_rate'       => $runs->isEmpty() ? null : round($passed->count() / $runs->count() * 100, 1),
            'average_seconds' => $passed->isEmpty() ? null : (int) $passed->avg(fn (CiRun $ciRun) => $ciRun->started_at && $ciRun->completed_at ? $ciRun->started_at->diffInSeconds($ciRun->completed_at) : null),
            'average_tests'   => $tests->isEmpty() ? null : (int) $tests->avg(),
            'daily'           => collect(range($days - 1, 0))->map(function (int $daysAgo) use ($runs) {
                $day     = now()->subDays($daysAgo)->toDateString();
                $dayRuns = $runs->filter(fn (CiRun $ciRun) => $ciRun->started_at->toDateString() === $day);

                return ['day' => $day, 'passed' => $dayRuns->where('conclusion', 'success')->count(), 'failed' => $dayRuns->where('conclusion', 'failure')->count()];
            })->all(),
        ];
    }

    public function usualSeconds(string $workflow, ?string $branch = null): ?int
    {
        $seconds = CiRun::where('workflow', $workflow)->where('conclusion', 'success')
            ->when($branch, fn ($query) => $query->where('branch', $branch))
            ->whereNotNull('started_at')->whereNotNull('completed_at')
            ->orderByDesc('github_run_id')->limit(10)
            ->selectRaw('extract(epoch from completed_at - started_at) as seconds')->pluck('seconds')
            ->sort()->values();

        return $seconds->isEmpty() ? null : (int) $seconds[intdiv($seconds->count(), 2)];
    }

    /** @return array<string, mixed> */
    public function ciRunSummary(CiRun $ciRun): array
    {
        return [
            'github_run_id' => $ciRun->github_run_id,
            'workflow'      => $ciRun->workflow,
            'branch'        => $ciRun->branch,
            'head_sha'      => $ciRun->head_sha ? substr($ciRun->head_sha, 0, 10) : null,
            'head_message'  => $ciRun->head_message ? strtok($ciRun->head_message, "\n") : null,
            'actor'         => $ciRun->actor,
            'status'        => $ciRun->status,
            'conclusion'    => $ciRun->conclusion,
            'html_url'      => $ciRun->html_url,
            'started_at'    => $ciRun->started_at?->toIso8601String(),
            'completed_at'  => $ciRun->completed_at?->toIso8601String(),
            'test_counts'   => $ciRun->test_results && !($ciRun->test_results['missing'] ?? false) ? [
                'tests'   => $ciRun->test_results['tests'] ?? 0,
                'failed'  => ($ciRun->test_results['failures'] ?? 0) + ($ciRun->test_results['errors'] ?? 0),
                'skipped' => $ciRun->test_results['skipped'] ?? 0,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function ciRunDetail(CiRun $ciRun): array
    {
        $tasks = [];
        $total = null;
        foreach ($ciRun->deploy_tasks as $event) {
            $task          = $tasks[$event['task']] ?? ['task' => $event['task'], 'state' => 'start', 'started_at' => $event['at'], 'finished_at' => null, 'hosts' => [], 'running' => 0, 'failed' => false];
            $host          = self::DEPLOY_HOST_NAMES[$event['host'] ?? ''] ?? ($event['host'] ?? null);
            $task['hosts'] = collect([...$task['hosts'], $host])->filter()->unique()->sort()->values()->all();
            if ($event['state'] === 'start') {
                $task['running']++;
            } else {
                $task['running']     = max(0, $task['running'] - 1);
                $task['failed']      = $task['failed'] || $event['state'] === 'failed';
                $task['finished_at'] = $event['at'];
            }
            $task['state']         = $task['failed'] ? 'failed' : ($task['running'] > 0 ? 'start' : 'done');
            $tasks[$event['task']] = $task;
            $total                 = $event['total'] ?? $total;
        }
        $isFinished = $ciRun->status === 'completed';
        $tasks      = array_map(fn (array $task) => [...array_diff_key($task, ['running' => true, 'failed' => true]), 'state' => $isFinished && $task['state'] === 'start' ? 'failed' : $task['state']], $tasks);

        $jobs = collect($ciRun->jobs)->sortBy('started_at')->values()->all();

        return [
            ...$this->ciRunSummary($ciRun),
            'jobs'         => $jobs,
            'deploy_tasks' => array_values($tasks),
            'deploy_total' => $total,
            'failed_tests' => $ciRun->test_results['failed'] ?? [],
            'deploy_done'  => count(array_filter($tasks, fn (array $task) => $task['state'] === 'done')),
        ];
    }

    public function getBreadcrumbs(string $section = 'servers'): array
    {
        $crumb = fn (string $route, string $label) => ['type' => 'simple', 'simple' => ['route' => ['name' => $route, 'parameters' => []], 'label' => $label]];

        return array_merge(
            ShowGroupDashboard::make()->getBreadcrumbs(),
            [
                $crumb('grp.devops.servers.index', __('Devops')),
                $crumb(self::sections()[$section]['route'], self::sections()[$section]['label']),
            ]
        );
    }
}
