<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 20:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureTaskSession;

use App\Actions\Production\ManufactureArtisanDay\HydrateManufactureArtisanDays;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\HumanResources\Employee;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\Production;
use App\Models\SysAdmin\User;
use Illuminate\Support\Carbon;

/**
 * Time a supervisor adds by hand (development kept on paper, a session missed on the tablet) is paid only within
 * what the artisan clocked, and only inside the shift under a paid time rule.
 */
trait WithManufactureNotPaidWarning
{
    /**
     * Payroll pays the day's clocked time, or under a paid time rule the clocked time inside the shift, and never
     * tablet time beyond it: say so before the entry is saved. A day still clocked in is not checked, its time is not known yet.
     */
    protected function notPaidWarning(Production $production, Employee $employee, User $worker, Carbon $startedAt, Carbon $endedAt): ?string
    {
        $name      = $worker->contact_name ?: $worker->username;
        $timezone  = ManufacturePayrollAdjustment::timezone($production);
        $date      = $endedAt->copy()->setTimezone($timezone)->toDateString();
        $clockings = HydrateManufactureArtisanDays::clockings([$employee->id], $date, $date);
        $timesheet = $clockings->first();
        $paidTime  = HydrateManufactureArtisanDays::make()->paidTime($production, $clockings)[$employee->id.'|'.$date] ?? null;

        if ($paidTime) {
            $shift = $paidTime['shift'];
            if (!$shift || $startedAt->lessThan($shift['start']) || $endedAt->greaterThan($shift['end'])) {
                return $shift
                    ? __('This is outside :worker\'s shift of :from to :to, and time outside the shift is only paid as approved overtime. Save again to keep these times', ['worker' => $name, 'from' => $this->localTime($shift['start'], 'H:i'), 'to' => $this->localTime($shift['end'], 'H:i')])
                    : __(':worker had no shift on :day, and time on a day off is only paid as approved overtime. Save again to keep these times', ['worker' => $name, 'day' => $this->localTime($endedAt, 'l j M')]);
            }
        }
        if ($timesheet?->number_open_time_trackers) {
            return null;
        }

        $paid   = (int) ($paidTime['paid'] ?? $timesheet?->working_duration ?? 0);
        $tablet = HydrateManufactureArtisanDays::artisanSessions($production)
            ->where('user_id', $worker->id)
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->whereBetween('ended_at', [Carbon::parse($date, $timezone)->startOfDay()->utc(), Carbon::parse($date, $timezone)->endOfDay()->utc()])
            ->get()
            ->sum(fn (ManufactureTaskSession $session) => $session->paidHours() * 3600);
        $adding = $startedAt->diffInSeconds($endedAt);

        if ($tablet + $adding <= $paid + 60) {
            return null;
        }

        return __(':worker is paid for :paid clocked on :day and has :tablet on the tablet already. Adding :adding goes over it, and the time over it is not paid. Correct the clocking first, or save again to keep these times', [
            'worker' => $name,
            'paid'   => $this->hoursAndMinutes($paid),
            'day'    => $this->localTime($endedAt, 'l j M'),
            'tablet' => $this->hoursAndMinutes((int) round($tablet)),
            'adding' => $this->hoursAndMinutes((int) $adding),
        ]);
    }

    protected function hoursAndMinutes(int $seconds): string
    {
        return sprintf('%d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

}
