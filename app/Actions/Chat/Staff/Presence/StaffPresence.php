<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 19:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Presence;

use App\Actions\Chat\Staff\Slack\ResolveSlackEmoji;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\HumanResources\Leave\LeaveStatusEnum;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Who is there now: only the current state, from the cache and the settings people chose. Nothing here is kept once
 * it passes, so there is no history of when anybody was online (INI-476).
 */
class StaffPresence
{
    public const int ACTIVE_SECONDS = 15 * 60;

    /** How long signing out keeps Slack presence from showing the person: a working day, after which Slack counts again. */
    public const int SIGNED_OUT_HOURS = 12;

    /**
     * How long a status was set to last, kept with it so the next edit starts from the same choice: minutes, the end
     * of the day or week, never, or a time picked by hand.
     */
    public const array CLEAR_AFTER = ['never', '30', '60', '240', 'today', 'week', 'pick'];

    public const string UNTIL_TURNED_OFF = '2099-12-31T00:00:00+00:00';

    private const int DEFINITIONS_SECONDS = 30;

    /**
     * The sign-ins (a browser session, an app token) the person was active in within the window are kept beside the
     * time, so signing out of one does not hide somebody still working in another.
     * ponytail: read then write, so two sign-ins marking in the same instant can lose one mark until its next request; a Redis hash if that ever shows.
     */
    public static function markActive(int $userId, string $signIn = ''): void
    {
        rescue(function () use ($userId, $signIn) {
            $now     = now()->timestamp;
            $signIns = self::liveSignIns($userId);
            if (($signIns['in:'.$signIn] ?? 0) < 0) {
                return;
            }
            Cache::forget(self::signedOutKey($userId));
            Cache::put('staff-last-active:'.$userId, $now, now()->addHours(2));
            Cache::put(self::signInsKey($userId), [...$signIns, 'in:'.$signIn => $now], self::ACTIVE_SECONDS);
        }, report: false);
    }

    /**
     * Signing out ends being online at once, unless the person was active in another sign-in within the window: then
     * they stay, from when they were last active there. Signing out counts for more than Slack: somebody who left aiku
     * is not shown as online because Slack still says active. The sign-in is kept as signed out (a negative time) so a request
     * of it that was still running cannot mark the person again.
     */
    public static function markSignedOut(int $userId, string $signIn): void
    {
        rescue(function () use ($userId, $signIn) {
            $signIns = [...self::liveSignIns($userId), 'in:'.$signIn => -now()->timestamp];
            $others  = array_filter($signIns, fn (int $at) => $at > 0);
            Cache::put(self::signInsKey($userId), $signIns, self::ACTIVE_SECONDS);
            if ($others !== []) {
                Cache::put('staff-last-active:'.$userId, max($others), now()->addHours(2));

                return;
            }
            Cache::forget('staff-last-active:'.$userId);
            Cache::forget(self::slackActiveKey($userId));
            Cache::put(self::signedOutKey($userId), true, now()->addHours(self::SIGNED_OUT_HOURS));
        }, report: false);
    }

    /**
     * Set when the person signed out of their last active sign-in, gone at their next activity in aiku: while it is
     * there Slack is not asked about them, so being active in Slack does not bring them back.
     */
    public static function signedOutKey(int $userId): string
    {
        return 'staff-signed-out:'.$userId;
    }

    public static function signInOf(Request $request): string
    {
        $token = $request->user()?->currentAccessToken();

        return match (true) {
            $token instanceof Model => 'app-'.$token->getKey(),
            $request->hasSession()  => 'web-'.hash('xxh3', $request->session()->getId()),
            default                 => '',
        };
    }

    private static function signInsKey(int $userId): string
    {
        return 'staff-active-sign-ins:'.$userId;
    }

    /**
     * @return array<string, int> sign-in => when it was last active, or minus when it signed out
     */
    private static function liveSignIns(int $userId): array
    {
        return array_filter((array) Cache::get(self::signInsKey($userId), []), fn (mixed $at) => is_int($at) && now()->timestamp - abs($at) < self::ACTIVE_SECONDS);
    }

    public static function slackActiveKey(int $userId): string
    {
        return 'staff-slack-active:'.$userId;
    }

    public static function forget(int $groupId): void
    {
        Cache::forget('staff-presence:'.$groupId);
    }

    /**
     * When the person's do not disturb ends: the focus they switched on, or the quiet hours they are in, whichever is later.
     *
     * @param  array<string, mixed>|null  $settings
     */
    public static function quietUntil(?array $settings, string $timezone): ?CarbonInterface
    {
        $focusUntil = Arr::get($settings, 'focus_until');
        $focusUntil = self::moment($focusUntil);
        $focusUntil = $focusUntil?->isFuture() ? $focusUntil : null;
        $quietUntil = self::quietHoursEnd(Arr::get($settings, 'quiet_hours'), $timezone);

        return collect([$focusUntil, $quietUntil])->filter()->sortBy(fn (CarbonInterface $until) => $until->getTimestamp())->last();
    }

    /**
     * Settings can hold anything, and one person's must never break everybody's list: what is not a time counts as not set.
     */
    private static function quietHoursEnd(mixed $quietHours, string $timezone): ?CarbonInterface
    {
        $from = is_array($quietHours) ? Arr::get($quietHours, 'from') : null;
        $to   = is_array($quietHours) ? Arr::get($quietHours, 'to') : null;
        if (!self::isClock($from) || !self::isClock($to) || $from === $to) {
            return null;
        }

        $local = now()->setTimezone($timezone);
        foreach ([$local->copy()->subDay(), $local] as $day) {
            $start = Carbon::parse($day->toDateString().' '.$from, $timezone);
            $end   = Carbon::parse($day->toDateString().' '.$to, $timezone);
            if ($to < $from) {
                $end = Carbon::parse($day->copy()->addDay()->toDateString().' '.$to, $timezone);
            }
            if ($local->gte($start) && $local->lt($end)) {
                return $end;
            }
        }

        return null;
    }

    /**
     * @return array{emoji: string|null, text: string|null, until: string|null}|null
     */
    public static function liveStatus(mixed $status): ?array
    {
        if (!is_array($status) || (!Arr::get($status, 'text') && !Arr::get($status, 'emoji'))) {
            return null;
        }
        $until = Arr::get($status, 'until');
        if ($until && !self::moment($until)?->isFuture()) {
            return null;
        }

        return ['emoji' => Arr::get($status, 'emoji'), 'text' => Arr::get($status, 'text'), 'until' => $until, 'clear_after' => Arr::get($status, 'clear_after')];
    }

    private static function moment(mixed $value): ?CarbonInterface
    {
        return is_string($value) && $value !== '' ? rescue(fn () => Carbon::parse($value), report: false) : null;
    }

    private static function isClock(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    /**
     * What every tab and device of this person is told when it changes, and on the minute refresh.
     *
     * @return array{focus_until: mixed, quiet_hours: mixed, staff_status: array|null, row: array<string, mixed>}
     */
    public static function mine(User $user): array
    {
        return [
            'focus_until'  => Arr::get($user->settings, 'focus_until'),
            'quiet_hours'  => Arr::get($user->settings, 'quiet_hours'),
            'staff_status' => self::liveStatus(Arr::get($user->settings, 'staff_status')),
            'row'          => ['id' => $user->id, ...self::of($user->group_id, [$user->id])[$user->id]],
        ];
    }

    /**
     * The state of each person now. The definitions are shared by everybody for half a minute, and what expires in them
     * is worked out on every read. A bot account is a program, never somebody who is there, so it has no activity.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{last_active_at: int|null, slack_active: bool, status: array|null, quiet_until: string|null, leave_until: string|null}>
     */
    public static function of(int $groupId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $definitions = Cache::remember('staff-presence:'.$groupId, self::DEFINITIONS_SECONDS, fn () => self::definitions($groupId));
        $active      = Cache::many([
            ...array_map(fn (int $id) => 'staff-last-active:'.$id, $userIds),
            ...array_map(fn (int $id) => self::slackActiveKey($id), $userIds),
        ]);

        $presence = [];
        foreach ($userIds as $id) {
            $definition = $definitions[$id] ?? [];
            $isPerson   = !($definition['is_bot'] ?? false);
            $presence[$id] = [
                'last_active_at' => $isPerson ? $active['staff-last-active:'.$id] ?? null : null,
                'slack_active'   => $isPerson && ($active[self::slackActiveKey($id)] ?? false),
                'status'         => self::liveStatus($definition['status'] ?? null) ?? self::liveStatus($definition['slack_status'] ?? null),
                'quiet_until'    => self::quietUntil($definition, $definition['timezone'] ?? config('app.timezone'))?->toIso8601String(),
                'leave_until'    => $definition['leave_until'] ?? null,
            ];
        }

        return $presence;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function definitions(int $groupId): array
    {
        $users       = User::where('group_id', $groupId)->where('status', true)->with('timezone')->get(['id', 'settings', 'timezone_id', 'group_id', 'is_bot']);
        $leaves      = self::leaves($users->pluck('id')->all());
        $slackStatus = self::slackStatuses();

        return $users->mapWithKeys(fn (User $user) => [$user->id => [
            'status'       => Arr::get($user->settings, 'staff_status'),
            'focus_until'  => Arr::get($user->settings, 'focus_until'),
            'quiet_hours'  => Arr::get($user->settings, 'quiet_hours'),
            'timezone'     => Arr::get($user->settings, 'quiet_hours') ? $user->timezone_name : null,
            'leave_until'  => $leaves[$user->id] ?? null,
            'slack_status' => $slackStatus[$user->id] ?? null,
            'is_bot'       => (bool) $user->is_bot,
        ]])->all();
    }

    /** Where a half-day leave splits the day, in the organisation's own time. */
    public const string HALF_DAY_SPLIT = '12:00';

    /**
     * Only that somebody is away and until when, never the kind of leave or its reason. A day counts in the
     * organisation's timezone: a morning half day is leave until midday, an afternoon one from midday to the end of the
     * day, so someone back from a morning off is not shown as away.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, string> user id => the moment the leave ends, ISO 8601 in UTC
     */
    private static function leaves(array $userIds): array
    {
        $rows = DB::table('leaves')
            ->join('user_has_models', fn ($join) => $join->on('user_has_models.model_id', '=', 'leaves.employee_id')->where('user_has_models.model_type', 'Employee'))
            ->join('employees', 'employees.id', '=', 'leaves.employee_id')
            ->leftJoin('organisations', 'organisations.id', '=', 'leaves.organisation_id')
            ->leftJoin('timezones', 'timezones.id', '=', 'organisations.timezone_id')
            ->whereIn('user_has_models.user_id', $userIds)
            ->whereIn('employees.state', [EmployeeStateEnum::WORKING->value, EmployeeStateEnum::LEAVING->value])
            ->where('leaves.status', LeaveStatusEnum::APPROVED->value)
            ->whereNull('leaves.deleted_at')
            ->where('leaves.end_date', '>=', now()->subDay()->toDateString())
            ->where('leaves.start_date', '<=', now()->addDay()->toDateString())
            ->get(['user_has_models.user_id', 'leaves.start_date', 'leaves.end_date', 'leaves.is_half_day', 'leaves.session', 'leaves.type', 'timezones.name as timezone']);

        $until = [];
        foreach ($rows as $row) {
            $ends = self::leaveEndsAt($row);
            if ($ends && (!isset($until[$row->user_id]) || $ends->gt($until[$row->user_id]))) {
                $until[$row->user_id] = $ends;
            }
        }

        return array_map(fn (Carbon $ends) => $ends->utc()->toIso8601ZuluString(), $until);
    }

    /**
     * When this leave ends if it covers the present moment, else null.
     */
    public static function leaveEndsAt(object $leave): ?Carbon
    {
        $timezone = $leave->timezone ?: 'UTC';
        $now      = now()->setTimezone($timezone);
        $today    = $now->toDateString();
        $start    = substr((string) $leave->start_date, 0, 10);
        $end      = substr((string) $leave->end_date, 0, 10);
        if ($today < $start || $today > $end) {
            return null;
        }

        $half = match (true) {
            $leave->type === 'halfday-morning'                         => 'Morning',
            $leave->type === 'halfday-afternoon'                       => 'Afternoon',
            (bool) $leave->is_half_day && $leave->session === 'Morning'   => 'Morning',
            (bool) $leave->is_half_day && $leave->session === 'Afternoon' => 'Afternoon',
            default                                                    => null,
        };
        $split = Carbon::parse($today.' '.self::HALF_DAY_SPLIT, $timezone);

        return match ($half) {
            'Morning'   => $now->lt($split) ? $split : null,
            'Afternoon' => $now->gte($split) ? Carbon::parse($today.' 23:59:59', $timezone) : null,
            default     => Carbon::parse($end.' 23:59:59', $timezone),
        };
    }

    /**
     * The people a Slack account stands for, under the access policy's link rule: live, not a bot, not a guest, and linked
     * by hand or by the same email.
     */
    public static function linkedSlackPeople(): Builder
    {
        return DB::table('slack_users')
            ->join('users', 'users.id', '=', 'slack_users.user_id')
            ->where('users.status', true)
            ->where('slack_users.is_bot', false)
            ->where('slack_users.is_deleted', false)
            ->where(fn (Builder $query) => $query->whereNotNull('slack_users.link_confirmed_at')->orWhereRaw('lower(slack_users.email) = lower(users.email)'))
            ->whereRaw("coalesce((slack_users.data->>'is_restricted')::boolean, false) = false");
    }

    /**
     * @return array<int, array{emoji: string|null, text: string|null, until: string|null}>
     */
    private static function slackStatuses(): array
    {
        $people = self::linkedSlackPeople()
            ->whereRaw("(coalesce(slack_users.data->'profile'->>'status_text', '') <> '' or coalesce(slack_users.data->'profile'->>'status_emoji', '') <> '')")
            ->orderBy('slack_users.id')
            ->selectRaw("slack_users.user_id, slack_users.data->'profile'->>'status_text' as text, slack_users.data->'profile'->>'status_emoji' as emoji, slack_users.data->'profile'->>'status_expiration' as expires")
            ->get();
        $emojis = ResolveSlackEmoji::make()->many($people->pluck('emoji')->filter()->unique()->all());

        return $people->mapWithKeys(fn (object $person) => [$person->user_id => [
            'emoji' => $emojis[$person->emoji]['unicode'] ?? '💬',
            'text'  => html_entity_decode((string) $person->text) ?: null,
            'until' => (int) $person->expires ? Carbon::createFromTimestamp((int) $person->expires)->toIso8601String() : null,
        ]])->all();
    }

    /**
     * Whether the person is outside their working hours now; null when neither they nor their organisation has a schedule. A day the schedule leaves out is a day off.
     */
    public static function isOutsideWorkingHours(User $user): ?bool
    {
        $shifts = $user->employees()
            ->whereIn('employees.state', [EmployeeStateEnum::WORKING->value, EmployeeStateEnum::LEAVING->value])
            ->get()
            ->map(fn (Employee $employee) => [$employee, $employee->getEffectiveWorkSchedule()])
            ->filter(fn (array $work) => $work[1]?->days->isNotEmpty())
            ->map(fn (array $work) => $work[0]->shiftWindowOn(now(), $work[1]) ?? []);

        return $shifts->isEmpty() ? null : !$shifts->contains(fn (array $shift) => $shift !== [] && now()->between($shift[0], $shift[1]));
    }
}
