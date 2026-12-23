<?php

namespace App\Actions\HumanResources\WorkSchedule;

use App\Actions\Chat\ChatSession\SendOutOfHoursReply;
use App\Actions\Chat\ChatSession\IsChatStaffed;
use App\Actions\Chat\Reports\IsWithinWorkingHours;
use App\Models\Catalogue\Shop;
use Carbon\Carbon;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Models\Web\Website;

class GetChatConfig
{
    use AsAction;

    public function handle(Website $website): array
    {
        return $this->forShop($website->shop, (bool) ($website->settings['enable_chat'] ?? false));
    }

    /**
     * A shop running our widget on a storefront that is not ours has no website of ours to read
     * the switch from, so its own chat setting stands in for it. Everything after that was always
     * the shop's: the schedule, the timezone and the working hours.
     */
    public function forShop(?Shop $shop, bool $chatEnabled): array
    {
        $config = [
            'is_online'     => false,
            'schedule'      => null,
            'offline_info'  => null,
        ];

        if (!$chatEnabled || !$shop) {
            return $config;
        }


        $effective = $shop->getEffectiveWorkSchedule();
        $schedule  = $effective['schedule'];
        $timezone  = $effective['timezone'];

        if (!$schedule) {
            $config['is_online'] = false;

            return $config;
        }

        $chatHours           = IsWithinWorkingHours::make()->chatHours();
        $config['is_online'] = IsChatStaffed::run($shop);

        $now = Carbon::now($timezone);
        $dayOfWeek = $now->dayOfWeekIso;
        $days = collect($schedule->days ?? []);
        $todaySchedule = $days->firstWhere('day_of_week', $dayOfWeek);
        $todayChatHours = $chatHours->hoursOn($shop, $dayOfWeek);

        if ($todaySchedule && $todaySchedule->is_working_day && $todayChatHours) {
            $config['schedule'] = [
                'start'    => $this->formatTime($shop, $todayChatHours['s']),
                'end'      => $this->formatTime($shop, $todayChatHours['e']),
                'timezone' => $timezone,
            ];
        }

        if (!$config['is_online']) {
            $config['offline_info'] = $this->buildOfflineInfo(
                $shop,
                $todaySchedule,
                $dayOfWeek,
                $timezone
            );
        }

        return $config;
    }

    private function buildOfflineInfo(
        Shop $shop,
        mixed $todaySchedule,
        int $currentDayOfWeek,
        string $timezone
    ): array {
        $holidayEndsAt = SendOutOfHoursReply::holidayEndsAt($shop);
        $isTodayWorkingDay = !$holidayEndsAt && ($todaySchedule?->is_working_day ?? false);
        $reason = $isTodayWorkingDay ? 'outside_working_hours' : 'non_working_day';
        $nextOpening = $this->nextOpening($shop);

        return [
            'reason' => $reason,
            'today'  => [
                'day_of_week' => $currentDayOfWeek,
                'day_name'    => $this->dayNameFromIso($currentDayOfWeek),
                'is_working_day' => $isTodayWorkingDay,
            ],
            'next_opening' => $nextOpening
                ? [
                    'day_of_week' => $nextOpening['opens']->isoWeekday(),
                    'day_name'    => $nextOpening['opens']->gt(now()->addDays(6))
                        ? $nextOpening['opens']->copy()->setTimezone($timezone)->locale(app()->getLocale())->isoFormat('dddd D MMMM')
                        : $this->dayNameFromIso($nextOpening['opens']->isoWeekday()),
                    'start'       => $shop->organisation->formatClockTime($nextOpening['opens']),
                    'end'         => $shop->organisation->formatClockTime($nextOpening['closes']),
                    'timezone'    => $timezone,
                ]
                : null,
        ];
    }

    /**
     * After a holiday reply that ends at or during the shop's chat hours, chat opens again at that
     * moment, that same day.
     *
     * @return array{opens: Carbon, closes: Carbon}|null
     */
    public function nextOpening(Shop $shop): ?array
    {
        $chatHours     = IsWithinWorkingHours::make()->chatHours();
        $holidayEndsAt = SendOutOfHoursReply::holidayEndsAt($shop);

        if (!$holidayEndsAt) {
            return $chatHours->nextOpening($shop, now());
        }

        $endsAt = $holidayEndsAt->copy()->setTimezone($shop->timezoneName());

        if (!$chatHours->handle($shop, $endsAt)) {
            return $chatHours->nextOpening($shop, $endsAt);
        }

        $sameDay = $chatHours->nextOpening($shop, $endsAt->copy()->startOfDay()->subSecond());

        return $sameDay ? ['opens' => $endsAt, 'closes' => $sameDay['closes']] : null;
    }

    private function dayNameFromIso(int $dayOfWeekIso): string
    {
        return match ($dayOfWeekIso) {
            1 => __('Monday'),
            2 => __('Tuesday'),
            3 => __('Wednesday'),
            4 => __('Thursday'),
            5 => __('Friday'),
            6 => __('Saturday'),
            7 => __('Sunday'),
            default => __('Unknown'),
        };
    }

    /**
     * Written the way the shop's organisation writes times (Organisation settings › Time format), 08:00 by default.
     */
    private function formatTime(Shop $shop, mixed $time): ?string
    {
        if (!$time) {
            return null;
        }

        return $shop->organisation->formatClockTime(Carbon::parse((string) $time));
    }
}
