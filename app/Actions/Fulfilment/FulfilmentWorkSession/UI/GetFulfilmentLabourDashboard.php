<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentWorkSession\UI;

use App\Actions\Inventory\WarehouseTeam\UI\GetWarehouseTeamDashboard;
use App\Enums\Fulfilment\FulfilmentWorkSession\FulfilmentWorkSessionActivityEnum;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentWorkSession;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What fulfilment takes from the warehouse (HELP-5242): who is on fulfilment work now, and for a period the hours,
 * the people and the share of their clocked time, split by person, activity and customer, beside the period before.
 * A session belongs to the day it started. Everything is worked out on read: hours follow the clockings.
 */
class GetFulfilmentLabourDashboard
{
    use AsObject;

    private const int TREND_DAYS = 30;

    private Fulfilment $fulfilment;

    private string $timezone;

    private Carbon $today;

    private const int LONGEST_RANGE_DAYS = 366;

    /**
     * $from and $to (Y-m-d, in the organisation's time zone) replace the period when both are given and make sense.
     */
    public function handle(Fulfilment $fulfilment, string $period, ?string $customFrom = null, ?string $customTo = null): array
    {
        $this->fulfilment = $fulfilment;
        $this->timezone   = $fulfilment->organisation->timezone->name ?? 'UTC';
        $now              = Carbon::now($this->timezone);
        $this->today      = $now->copy()->startOfDay();

        $customBounds                = $this->customBounds($customFrom, $customTo);
        $period                      = $customBounds ? 'custom' : $period;
        [$from, $to]                 = $customBounds ?? GetWarehouseTeamDashboard::periodBounds($period, $this->today);
        $days                        = (int) $from->diffInDays($to) + 1;
        [$previousFrom, $previousTo] = [$from->copy()->subDays($days), $from->copy()->subDay()];

        $current  = $this->figures($from, $to);
        $previous = $this->figures($previousFrom, $previousTo);

        $kpi = fn (string $key) => ['value' => $current[$key], 'previous' => $previous[$key]];

        return [
            'period'       => $period,
            'from'         => $from->toDateString(),
            'to'           => $to->toDateString(),
            'timezone'     => $this->timezone,
            'now'          => $now->toIso8601String(),
            'working_now'  => $this->workingNow(),
            'left_running' => $this->leftRunning(),
            'kpis'         => [
                'seconds' => $kpi('seconds'),
                'people'  => $kpi('people'),
                'share'   => $kpi('share'),
            ],
            'people'       => $current['by_person'],
            'activities'   => $current['by_activity'],
            'customers'    => $current['by_customer'],
            'daily'        => $this->daily(),
            'has_sessions' => FulfilmentWorkSession::where('fulfilment_id', $fulfilment->id)->exists(),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function customBounds(?string $from, ?string $to): ?array
    {
        if (!$from || !$to || !Carbon::canBeCreatedFromFormat($from, 'Y-m-d') || !Carbon::canBeCreatedFromFormat($to, 'Y-m-d')) {
            return null;
        }

        $from = Carbon::createFromFormat('!Y-m-d', $from, $this->timezone);
        $to   = Carbon::createFromFormat('!Y-m-d', $to, $this->timezone);

        if ($from->greaterThan($to) || $to->greaterThan($this->today) || $from->diffInDays($to) > self::LONGEST_RANGE_DAYS) {
            return null;
        }

        return [$from, $to];
    }

    private function sessions(Carbon $from, Carbon $to): Builder
    {
        return DB::table('fulfilment_work_sessions')
            ->where('fulfilment_work_sessions.fulfilment_id', $this->fulfilment->id)
            ->whereBetween('fulfilment_work_sessions.started_at', [$from->copy()->startOfDay()->utc(), $to->copy()->endOfDay()->utc()]);
    }

    /**
     * @return array{seconds: int, people: int, share: float|null, by_person: Collection, by_activity: Collection, by_customer: Collection}
     */
    private function figures(Carbon $from, Carbon $to): array
    {
        $rows = $this->sessions($from, $to)
            ->join('employees', 'employees.id', '=', 'fulfilment_work_sessions.employee_id')
            ->leftJoin('fulfilment_customers', 'fulfilment_customers.id', '=', 'fulfilment_work_sessions.fulfilment_customer_id')
            ->leftJoin('customers', 'customers.id', '=', 'fulfilment_customers.customer_id')
            ->select([
                'fulfilment_work_sessions.employee_id',
                'fulfilment_work_sessions.activity',
                'fulfilment_work_sessions.fulfilment_customer_id',
                'fulfilment_work_sessions.recurring_bill_transaction_id',
                'employees.contact_name as employee_name',
                'customers.name as customer_name',
                'fulfilment_customers.slug as fulfilment_customer_slug',
            ])
            ->selectRaw(FulfilmentWorkSession::SECONDS_SQL.' as seconds')
            ->get();

        $clocked = $this->clockedSeconds($rows->pluck('employee_id')->unique()->all(), $from, $to);
        $seconds = (int) $rows->sum('seconds');
        $labels  = FulfilmentWorkSessionActivityEnum::labels();

        return [
            'seconds'     => $seconds,
            'people'      => $rows->pluck('employee_id')->unique()->count(),
            'share'       => self::share($seconds, (int) $clocked->sum()),
            'by_person'   => $rows->groupBy('employee_id')->map(fn (Collection $sessions, int $employeeId) => [
                'id'              => $employeeId,
                'name'            => $sessions->first()->employee_name,
                'seconds'         => (int) $sessions->sum('seconds'),
                'clocked_seconds' => (int) ($clocked[$employeeId] ?? 0),
                'share'           => self::share((int) $sessions->sum('seconds'), (int) ($clocked[$employeeId] ?? 0)),
                'sessions'        => $sessions->count(),
            ])->sortByDesc('seconds')->values(),
            'by_activity' => $rows->groupBy('activity')->map(fn (Collection $sessions, string $activity) => [
                'activity' => $activity,
                'label'    => $labels[$activity] ?? $activity,
                'seconds'  => (int) $sessions->sum('seconds'),
                'people'   => $sessions->pluck('employee_id')->unique()->count(),
            ])->sortByDesc('seconds')->values(),
            'by_customer' => $rows->groupBy(fn ($session) => $session->fulfilment_customer_id ?? 0)->map(fn (Collection $sessions, int $fulfilmentCustomerId) => [
                'id'      => $fulfilmentCustomerId ?: null,
                'name'    => $sessions->first()->customer_name,
                'slug'    => $sessions->first()->fulfilment_customer_slug,
                'seconds'         => (int) $sessions->sum('seconds'),
                'charged_seconds' => (int) $sessions->whereNotNull('recurring_bill_transaction_id')->sum('seconds'),
                'people'          => $sessions->pluck('employee_id')->unique()->count(),
            ])->sortByDesc('seconds')->values(),
        ];
    }

    private static function share(int $seconds, int $clockedSeconds): ?float
    {
        return $clockedSeconds > 0 ? min(100, round($seconds / $clockedSeconds * 100, 1)) : null;
    }

    /**
     * Seconds on the clock per employee for clock-ins of the period, by the rule the hours of a session follow:
     * overlapping clockings count once, a clock-in never closed runs to now for 18 hours and counts nothing after.
     *
     * @param  array<int>  $employeeIds
     * @return Collection<int, int>
     */
    private function clockedSeconds(array $employeeIds, Carbon $from, Carbon $to): Collection
    {
        if (!$employeeIds) {
            return collect();
        }

        $clockings = DB::table('time_trackers')
            ->where('subject_type', 'Employee')
            ->whereIn('subject_id', $employeeIds)
            ->whereNull('deleted_at')
            ->whereBetween('starts_at', [$from->copy()->startOfDay()->utc(), $to->copy()->endOfDay()->utc()])
            ->whereRaw(FulfilmentWorkSession::CLOCKED_UNTIL_SQL.' > time_trackers.starts_at')
            ->groupBy('subject_id')
            ->selectRaw('subject_id, UNNEST(RANGE_AGG(TSTZRANGE(time_trackers.starts_at, '.FulfilmentWorkSession::CLOCKED_UNTIL_SQL.'))) as clocked');

        return DB::query()->fromSub($clockings, 'clockings')
            ->groupBy('subject_id')
            ->selectRaw('subject_id, SUM(EXTRACT(EPOCH FROM (UPPER(clocked) - LOWER(clocked))))::int as seconds')
            ->pluck('seconds', 'subject_id');
    }

    private function workingNow(): Collection
    {
        return DB::table('fulfilment_work_sessions')
            ->where('fulfilment_work_sessions.fulfilment_id', $this->fulfilment->id)
            ->whereNull('fulfilment_work_sessions.ended_at')
            ->join('employees', 'employees.id', '=', 'fulfilment_work_sessions.employee_id')
            ->leftJoin('fulfilment_customers', 'fulfilment_customers.id', '=', 'fulfilment_work_sessions.fulfilment_customer_id')
            ->leftJoin('customers', 'customers.id', '=', 'fulfilment_customers.customer_id')
            ->orderBy('fulfilment_work_sessions.started_at')
            ->select([
                'fulfilment_work_sessions.id',
                'fulfilment_work_sessions.employee_id',
                'fulfilment_work_sessions.activity',
                'fulfilment_work_sessions.fulfilment_customer_id',
                'fulfilment_work_sessions.started_at',
                'fulfilment_work_sessions.note',
                'employees.contact_name as employee_name',
                'customers.name as customer_name',
            ])
            ->selectRaw(self::isClockedInSql().' as is_clocked_in')
            ->get()
            ->map(fn ($session) => [
                'id'                     => $session->id,
                'employee_id'            => $session->employee_id,
                'employee_name'          => $session->employee_name,
                'activity'               => $session->activity,
                'activity_label'         => FulfilmentWorkSessionActivityEnum::labels()[$session->activity] ?? $session->activity,
                'fulfilment_customer_id' => $session->fulfilment_customer_id,
                'customer_name'          => $session->customer_name,
                'started_at'             => Carbon::parse($session->started_at)->toIso8601String(),
                'ended_at'               => null,
                'note'                   => $session->note,
                'is_clocked_in'          => (bool) $session->is_clocked_in,
            ]);
    }

    public static function isClockedInSql(string $employeeIdColumn = 'employees.id'): string
    {
        return "EXISTS (SELECT 1 FROM time_trackers WHERE time_trackers.subject_type = 'Employee' AND time_trackers.subject_id = $employeeIdColumn AND time_trackers.ends_at IS NULL AND time_trackers.deleted_at IS NULL AND time_trackers.starts_at >= ".FulfilmentWorkSession::OPEN_CLOCKING_SINCE_SQL.')';
    }

    private function leftRunning(): Collection
    {
        return FulfilmentWorkSession::where('fulfilment_id', $this->fulfilment->id)
            ->whereNotNull('left_running_at')
            ->with(['employee:id,contact_name', 'fulfilmentCustomer.customer:id,name'])
            ->latest('started_at')
            ->limit(20)
            ->get()
            ->map(fn (FulfilmentWorkSession $session) => [
                'id'                     => $session->id,
                'employee_id'            => $session->employee_id,
                'employee_name'          => $session->employee->contact_name,
                'activity'               => $session->activity->value,
                'activity_label'         => FulfilmentWorkSessionActivityEnum::labels()[$session->activity->value],
                'fulfilment_customer_id' => $session->fulfilment_customer_id,
                'customer_name'          => $session->fulfilmentCustomer?->customer?->name,
                'started_at'             => $session->started_at->toIso8601String(),
                'ended_at'               => $session->ended_at?->toIso8601String(),
                'note'                   => $session->note,
            ]);
    }

    /**
     * @return array{days: array<string>, hours: array<float>, people: array<int>}
     */
    private function daily(): array
    {
        $from = $this->today->copy()->subDays(self::TREND_DAYS - 1);

        $byDay = $this->sessions($from, $this->today)
            ->selectRaw('(fulfilment_work_sessions.started_at AT TIME ZONE ?)::date as day', [$this->timezone])
            ->selectRaw('SUM('.FulfilmentWorkSession::SECONDS_SQL.') as seconds')
            ->selectRaw('COUNT(DISTINCT fulfilment_work_sessions.employee_id) as people')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $days = collect(range(0, self::TREND_DAYS - 1))->map(fn (int $offset) => $from->copy()->addDays($offset)->toDateString());

        return [
            'days'   => $days->all(),
            'hours'  => $days->map(fn (string $day) => round((int) ($byDay[$day]->seconds ?? 0) / 3600, 1))->all(),
            'people' => $days->map(fn (string $day) => (int) ($byDay[$day]->people ?? 0))->all(),
        ];
    }
}
