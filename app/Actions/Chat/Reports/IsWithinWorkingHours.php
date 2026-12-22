<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Chat\Reports;

use App\Enums\HumanResources\Holiday\HolidayTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\Holiday;
use App\Models\HumanResources\WorkScheduleDay;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use WeakMap;

class IsWithinWorkingHours
{
    use AsAction;

    /**
     * The chat reports ask this once per conversation for the same shop, so each shop's week is
     * read once. Keyed by the model object, so it goes when the request lets go of the shop.
     *
     * @var WeakMap<Shop, Collection<int, WorkScheduleDay>>|null
     */
    private static ?WeakMap $shopWeeks = null;

    /**
     * Without hours of its own, chat closes this long before the shop does, so customer service can sign off for the
     * day instead of opening conversations at five to closing (HELP-3685).
     */
    public const int CHAT_CLOSES_EARLY_MINUTES = 15;

    private bool $usesChatHours = false;

    /**
     * Answers for the chat rather than the shop: the chat hours set on the shop (Settings › Chat), else the working
     * hours closing CHAT_CLOSES_EARLY_MINUTES earlier. What customers are told and offered; reports keep working hours.
     */
    public function chatHours(): static
    {
        $this->usesChatHours = true;

        return $this;
    }

    /**
     * The hours of one weekday, as the chat or the shop keeps them, null on a day off.
     *
     * @return array{s: string, e: string, b?: array<int, array{s: string, e: string}>}|null
     */
    public function hoursOn(Shop $shop, int $isoWeekday): ?array
    {
        return $this->dayHours(null, $shop, $isoWeekday);
    }

    /**
     * Whether a moment falls inside working hours, in the shop's own timezone.
     *
     * The agent's contracted hours are the truth when HR holds them, because they carry
     * the days somebody does not work and their breaks. Without them the shop's work schedule
     * answers (its own, else its organisation's: the same hours the chat widget shows), and
     * without one a plain weekday eight to four. A public holiday or a company closure of the
     * shop's organisation is never working time.
     */
    public function handle(Shop $shop, Carbon $at, ?Employee $employee = null): bool
    {
        $local = $at->copy()->setTimezone($shop->timezoneName());

        if ($this->isClosedDay($shop, $local)) {
            return false;
        }

        $day = $this->dayHours($employee, $shop, (int) $local->isoWeekday());

        if (!$day) {
            return false;
        }

        $time = $local->format('H:i');

        if ($time < Arr::get($day, 's') || $time >= Arr::get($day, 'e')) {
            return false;
        }

        foreach (Arr::get($day, 'b', []) ?? [] as $break) {
            if ($time >= Arr::get($break, 's') && $time < Arr::get($break, 'e')) {
                return false;
            }
        }

        return true;
    }

    /**
     * When the shop is next open after a moment, skipping public holidays and company closures: later today when it
     * has not opened yet, else the first working day after. Null when nothing opens in the
     * next five weeks, which only a schedule with no working day at all can cause.
     *
     * @return array{opens: Carbon, closes: Carbon}|null
     */
    public function nextOpening(Shop $shop, Carbon $at): ?array
    {
        $local = $at->copy()->setTimezone($shop->timezoneName());

        foreach (range(0, 35) as $offset) {
            $date = $local->copy()->startOfDay()->addDays($offset);
            $day  = $this->dayHours(null, $shop, (int) $date->isoWeekday());

            if (!$day || $this->isClosedDay($shop, $date)) {
                continue;
            }

            $opens = $date->copy()->setTimeFromTimeString(Arr::get($day, 's'));

            if ($opens->gt($local)) {
                return ['opens' => $opens, 'closes' => $date->copy()->setTimeFromTimeString(Arr::get($day, 'e'))];
            }
        }

        return null;
    }

    /**
     * @return array{s: string, e: string, b?: array<int, array{s: string, e: string}>}|null
     */
    private function dayHours(?Employee $employee, Shop $shop, int $isoWeekday): ?array
    {
        $contract = Arr::get($employee?->working_hours ?? [], 'data');

        if (is_array($contract) && $contract !== []) {
            // A contract answers for every day of its week: a day it does not list is a
            // day this person does not work, which is the whole point of reading it.
            $day = Arr::get($contract, (string) $isoWeekday);

            return is_array($day) && Arr::has($day, ['s', 'e']) ? $day : null;
        }

        $week = $this->shopWeek($shop);

        if ($week->isNotEmpty()) {
            $day = $week->first(fn (WorkScheduleDay $day) => $day->day_of_week === $isoWeekday && $day->is_working_day);

            return $day ? $this->forChat($shop, ['s' => substr((string) $day->start_time, 0, 5), 'e' => substr((string) $day->end_time, 0, 5), 'b' => []]) : null;
        }

        // A guess until a schedule exists: every contract that is filled in says
        // 08:00 to 16:00, Monday to Friday, so that is the least wrong default.
        return $isoWeekday <= 5 ? $this->forChat($shop, ['s' => '08:00', 'e' => '16:00', 'b' => []]) : null;
    }

    /**
     * @param array{s: string, e: string, b?: array<int, array{s: string, e: string}>} $day
     *
     * @return array{s: string, e: string, b?: array<int, array{s: string, e: string}>}
     */
    private function forChat(Shop $shop, array $day): array
    {
        if (!$this->usesChatHours) {
            return $day;
        }

        $start = Arr::get($shop->settings, 'chat.hours.start') ?: $day['s'];
        $end   = Arr::get($shop->settings, 'chat.hours.end')
            ?: Carbon::createFromFormat('H:i', $day['e'])->subMinutes(self::CHAT_CLOSES_EARLY_MINUTES)->format('H:i');

        return [...$day, 's' => $start, 'e' => max($start, $end)];
    }

    /**
     * @return Collection<int, WorkScheduleDay>
     */
    private function shopWeek(Shop $shop): Collection
    {
        self::$shopWeeks ??= new WeakMap();

        return self::$shopWeeks[$shop] ??= $shop->getEffectiveWorkSchedule()['schedule']?->days()->get() ?? collect();
    }

    private function isClosedDay(Shop $shop, Carbon $local): bool
    {
        return $this->holidaysOn($shop, $local)->exists();
    }

    public function publicHoliday(Shop $shop, Carbon $local): ?Holiday
    {
        return $this->holidaysOn($shop, $local)->where('type', HolidayTypeEnum::PUBLIC)->first();
    }

    private function holidaysOn(Shop $shop, Carbon $local): HasMany
    {
        return $shop->organisation->holidays()
            ->whereDate('from', '<=', $local->toDateString())
            ->whereDate('to', '>=', $local->toDateString());
    }
}
