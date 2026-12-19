<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Jul 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin;

use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Models\SysAdmin\Group;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class GetUsersInsights
{
    use AsAction;

    public string $commandSignature = 'sysadmin:refresh-request-shares';

    public function handle(Group $group, int $days = 30): array
    {
        return Cache::remember(
            "sysadmin-users-insights-{$group->id}-{$days}",
            now()->addMinutes(15),
            fn () => $this->compute($group, $days)
        );
    }

    /**
     * Devices and browsers of the period's requests read a quarter of the 33 million user_requests rows
     * (an index does not help at that share), so they are refreshed every six hours by the scheduler
     * (this command) and the dashboard only reads them.
     *
     * @return array{devices: \Illuminate\Support\Collection<int, object>, browsers: \Illuminate\Support\Collection<int, object>}
     */
    public function requestShares(Group $group, int $days = 30, bool $refresh = false): array
    {
        $key   = "sysadmin-request-shares-{$group->id}-{$days}";
        $build = function () use ($group, $days) {
            $base = DB::table('user_requests')
                ->where('user_requests.group_id', $group->id)
                ->where('user_requests.date', '>=', now()->subDays($days));

            return [
                'devices'  => (clone $base)
                    ->selectRaw("coalesce(nullif(device, ''), 'unknown') as device, count(*) as requests")
                    ->groupBy('device')
                    ->orderByDesc('requests')
                    ->limit(10)
                    ->get(),
                'browsers' => (clone $base)
                    ->selectRaw("coalesce(nullif(browser, ''), 'unknown') as browser, count(*) as requests")
                    ->groupBy('browser')
                    ->orderByDesc('requests')
                    ->limit(10)
                    ->get(),
            ];
        };

        if ($refresh) {
            $shares = $build();
            Cache::put($key, $shares, now()->addHours(7));

            return $shares;
        }

        return Cache::remember($key, now()->addHours(7), $build);
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        Group::query()->each(function (Group $group) {
            try {
                $this->requestShares($group, refresh: true);
            } catch (Throwable $e) {
                report($e);
            }
        });

        return 0;
    }

    protected function compute(Group $group, int $days): array
    {
        $activeToday = DB::table('user_requests')
            ->where('group_id', $group->id)
            ->where('date', '>=', now()->startOfDay())
            ->distinct('user_id')
            ->count('user_id');

        $records = DB::table('user_time_series_records')
            ->join('user_time_series', 'user_time_series.id', '=', 'user_time_series_records.user_time_series_id')
            ->join('users', 'users.id', '=', 'user_time_series.user_id')
            ->where('users.group_id', $group->id)
            ->where('user_time_series.frequency', TimeSeriesFrequencyEnum::DAILY->value)
            ->where('user_time_series_records.from', '>=', now()->subDays($days));

        $logins = (int) (clone $records)->sum('number_logins');

        $topUsers = (clone $records)
            ->selectRaw('users.username, users.slug, sum(number_requests) as requests, max(user_time_series_records.to) filter (where number_requests > 0) as last_active_at')
            ->groupBy('users.username', 'users.slug')
            ->havingRaw('sum(number_requests) > 0')
            ->orderByDesc('requests')
            ->limit(10)
            ->get();

        ['devices' => $devices, 'browsers' => $browsers] = $this->requestShares($group, $days);

        return [
            'days'          => $days,
            'active_users'  => (int) $group->sysadminStats->number_users_status_active,
            'active_guests' => (int) $group->sysadminStats->number_guests_status_active,
            'active_today'  => $activeToday,
            'logins'        => $logins,
            'top_users'     => $topUsers,
            'devices'       => $devices,
            'browsers'      => $browsers,
        ];
    }
}
