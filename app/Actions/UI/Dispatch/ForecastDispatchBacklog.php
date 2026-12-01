<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 25 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Dispatch;

use App\Models\HumanResources\Holiday;
use App\Models\Inventory\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The backlog of the next four weeks, of all channels, of wholesale with partners and marketplaces,
 * and of dropshipping, from yesterday's closing backlog: each day's new and dispatched delivery notes
 * are the same weekday last year, scaled by the last four weeks against the same four weeks last year,
 * so the autumn ramp and the Christmas closure come from last year. Cancelled ones are the last four
 * weeks' share of the new ones.
 *
 * No day dispatches more than the best day in the history: a catch-up day last year times the trend
 * gave 777 dropshipping delivery notes for 4 Dec 2026, when the record was 432. What does not fit is
 * dispatched on the next days with room. The cap is the record and not the recent best, because on
 * 5 Dec 2025 dropshipping dispatched 1.8 times its best day of the eight weeks before.
 *
 * A weekday worked in the last two weeks but not last year (Saturdays since 14 Nov 2026) counts as its
 * average of those two weeks, up to its best of the last four, after a working day. One worked in those
 * two weeks last year but in none of the last four now counts as closed, so nothing needs changing by
 * hand when Saturdays start or stop. Four, because 25 Dec and 1 Jan are the same weekday. Days in the organisation's HR holidays dispatch nothing. A holiday of three days or more there is this year's
 * closure and replaces last year's: the other days closed last year count as normal working days.
 *
 * The band holds 80% of how far that projection missed over the last twelve weeks, day by day ahead.
 * Backtested on warehouse ED, all channels, with daily origins from mid Aug to early Nov 2026, it missed
 * the backlog change by 176 delivery notes on average three weeks ahead and 216 four weeks ahead. Those
 * weeks never reached the cap and end before the Saturdays, so neither is in that figure or in the band:
 * the band does not show what happens if the record day cannot be held for weeks. Delivery notes have real
 * timing only since Aug 2025 (Aurora created them on the day they left).
 */
class ForecastDispatchBacklog
{
    use AsObject;

    public const int DAYS_AHEAD = 28;

    private const int TREND_DAYS = 28;

    private const int BAND_WEEKS = 12;

    private const float BAND_SHARE = 0.8;

    private const float CLOSED_WEEKDAY_SHARE = 0.01;

    private const int CLOSURE_DAYS = 3;

    public const array CHANNELS = ['b2b', 'dropshipping'];

    private const int HISTORY_DAYS = 364 + self::TREND_DAYS + self::DAYS_AHEAD + 7 * (self::BAND_WEEKS - 1);

    /**
     * @param  array<string, int>  $backlogYesterday  channel => backlog at the end of yesterday
     *
     * @return array<string, list<array{date: string, backlog: int, low: int, high: int, created: int, dispatched: int}>> "all" and each channel => today first, none without last year's history
     */
    public function handle(Warehouse $warehouse, array $backlogYesterday, ?string $timezone = null): array
    {
        $timezone ??= $warehouse->organisation->timezone?->name ?? 'UTC';
        $today    = now($timezone)->startOfDay();
        $from     = $today->copy()->subDays(self::HISTORY_DAYS);
        $counts   = $this->dailyCounts($warehouse, $from, $today, $timezone);
        $holidays = $this->holidays($warehouse, $from, $today, $timezone);

        $all = $this->emptyCounts();
        foreach ($counts as $channelCounts) {
            foreach ($channelCounts as $kind => $days) {
                foreach ($days as $day => $total) {
                    $all[$kind][$day] += $total;
                }
            }
        }
        $series = ['all' => $all] + array_intersect_key($counts, array_flip(self::CHANNELS));

        $forecast = [];
        foreach ($series as $channel => ['created' => $created, 'dispatched' => $dispatched, 'cancelled' => $cancelled]) {
            $backlog = $channel === 'all' ? array_sum($backlogYesterday) : ($backlogYesterday[$channel] ?? 0);
            foreach ($this->projection($created, $dispatched, $cancelled, $backlog, $holidays) as $ahead => $day) {
                $forecast[$channel][] = ['date' => $today->copy()->addDays($ahead)->toDateString()] + $day;
            }
        }

        return $forecast;
    }

    /**
     * @param  list<int>  $created  new delivery notes per day up to yesterday, oldest first
     * @param  list<int>  $dispatched  dispatched delivery notes per day, same days
     * @param  list<int>  $cancelled  cancelled delivery notes per day, same days
     * @param  list<array{int, int}>  $holidays  first and last day of each holiday, counted from the first day of the series
     *
     * @return list<array{backlog: int, low: int, high: int, created: int, dispatched: int}> today first
     */
    public function projection(array $created, array $dispatched, array $cancelled, int $backlogYesterday, array $holidays = []): array
    {
        $today = count($created);
        $ahead = $this->changesFrom($created, $dispatched, $cancelled, $today, $holidays);
        if ($ahead === null) {
            return [];
        }

        $misses = array_fill(0, self::DAYS_AHEAD, []);
        for ($week = 0; $week < self::BAND_WEEKS; $week++) {
            $origin = $today - self::DAYS_AHEAD - 7 * $week;
            $past   = $this->changesFrom($created, $dispatched, $cancelled, $origin);
            if ($past === null) {
                continue;
            }
            $projected = $actual = 0.0;
            foreach ($past as $day => [$newDeliveryNotes, $dispatchedDeliveryNotes, $cancelledDeliveryNotes]) {
                $projected      += $newDeliveryNotes - $dispatchedDeliveryNotes - $cancelledDeliveryNotes;
                $actual         += $created[$origin + $day] - $dispatched[$origin + $day] - $cancelled[$origin + $day];
                $misses[$day][] = abs($projected - $actual);
            }
        }

        $backlog = (float) $backlogYesterday;
        $days    = [];
        foreach ($ahead as $day => [$newDeliveryNotes, $dispatchedDeliveryNotes, $cancelledDeliveryNotes]) {
            $toDispatch              = max(0.0, $backlog + $newDeliveryNotes - $cancelledDeliveryNotes);
            $dispatchedDeliveryNotes = min($dispatchedDeliveryNotes, $toDispatch);
            $backlog                 = $toDispatch - $dispatchedDeliveryNotes;
            $spread                  = $this->share($misses[$day]);
            $days[]                  = [
                'backlog'    => (int) round($backlog),
                'low'        => (int) round(max(0.0, $backlog - $spread)),
                'high'       => (int) round($backlog + $spread),
                'created'    => (int) round($newDeliveryNotes),
                'dispatched' => (int) round($dispatchedDeliveryNotes),
            ];
        }

        return $days;
    }

    /**
     * The new, dispatched and cancelled delivery notes of each day from $origin on, or null without four weeks of last year behind it.
     *
     * @param  list<array{int, int}>  $holidays
     *
     * @return list<array{float, float, float}>|null
     */
    private function changesFrom(array $created, array $dispatched, array $cancelled, int $origin, array $holidays = []): ?array
    {
        if ($origin - 364 - self::TREND_DAYS < 0) {
            return null;
        }

        $recent           = fn (array $series): array => array_slice($series, $origin - self::TREND_DAYS, self::TREND_DAYS);
        $lastYear         = fn (array $series): array => array_slice($series, $origin - 364 - self::TREND_DAYS, self::TREND_DAYS);
        $createdRecently  = array_sum($recent($created));
        $createdLastYear  = array_sum($lastYear($created));
        $dispatchedBefore = array_sum($lastYear($dispatched));
        if ($createdLastYear <= 0 || $dispatchedBefore <= 0) {
            return null;
        }

        $sameWeekday = fn (array $days, int $weekday): array => array_map(fn (int $week) => $days[$weekday + 7 * $week], range(0, intdiv(self::TREND_DAYS, 7) - 1));
        $weekdays    = [];
        $trendTotal  = 0;
        $trendBefore = 0;
        for ($weekday = 0; $weekday < 7; $weekday++) {
            $counts      = $sameWeekday($recent($dispatched), $weekday);
            $lastTwo     = array_slice($counts, -2);
            $isWorked    = min($lastTwo) > 0;
            $countsThen  = $sameWeekday($lastYear($dispatched), $weekday);
            $isNew       = $isWorked && array_sum($countsThen) < self::CLOSED_WEEKDAY_SHARE * $dispatchedBefore;
            $isDropped   = array_sum($counts) === 0 && min(array_slice($countsThen, -2)) > 0;

            $trendTotal  += $isNew ? 0 : array_sum($counts);
            $trendBefore += $isDropped ? 0 : array_sum($countsThen);

            $weekdays[$weekday] = ['usual' => array_sum($lastTwo) / 2, 'best' => max($counts), 'isWorked' => $isWorked, 'isNew' => $isNew, 'isDropped' => $isDropped];
        }

        $createdTrend    = $createdRecently / $createdLastYear;
        $dispatchedTrend = $trendBefore > 0 ? $trendTotal / $trendBefore : 0.0;
        $cancelledShare  = $createdRecently > 0 ? array_sum($recent($cancelled)) / $createdRecently : 0.0;
        $record          = max(array_slice($dispatched, 0, $origin));
        $hasClosure      = (bool) array_filter($holidays, fn (array $holiday) => $holiday[1] - $holiday[0] + 1 >= self::CLOSURE_DAYS);

        $changes     = [];
        $postponed   = 0.0;
        $workedOnEve = $dispatched[$origin - 1] > 0;
        for ($day = 0; $day < self::DAYS_AHEAD; $day++) {
            $date               = $origin + $day;
            $weekday            = $weekdays[$day % 7];
            $dispatchedThen     = $dispatched[$date - 364];
            $isHoliday          = (bool) array_filter($holidays, fn (array $holiday) => $holiday[0] <= $date && $date <= $holiday[1]);
            [$expected, $limit] = match (true) {
                $isHoliday || $weekday['isDropped']                                          => [0.0, 0.0],
                $weekday['isNew']                                            => $workedOnEve ? [$weekday['usual'], $weekday['best']] : [0.0, 0.0],
                $dispatchedThen > 0                                          => [$dispatchedThen * $dispatchedTrend, $record],
                $hasClosure && $weekday['isWorked']                          => [$weekday['usual'], $record],
                default                                                      => [0.0, 0.0],
            };

            $dispatchedNow = min($expected + $postponed, $limit);
            $postponed    += $expected - $dispatchedNow;
            $workedOnEve   = $dispatchedNow > 0;
            $new           = $created[$date - 364] * $createdTrend;
            $changes[]     = [$new, $dispatchedNow, $new * $cancelledShare];
        }

        return $changes;
    }

    /**
     * @return list<array{int, int}> first and last day of the organisation's holidays in the forecast, counted from $from
     */
    private function holidays(Warehouse $warehouse, Carbon $from, Carbon $today, string $timezone): array
    {
        $offset = fn (Carbon $date): int => (int) round($from->diffInDays(Carbon::parse($date->toDateString(), $timezone)));

        return $warehouse->organisation->holidays()
            ->forDateRange($today->toDateString(), $today->copy()->addDays(self::DAYS_AHEAD - 1)->toDateString())
            ->get()
            ->map(fn (Holiday $holiday) => [$offset($holiday->from), $offset($holiday->to)])
            ->all();
    }

    private function share(array $misses): float
    {
        if (!$misses) {
            return 0.0;
        }
        sort($misses);

        return $misses[(int) ceil(self::BAND_SHARE * count($misses)) - 1];
    }

    /**
     * @return array<string, array{created: list<int>, dispatched: list<int>, cancelled: list<int>}> channel => new, dispatched and cancelled delivery notes per local day, from $from up to the day before $today
     */
    private function dailyCounts(Warehouse $warehouse, Carbon $from, Carbon $today, string $timezone): array
    {
        $zone  = DB::getPdo()->quote($timezone);
        $start = $from->copy()->utc();
        $end   = $today->copy()->utc();

        $deliveryNotes = DB::table('delivery_notes')
            ->join('shops', 'delivery_notes.shop_id', '=', 'shops.id')
            ->where('delivery_notes.warehouse_id', $warehouse->id)
            ->whereNull('delivery_notes.deleted_at')
            ->where('delivery_notes.created_at', '>=', $start->copy()->subDays(180))
            ->where('delivery_notes.created_at', '<', $end)
            ->selectRaw('delivery_notes.created_at, delivery_notes.state, '.GetDispatchBacklogHistory::CLOSED_AT_SQL.' as closed_at, '.GetDispatchBacklogHistory::channelSql().' as channel');

        $rows = DB::query()->fromSub($deliveryNotes, 'dn')
            ->selectRaw("channel, to_char(created_at at time zone $zone, 'YYYY-MM-DD') as day, count(*) as total, 'created' as kind")
            ->where('created_at', '>=', $start)
            ->groupBy('channel', 'day')
            ->unionAll(
                DB::query()->fromSub($deliveryNotes, 'dn')
                    ->selectRaw("channel, to_char(closed_at at time zone $zone, 'YYYY-MM-DD') as day, count(*) as total, state as kind")
                    ->where('closed_at', '>=', $start)
                    ->where('closed_at', '<', $end)
                    ->groupBy('channel', 'day', 'state')
            )
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $offset = (int) $from->diffInDays(Carbon::parse($row->day, $timezone));
            if ($offset >= 0 && $offset < self::HISTORY_DAYS) {
                $counts[$row->channel] ??= $this->emptyCounts();
                $counts[$row->channel][$row->kind][$offset] = (int) $row->total;
            }
        }

        return $counts;
    }

    /**
     * @return array{created: list<int>, dispatched: list<int>, cancelled: list<int>}
     */
    private function emptyCounts(): array
    {
        return array_fill_keys(['created', 'dispatched', 'cancelled'], array_fill(0, self::HISTORY_DAYS, 0));
    }
}
