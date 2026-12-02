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
 * The channels are projected together, each from its own last year and its own trend, and "all" is their
 * sum. They share the warehouse: no day dispatches more than the warehouse's best day in the history, and
 * when the channels together would, each gets its share and what does not fit is dispatched on the next
 * days with room. A catch-up day last year times the trend gave 777 dropshipping delivery notes for 4 Dec
 * 2026 at ED, when the record was 432. The cap is the record and not the recent best, because on 5 Dec 2025
 * dropshipping dispatched 1.8 times its best day of the eight weeks before. It is not each channel's own
 * record: at CPT dropshipping tripled in a year, its own record of 110 a day held it there while its new
 * delivery notes grew, and it showed 1,300 in four weeks while "all", projected apart, showed 460. A channel
 * without last year's history counts as the average of its last four weeks, weekday by weekday.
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
     * @return array<string, list<array{date: string, backlog: int, low: int, high: int, created: int, dispatched: int}>> "all" and each channel => today first, none when no channel has last year's history
     */
    public function handle(Warehouse $warehouse, array $backlogYesterday, ?string $timezone = null): array
    {
        $timezone ??= $warehouse->organisation->timezone?->name ?? 'UTC';
        $today    = now($timezone)->startOfDay();
        $from     = $today->copy()->subDays(self::HISTORY_DAYS);
        $counts   = $this->dailyCounts($warehouse, $from, $today, $timezone);
        $holidays = $this->holidays($warehouse, $from, $today, $timezone);
        foreach (array_keys($backlogYesterday) as $channel) {
            $counts[$channel] ??= $this->emptyCounts();
        }

        $forecast = [];
        foreach ($this->jointProjection($counts, $backlogYesterday, $holidays) as $channel => $days) {
            if ($channel === 'all' || in_array($channel, self::CHANNELS, true)) {
                foreach ($days as $ahead => $day) {
                    $forecast[$channel][] = ['date' => $today->copy()->addDays($ahead)->toDateString()] + $day;
                }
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
        return $this->jointProjection(['only' => compact('created', 'dispatched', 'cancelled')], ['only' => $backlogYesterday], $holidays)['only'] ?? [];
    }

    /**
     * Every channel of the warehouse projected together, sharing its record day, with "all" as their sum.
     *
     * @param  array<string, array{created: list<int>, dispatched: list<int>, cancelled: list<int>}>  $series  channel => delivery notes per day up to yesterday, oldest first
     * @param  array<string, int>  $backlogYesterday  channel => backlog at the end of yesterday
     * @param  list<array{int, int}>  $holidays
     *
     * @return array<string, list<array{backlog: int, low: int, high: int, created: int, dispatched: int}>> each channel and "all", today first, empty without last year's history
     */
    public function jointProjection(array $series, array $backlogYesterday, array $holidays = []): array
    {
        if ($series === []) {
            return [];
        }
        $today = count(reset($series)['created']);
        $ahead = $this->changesFrom($series, $today, $holidays);
        if ($ahead === null) {
            return [];
        }
        $channels = [...array_keys($series), 'all'];

        $misses = array_fill_keys($channels, array_fill(0, self::DAYS_AHEAD, []));
        for ($week = 0; $week < self::BAND_WEEKS; $week++) {
            $origin = $today - self::DAYS_AHEAD - 7 * $week;
            $past   = $this->changesFrom($series, $origin);
            if ($past === null) {
                continue;
            }
            $projected = $actual = array_fill_keys($channels, 0.0);
            foreach ($past as $day => $changes) {
                foreach ($changes as $channel => [$newDeliveryNotes, $dispatchedDeliveryNotes, $cancelledDeliveryNotes]) {
                    $change              = $newDeliveryNotes - $dispatchedDeliveryNotes - $cancelledDeliveryNotes;
                    $happened            = $series[$channel]['created'][$origin + $day] - $series[$channel]['dispatched'][$origin + $day] - $series[$channel]['cancelled'][$origin + $day];
                    $projected[$channel] += $change;
                    $actual[$channel]    += $happened;
                    $projected['all']    += $change;
                    $actual['all']       += $happened;
                }
                foreach ($channels as $channel) {
                    $misses[$channel][$day][] = abs($projected[$channel] - $actual[$channel]);
                }
            }
        }

        $backlogs = array_map(fn (string $channel) => (float) ($backlogYesterday[$channel] ?? 0), array_combine(array_keys($series), array_keys($series)));
        $days     = [];
        foreach ($ahead as $day => $changes) {
            $total = ['created' => 0.0, 'dispatched' => 0.0];
            foreach ($changes as $channel => [$newDeliveryNotes, $dispatchedDeliveryNotes, $cancelledDeliveryNotes]) {
                $toDispatch              = max(0.0, $backlogs[$channel] + $newDeliveryNotes - $cancelledDeliveryNotes);
                $dispatchedDeliveryNotes = min($dispatchedDeliveryNotes, $toDispatch);
                $backlogs[$channel]      = $toDispatch - $dispatchedDeliveryNotes;
                $total['created']       += $newDeliveryNotes;
                $total['dispatched']    += $dispatchedDeliveryNotes;
                $days[$channel][]        = $this->day($backlogs[$channel], $misses[$channel][$day], $newDeliveryNotes, $dispatchedDeliveryNotes);
            }
            $days['all'][] = $this->day(array_sum($backlogs), $misses['all'][$day], $total['created'], $total['dispatched']);
        }

        return $days;
    }

    /**
     * @return array{backlog: int, low: int, high: int, created: int, dispatched: int}
     */
    private function day(float $backlog, array $misses, float $created, float $dispatched): array
    {
        $spread = $this->share($misses);

        return [
            'backlog'    => (int) round($backlog),
            'low'        => (int) round(max(0.0, $backlog - $spread)),
            'high'       => (int) round($backlog + $spread),
            'created'    => (int) round($created),
            'dispatched' => (int) round($dispatched),
        ];
    }

    /**
     * The new, dispatched and cancelled delivery notes of each channel on each day from $origin on, or null when no channel has four weeks of last year behind it.
     * The channels share the warehouse's record day: when together they would dispatch more, each gets its share and carries the rest.
     *
     * @param  array<string, array{created: list<int>, dispatched: list<int>, cancelled: list<int>}>  $series
     * @param  list<array{int, int}>  $holidays
     *
     * @return list<array<string, array{float, float, float}>>|null
     */
    private function changesFrom(array $series, int $origin, array $holidays = []): ?array
    {
        if ($origin - 364 - self::TREND_DAYS < 0) {
            return null;
        }
        $outlooks = array_map(fn (array $counts) => $this->outlook($counts, $origin), $series);
        if (!array_filter($outlooks)) {
            return null;
        }

        $record = 0;
        for ($date = 0; $date < $origin; $date++) {
            $record = max($record, array_sum(array_map(fn (array $counts) => $counts['dispatched'][$date], $series)));
        }
        $hasClosure  = (bool) array_filter($holidays, fn (array $holiday) => $holiday[1] - $holiday[0] + 1 >= self::CLOSURE_DAYS);
        $postponed   = array_fill_keys(array_keys($series), 0.0);
        $workedOnEve = array_map(fn (array $counts) => $counts['dispatched'][$origin - 1] > 0, $series);

        $changes = [];
        for ($day = 0; $day < self::DAYS_AHEAD; $day++) {
            $date      = $origin + $day;
            $isHoliday = (bool) array_filter($holidays, fn (array $holiday) => $holiday[0] <= $date && $date <= $holiday[1]);
            $wanted    = $expected = $new = $cancelled = [];
            foreach ($series as $channel => $counts) {
                $outlook = $outlooks[$channel];
                if ($outlook === null) {
                    $recentAverage        = fn (string $kind): float => array_sum(array_map(fn (int $week) => $counts[$kind][$origin - self::TREND_DAYS + $day % 7 + 7 * $week], range(0, intdiv(self::TREND_DAYS, 7) - 1))) / intdiv(self::TREND_DAYS, 7);
                    [$expected[$channel], $limit] = $isHoliday ? [0.0, 0.0] : [$recentAverage('dispatched'), INF];
                    $new[$channel]        = $recentAverage('created');
                    $cancelled[$channel]  = $recentAverage('cancelled');
                } else {
                    $weekday        = $outlook['weekdays'][$day % 7];
                    $dispatchedThen = $counts['dispatched'][$date - 364];
                    [$expected[$channel], $limit] = match (true) {
                        $isHoliday || $weekday['isDropped']                => [0.0, 0.0],
                        $weekday['isNew']                                  => $workedOnEve[$channel] ? [$weekday['usual'], $weekday['best']] : [0.0, 0.0],
                        $dispatchedThen > 0                                => [$dispatchedThen * $outlook['dispatchedTrend'], INF],
                        $hasClosure && $weekday['isWorked']                => [$weekday['usual'], INF],
                        default                                            => [0.0, 0.0],
                    };
                    $new[$channel]       = $counts['created'][$date - 364] * $outlook['createdTrend'];
                    $cancelled[$channel] = $new[$channel] * $outlook['cancelledShare'];
                }
                $wanted[$channel] = min($expected[$channel] + $postponed[$channel], $limit);
            }

            $share = array_sum($wanted) > $record ? $record / array_sum($wanted) : 1.0;
            foreach ($series as $channel => $counts) {
                $dispatchedNow          = $wanted[$channel] * $share;
                $postponed[$channel]   += $expected[$channel] - $dispatchedNow;
                $workedOnEve[$channel]  = $dispatchedNow > 0;
                $changes[$day][$channel] = [$new[$channel], $dispatchedNow, $cancelled[$channel]];
            }
        }

        return $changes;
    }

    /**
     * How one channel's last four weeks compare with the same weeks last year, or null without them.
     *
     * @param  array{created: list<int>, dispatched: list<int>, cancelled: list<int>}  $counts
     *
     * @return array{weekdays: list<array{usual: float, best: int, isWorked: bool, isNew: bool, isDropped: bool}>, createdTrend: float, dispatchedTrend: float, cancelledShare: float}|null
     */
    private function outlook(array $counts, int $origin): ?array
    {
        ['created' => $created, 'dispatched' => $dispatched, 'cancelled' => $cancelled] = $counts;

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
            $recentCounts = $sameWeekday($recent($dispatched), $weekday);
            $lastTwo      = array_slice($recentCounts, -2);
            $isWorked     = min($lastTwo) > 0;
            $countsThen   = $sameWeekday($lastYear($dispatched), $weekday);
            $isNew        = $isWorked && array_sum($countsThen) < self::CLOSED_WEEKDAY_SHARE * $dispatchedBefore;
            $isDropped    = array_sum($recentCounts) === 0 && min(array_slice($countsThen, -2)) > 0;

            $trendTotal  += $isNew ? 0 : array_sum($recentCounts);
            $trendBefore += $isDropped ? 0 : array_sum($countsThen);

            $weekdays[$weekday] = ['usual' => array_sum($lastTwo) / 2, 'best' => max($recentCounts), 'isWorked' => $isWorked, 'isNew' => $isNew, 'isDropped' => $isDropped];
        }

        return [
            'weekdays'        => $weekdays,
            'createdTrend'    => $createdRecently / $createdLastYear,
            'dispatchedTrend' => $trendBefore > 0 ? $trendTotal / $trendBefore : 0.0,
            'cancelledShare'  => $createdRecently > 0 ? array_sum($recent($cancelled)) / $createdRecently : 0.0,
        ];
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
