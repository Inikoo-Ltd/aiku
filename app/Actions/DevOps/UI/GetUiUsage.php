<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps\UI;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GetUiUsage
{
    public const array RANGES = [1, 7, 30, 90];

    public const int CACHE_SECONDS = 120;

    public const string MODULE = "case when split_part(route, '.', 2) <> 'org' then split_part(route, '.', 2) when split_part(route, '.', 4) = 'show' and split_part(route, '.', 5) <> '' then split_part(route, '.', 3) || '.' || split_part(route, '.', 5) else split_part(route, '.', 3) end";

    public static function range(mixed $range): int
    {
        return in_array((int) $range, self::RANGES, true) ? (int) $range : 30;
    }

    /**
     * @param  list<int>  $compareUserIds
     * @return array<string, mixed>
     */
    public function report(int $days, array $compareUserIds = [], string $timezone = 'UTC'): array
    {
        return [
            ...Cache::remember("devops-ui-usage-$days", self::CACHE_SECONDS, fn () => $this->build($days)),
            'calendar' => Cache::remember('devops-ui-usage-calendar', self::CACHE_SECONDS, fn () => $this->calendar()),
            'hours'    => Cache::remember("devops-ui-usage-hours-$days-$timezone", self::CACHE_SECONDS, fn () => $this->hourly($days, $timezone)),
            'hoursUtc' => $timezone === 'UTC' ? null : Cache::remember("devops-ui-usage-hours-$days-UTC", self::CACHE_SECONDS, fn () => $this->hourly($days, 'UTC')),
            ...$this->details($days, $compareUserIds),
        ];
    }

    /** @return array{from: string, to: string, since: string|null, days: list<array{date: string, users: int, seconds: int, clicks: int}>} */
    public function calendar(): array
    {
        $to   = today();
        $from = $to->copy()->subYear()->addDay()->startOfWeek();

        return [
            'from'  => $from->toDateString(),
            'to'    => $to->toDateString(),
            'since' => DB::table('ui_usage')->min('date'),
            'days'  => $this->rows($from->toDateString(), $to->toDateString())->groupBy('date')->orderBy('date')
                ->selectRaw("date, count(distinct user_id) as users, sum(seconds) as seconds, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks")
                ->get()->map(fn (object $row) => [
                    'date'    => Carbon::parse($row->date)->toDateString(),
                    'users'   => (int) $row->users,
                    'seconds' => (int) $row->seconds,
                    'clicks'  => (int) $row->clicks,
                ])->all(),
        ];
    }

    /** @return array{timezone: string, since: string|null, cells: list<array{day: int, hour: int, seconds: float, users: float, clicks: float}>} */
    public function hourly(int $days, string $timezone, ?int $userId = null): array
    {
        $local = "hour at time zone 'UTC' at time zone ?";
        $since = DB::table('ui_usage_hours')->selectRaw("min($local)::date as since", [$timezone])->value('since');

        if (! $since) {
            return ['timezone' => $timezone, 'since' => null, 'cells' => []];
        }

        $today = now($timezone)->startOfDay();
        $from  = $today->copy()->subDays($days - 1)->max(Carbon::parse($since, $timezone));

        $now    = now($timezone);
        $counts = array_fill(1, 7, array_fill(0, 24, 0));
        for ($day = $from->copy(); $day->lte($today); $day->addDay()) {
            $lastHour = $day->eq($today) ? $now->hour : 23;
            for ($hour = 0; $hour <= $lastHour; $hour++) {
                $counts[$day->isoWeekday()][$hour]++;
            }
        }

        return [
            'timezone' => $timezone,
            'since'    => Carbon::parse($since)->toDateString(),
            'cells'    => DB::table('ui_usage_hours')
                ->when($userId, fn (Builder $query) => $query->where('user_id', $userId))
                ->where('hour', '>=', $from->copy()->utc()->toDateTimeString())
                ->where('hour', '<=', $now->copy()->utc()->toDateTimeString())
                ->groupByRaw('1, 2')
                ->selectRaw("extract(isodow from $local)::int as day, extract(hour from $local)::int as hour, sum(seconds) as seconds, count(*) as users, sum(clicks) as clicks", [$timezone, $timezone])
                ->get()
                ->map(fn (object $row) => [
                    'day'     => (int) $row->day,
                    'hour'    => (int) $row->hour,
                    'seconds' => round($row->seconds / max(1, $counts[$row->day][$row->hour]), 1),
                    'users'   => round($row->users / max(1, $counts[$row->day][$row->hour]), 1),
                    'clicks'  => round($row->clicks / max(1, $counts[$row->day][$row->hour]), 1),
                ])->all(),
        ];
    }

    /**
     * @param  list<int>  $compareUserIds
     * @return array{compare: list<array<string, mixed>>|null}
     */
    public function details(int $days, array $compareUserIds): array
    {
        [$from, $to] = $this->period($days);

        return [
            'compare' => count($compareUserIds) === 2 ? array_map(fn (int $userId) => $this->person($userId, $from, $to), $compareUserIds) : null,
        ];
    }

    /** @return array{0: string, 1: string} */
    public function period(int $days, int $periodsBack = 0): array
    {
        $to = today()->subDays($days * $periodsBack);

        // ponytail: ui_usage is kept per day, so the 24 h range reads today and yesterday for modules, pages, people and clicks; totals and the chart come hour by hour from ui_usage_hours
        return [$to->copy()->subDays(max(2, $days) - 1)->toDateString(), $to->toDateString()];
    }

    /** @param  array{module?: string, route?: string, user_id?: int, element?: string}  $scope */
    public function rows(string $from, string $to, array $scope = []): Builder
    {
        return DB::table('ui_usage')->whereBetween('date', [$from, $to])
            ->when(isset($scope['module']), fn (Builder $query) => $query->whereRaw(self::MODULE.' = ?', [$scope['module']]))
            ->when(isset($scope['route']), fn (Builder $query) => $query->where('route', $scope['route']))
            ->when(isset($scope['user_id']), fn (Builder $query) => $query->where('ui_usage.user_id', $scope['user_id']))
            ->when(isset($scope['element']), fn (Builder $query) => $query->where('element', $scope['element']));
    }

    public const array DETAIL_KEYS = [
        'module'  => '/\A[A-Za-z0-9_\-]{1,60}(\.[A-Za-z0-9_\-]{1,60})?\z/',
        'page'    => '/\A[A-Za-z0-9_.\-]{1,150}\z/',
        'person'  => '/\A[1-9][0-9]{0,9}\z/',
        'element' => '/\A[A-Za-z0-9_.:\-]{1,160}\z/',
    ];

    public const int DETAIL_ROWS = 100;

    /** @return array<string, mixed>|null */
    public function detail(string $kind, string $key, int $days, string $timezone = 'UTC'): ?array
    {
        if (! isset(self::DETAIL_KEYS[$kind]) || ! preg_match(self::DETAIL_KEYS[$kind], $key)) {
            return null;
        }

        return Cache::remember("devops-ui-usage-detail-$kind-$key-$days-$timezone", self::CACHE_SECONDS, function () use ($kind, $key, $days, $timezone) {
            [$from, $to] = $this->period($days);
            $scope       = match ($kind) {
                'module'  => ['module' => $key],
                'page'    => ['route' => $key],
                'person'  => ['user_id' => (int) $key],
                'element' => ['element' => $key],
            };
            $user = $kind === 'person' ? DB::table('users')->where('id', (int) $key)->first(['username', 'contact_name']) : null;

            return [
                'kind'   => $kind,
                'key'    => $key,
                'days'   => $days,
                'name'   => $kind === 'person' ? ($user?->contact_name ?: $user?->username ?: '#'.$key) : $key,
                'totals' => array_map('intval', (array) $this->rows($from, $to, $scope)
                    ->selectRaw("count(distinct user_id) as users, coalesce(sum(seconds), 0) as seconds, coalesce(sum(views), 0) as views, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks, count(distinct date) as days")->first()),
                'daily'  => $this->daily($from, $to, $scope),
                ...($kind === 'person' ? ['modules' => $this->scopedModules($from, $to, $scope), 'hours' => $this->hourly($days, $timezone, (int) $key), 'hoursUtc' => $timezone === 'UTC' ? null : $this->hourly($days, 'UTC', (int) $key)] : []),
                ...($kind === 'page' ? [] : ['pages' => $this->scopedPages($from, $to, $scope)]),
                ...($kind === 'person' ? [] : ['people' => $this->scopedPeople($from, $to, $scope)]),
                ...($kind === 'element' ? [] : ['elements' => $this->elements($from, $to, $scope, self::DETAIL_ROWS)]),
            ];
        });
    }

    /** @return list<array{module: string, users: int, seconds: int, views: int, clicks: int}> */
    public function scopedModules(string $from, string $to, array $scope): array
    {
        return $this->rows($from, $to, $scope)->groupByRaw(self::MODULE)->orderByRaw('sum(seconds) desc, sum(views) desc')
            ->selectRaw(self::MODULE." as module, count(distinct user_id) as users, sum(seconds) as seconds, sum(views) as views, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks")
            ->get()->map(fn (object $row) => ['module' => $row->module, 'users' => (int) $row->users, 'seconds' => (int) $row->seconds, 'views' => (int) $row->views, 'clicks' => (int) $row->clicks])->all();
    }

    /** @return list<array{route: string, module: string, users: int, views: int, seconds: int, clicks: int}> */
    public function scopedPages(string $from, string $to, array $scope): array
    {
        return $this->rows($from, $to, $scope)->groupBy('route')
            ->orderByRaw("sum(seconds) desc, sum(clicks) filter (where element <> '') desc nulls last, sum(views) desc")->limit(self::DETAIL_ROWS)
            ->selectRaw(self::MODULE." as module, route, count(distinct user_id) as users, sum(views) as views, sum(seconds) as seconds, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks")
            ->get()->map(fn (object $row) => ['route' => $row->route, 'module' => $row->module, 'users' => (int) $row->users, 'views' => (int) $row->views, 'seconds' => (int) $row->seconds, 'clicks' => (int) $row->clicks])->all();
    }

    /** @return list<array{user_id: int, name: string, seconds: int, views: int, clicks: int, days: int}> */
    public function scopedPeople(string $from, string $to, array $scope): array
    {
        return $this->rows($from, $to, $scope)->leftJoin('users', 'users.id', '=', 'ui_usage.user_id')
            ->groupBy('ui_usage.user_id', 'users.username', 'users.contact_name')
            ->orderByRaw("sum(seconds) desc, sum(clicks) filter (where element <> '') desc nulls last")->limit(self::DETAIL_ROWS)
            ->selectRaw("ui_usage.user_id, users.username, users.contact_name, sum(seconds) as seconds, sum(views) as views, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks, count(distinct date) as days")
            ->get()->map(fn (object $row) => [
                'user_id' => (int) $row->user_id,
                'name'    => $row->contact_name ?: $row->username ?: '#'.$row->user_id,
                'seconds' => (int) $row->seconds,
                'views'   => (int) $row->views,
                'clicks'  => (int) $row->clicks,
                'days'    => (int) $row->days,
            ])->all();
    }

    public const int ELEMENT_ROWS = 500;

    /** @return list<array{element: string, clicks: int, users: int, pages: int}> */
    public function elements(string $from, string $to, array $scope = [], int $limit = self::ELEMENT_ROWS): array
    {
        return $this->rows($from, $to, $scope)->where('element', '<>', '')->groupBy('element')
            ->orderByRaw('sum(clicks) desc, element')->limit($limit)
            ->selectRaw('element, sum(clicks) as clicks, count(distinct user_id) as users, count(distinct route) as pages')
            ->get()->map(fn (object $row) => ['element' => $row->element, 'clicks' => (int) $row->clicks, 'users' => (int) $row->users, 'pages' => (int) $row->pages])->all();
    }

    /** @return array<string, mixed> */
    public function build(int $days): array
    {
        [$from, $to]         = $this->period($days);
        [$previousFrom, $previousTo] = $this->period($days, 1);

        $modules         = $this->modules($from, $to);
        $dataSince       = DB::table('ui_usage')->min('date');
        $hasPrevious     = $days > 1 && $dataSince && $dataSince <= $previousFrom;
        $previousModules = ($hasPrevious ? $this->modules($previousFrom, $previousTo) : collect())->keyBy('module');

        return [
            'days'      => $days,
            'from'      => $from,
            'to'        => $to,
            'dataSince' => $dataSince,
            'totals'    => $this->totals($from, $to, $modules),
            'previous'  => $hasPrevious ? $this->totals($previousFrom, $previousTo, $previousModules->values()) : ['users' => 0, 'seconds' => 0, 'views' => 0, 'clicks' => 0, 'busiest_module' => null],
            'modules'   => [
                ...$modules->map(fn (array $module) => [...$module, 'previous_seconds' => $previousModules[$module['module']]['seconds'] ?? null])->all(),
                ...collect($this->appModules())->diff($modules->pluck('module'))->map(fn (string $module) => ['module' => $module, 'users' => 0, 'seconds' => 0, 'views' => 0, 'clicks' => 0, 'previous_seconds' => $previousModules[$module]['seconds'] ?? null])->values()->all(),
            ],
            'daily'     => $this->daily($from, $to),
            'pages'     => $this->pages($from, $to, $days),
            'people'    => $this->people($from, $to),
            'elements'  => $this->elements($from, $to),
            ...($days === 1 ? $this->lastHours($modules) : []),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $modules
     * @return array{totals: array<string, mixed>, previous: array<string, mixed>, daily: list<array{date: string, users: int, seconds: int, clicks: int}>}
     */
    public function lastHours(Collection $modules): array
    {
        $last  = now('UTC')->startOfHour();
        $first = $last->copy()->subHours(23);
        $hours = fn (Carbon $from, Carbon $to) => DB::table('ui_usage_hours')->whereBetween('hour', [$from->toDateTimeString(), $to->toDateTimeString()]);
        $sums  = fn (Carbon $from, Carbon $to) => array_map('intval', (array) $hours($from, $to)
            ->selectRaw('count(distinct user_id) as users, coalesce(sum(seconds), 0) as seconds, coalesce(sum(views), 0) as views, coalesce(sum(clicks), 0) as clicks')->first());

        $rows = $hours($first, $last)->groupBy('hour')
            ->selectRaw('hour, count(*) as users, sum(seconds) as seconds, sum(clicks) as clicks')
            ->get()->keyBy(fn (object $row) => Carbon::parse($row->hour, 'UTC')->toDateTimeString());

        $daily = [];
        for ($hour = $first->copy(); $hour->lte($last); $hour->addHour()) {
            $row     = $rows[$hour->toDateTimeString()] ?? null;
            $daily[] = ['date' => $hour->toIso8601ZuluString(), 'users' => (int) ($row->users ?? 0), 'seconds' => (int) ($row->seconds ?? 0), 'clicks' => (int) ($row->clicks ?? 0)];
        }

        return [
            'totals'   => [...$sums($first, $last), 'busiest_module' => $modules->first()['module'] ?? null],
            'previous' => [...$sums($first->copy()->subHours(24), $first->copy()->subHour()), 'busiest_module' => null],
            'daily'    => $daily,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $modules
     * @return array{users: int, seconds: int, views: int, clicks: int, busiest_module: string|null}
     */
    public function totals(string $from, string $to, Collection $modules): array
    {
        $totals = $this->rows($from, $to)
            ->selectRaw("count(distinct user_id) as users, coalesce(sum(seconds), 0) as seconds, coalesce(sum(views), 0) as views, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks")
            ->first();

        return [
            'users'          => (int) $totals->users,
            'seconds'        => (int) $totals->seconds,
            'views'          => (int) $totals->views,
            'clicks'         => (int) $totals->clicks,
            'busiest_module' => $modules->first()['module'] ?? null,
        ];
    }

    public const array NOT_MODULES = ['api', 'json', 'models', 'media', 'helpers', 'show'];

    /** @return list<string> */
    public function appModules(): array
    {
        // ponytail: a module is any grp page route (a parent-scoped org.X.show.Y route counts as the section X.Y) (an action with htmlResponse) grouped like MODULE; NOT_MODULES drops the non-page prefixes
        return collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'grp.') && in_array('GET', $route->methods(), true) && method_exists((string) $route->getControllerClass(), 'htmlResponse'))
            ->map(function ($route) {
                $parts = explode('.', $route->getName());

                if ($parts[1] !== 'org') {
                    return $parts[1];
                }

                return ($parts[3] ?? '') === 'show' && ($parts[4] ?? '') !== '' ? $parts[2].'.'.$parts[4] : ($parts[2] ?? '');
            })
            ->reject(fn (string $module) => $module === '' || in_array(explode('.', $module)[0], self::NOT_MODULES, true))
            ->unique()->sort()->values()->all();
    }

    /** @return Collection<int, array{module: string, users: int, seconds: int, views: int, clicks: int}> */
    public function modules(string $from, string $to): Collection
    {
        return $this->rows($from, $to)
            ->groupByRaw(self::MODULE)
            ->orderByRaw('sum(seconds) desc, sum(views) desc')
            ->selectRaw(self::MODULE." as module, count(distinct user_id) as users, sum(seconds) as seconds, sum(views) as views, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks")
            ->get()
            ->map(fn (object $row) => ['module' => $row->module, 'users' => (int) $row->users, 'seconds' => (int) $row->seconds, 'views' => (int) $row->views, 'clicks' => (int) $row->clicks]);
    }

    /** @return list<array{date: string, users: int, seconds: int, clicks: int}> */
    public function daily(string $from, string $to, array $scope = []): array
    {
        $daily = $this->rows($from, $to, $scope)->groupBy('date')
            ->selectRaw("date, count(distinct user_id) as users, sum(seconds) as seconds, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks")
            ->get()->keyBy(fn (object $row) => Carbon::parse($row->date)->toDateString());

        $days = [];
        for ($day = Carbon::parse($from); $day->lte(Carbon::parse($to)); $day->addDay()) {
            $date   = $day->toDateString();
            $days[] = ['date' => $date, 'users' => (int) ($daily[$date]->users ?? 0), 'seconds' => (int) ($daily[$date]->seconds ?? 0), 'clicks' => (int) ($daily[$date]->clicks ?? 0)];
        }

        return $days;
    }

    /** @return list<array<string, mixed>> */
    public function pages(string $from, string $to, int $days): array
    {
        $pages = $this->rows($from, $to)->groupBy('route')
            ->orderByRaw('sum(seconds) desc, sum(views) desc')->limit(500)
            ->selectRaw(self::MODULE." as module, route, count(distinct user_id) as users, sum(views) as views, sum(seconds) as seconds, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks")
            ->get();

        $serverTimes = rescue(fn () => $this->serverTimes($pages->pluck('route')->all(), $days), [], false);

        return $pages->map(fn (object $row) => [
            'route'   => $row->route,
            'module'  => $row->module,
            'users'   => (int) $row->users,
            'views'   => (int) $row->views,
            'seconds' => (int) $row->seconds,
            'clicks'  => (int) $row->clicks,
            'p95'     => $serverTimes[$row->route]['p95'] ?? null,
            'avg'     => $serverTimes[$row->route]['avg'] ?? null,
        ])->all();
    }

    /**
     * @param  list<string>  $routes
     * @return array<string, array{p95: int, avg: int}>
     */
    public function serverTimes(array $routes, int $days): array
    {
        if (! $routes) {
            return [];
        }

        $telemetry = app(GetNightOwlTelemetry::class);
        $db        = $telemetry->db();

        return $db->table('nightowl_request_daily_rollups as rollup')
            ->joinSub(
                $db->table('nightowl_dict_route')->whereIn('name', $routes)->distinct()->select('name', 'path', 'methods'),
                'route',
                fn ($join) => $join->on('route.path', '=', 'rollup.route_path')->on('route.methods', '=', 'rollup.route_methods')
            )
            ->where('rollup.bucket_start', '>=', today()->subDays($days - 1)->toDateTimeString())
            ->groupBy('route.name')
            ->selectRaw("route.name, sum(call_count) as calls, sum(total_duration) as total_duration, max(max_duration) as max_duration, {$telemetry->histogramSums()}")
            ->get()
            ->mapWithKeys(fn (object $row) => [$row->name => collect($telemetry->withPercentiles($row))->only(['p95', 'avg'])->all()])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    public function people(string $from, string $to): array
    {
        $topModules = $this->rows($from, $to)->groupBy('user_id')->groupByRaw(self::MODULE)
            ->selectRaw('distinct on (user_id) user_id, '.self::MODULE.' as module')
            ->orderBy('user_id')->orderByRaw('sum(seconds) desc');

        $employeeUsers = DB::table('employees')->whereNotNull('user_id')->select('user_id', 'id as employee_id')
            ->union(DB::table('user_has_models')->where('model_type', 'Employee')->select('user_id', 'model_id as employee_id'));

        $employeeDepartments = DB::query()->fromSub($employeeUsers, 'employee_users')
            ->join('employees', 'employees.id', '=', 'employee_users.employee_id')
            ->join('organisations', 'organisations.id', '=', 'employees.organisation_id')
            ->whereNull('employees.deleted_at')
            ->selectRaw("employee_users.user_id, employees.state, coalesce(employees.department, case when organisations.type = 'agent' then organisations.name end) as department");

        $guestDepartments = DB::table('user_has_models')->where('user_has_models.model_type', 'Guest')
            ->join('guests', 'guests.id', '=', 'user_has_models.model_id')->whereNull('guests.deleted_at')
            ->selectRaw("user_has_models.user_id, 'working' as state, guests.data->>'department' as department");

        $departments = DB::query()->fromSub($employeeDepartments->unionAll($guestDepartments), 'user_departments')->groupBy('user_id')
            ->selectRaw("user_id, coalesce(string_agg(distinct department, ', ') filter (where state = 'working'), string_agg(distinct department, ', ')) as department");

        return $this->rows($from, $to)
            ->leftJoin('users', 'users.id', '=', 'ui_usage.user_id')
            ->leftJoinSub($topModules, 'top_module', 'top_module.user_id', '=', 'ui_usage.user_id')
            ->leftJoinSub($departments, 'department', 'department.user_id', '=', 'ui_usage.user_id')
            ->groupBy('ui_usage.user_id', 'users.username', 'users.contact_name', 'top_module.module', 'department.department')
            ->orderByRaw('sum(seconds) desc')
            ->selectRaw("ui_usage.user_id, users.username, users.contact_name, top_module.module as top_module, department.department, sum(seconds) as seconds, sum(views) as views, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks, count(distinct route) filter (where element = '') as pages, count(distinct date) as days")
            ->get()
            ->map(fn (object $row) => [
                'user_id'    => (int) $row->user_id,
                'name'       => $row->contact_name ?: $row->username ?: '#'.$row->user_id,
                'username'   => $row->username,
                'top_module' => $row->top_module,
                'department' => $row->department,
                'seconds'    => (int) $row->seconds,
                'views'      => (int) $row->views,
                'clicks'     => (int) $row->clicks,
                'pages'      => (int) $row->pages,
                'days'       => (int) $row->days,
            ])->all();
    }

    /** @return array<string, mixed> */
    public function person(int $userId, string $from, string $to): array
    {
        $rows = fn () => $this->rows($from, $to)->where('user_id', $userId);
        $user = DB::table('users')->where('id', $userId)->first(['username', 'contact_name']);

        return [
            'user_id' => $userId,
            'name'    => $user?->contact_name ?: $user?->username ?: '#'.$userId,
            ...array_map('intval', (array) $rows()->selectRaw("coalesce(sum(seconds), 0) as seconds, coalesce(sum(views), 0) as views, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks, count(distinct date) as days")->first()),
            'modules' => $rows()->groupByRaw(self::MODULE)->orderByRaw('sum(seconds) desc')
                ->selectRaw(self::MODULE.' as module, sum(seconds) as seconds')
                ->get()->map(fn (object $row) => ['module' => $row->module, 'seconds' => (int) $row->seconds])->all(),
            'pages'   => $rows()->groupBy('route')->orderByRaw('sum(seconds) desc, sum(views) desc')->limit(10)
                ->selectRaw("route, sum(seconds) as seconds, sum(views) as views, coalesce(sum(clicks) filter (where element <> ''), 0) as clicks")
                ->get()->map(fn (object $row) => ['route' => $row->route, 'seconds' => (int) $row->seconds, 'views' => (int) $row->views, 'clicks' => (int) $row->clicks])->all(),
        ];
    }
}
