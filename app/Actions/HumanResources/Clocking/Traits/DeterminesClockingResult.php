<?php

namespace App\Actions\HumanResources\Clocking\Traits;

use App\Enums\HumanResources\Clocking\ClockingActionEnum;
use App\Enums\HumanResources\Employee\EmploymentTypeEnum;
use App\Models\HumanResources\Clocking;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\TimeTracker;
use App\Models\HumanResources\WorkSchedule;
use App\Notifications\LateClockInNotification;
use Illuminate\Support\Carbon;

trait DeterminesClockingResult
{
    private function calculateLateClocking(Employee $employee, Carbon $clockedInAt, ?WorkSchedule $selectedSchedule = null, ?int $gracePeriodMinutes = null): bool
    {
        if ($employee->employment_type === EmploymentTypeEnum::PART_TIME) {
            return false;
        }

        $gracePeriod = $gracePeriodMinutes ?? $employee->organisation->late_grace_period_minutes ?? 15;
        // The shift they clocked into wins; after that it is this employee's own hours, and only
        // then the organisation's. Judging a four day week against the organisation's Friday
        // made somebody late for a day they do not work.
        $schedule = $selectedSchedule ?? $employee->getEffectiveWorkSchedule();

        if (!$schedule) {
            return false;
        }

        $timezone = $schedule->timezone?->name ?? $employee->organisation->timezone?->name ?? config('app.timezone');
        $todayIso = $clockedInAt->dayOfWeekIso;
        $todaySchedule = $schedule->days()->where('day_of_week', $todayIso)->first();

        if (!$todaySchedule || !$todaySchedule->is_working_day) {
            return false;
        }

        $scheduledStart = $clockedInAt->copy()->setTimezone($timezone)->setTimeFromTimeString($todaySchedule->start_time);
        $allowedTime = $scheduledStart->copy()->addMinutes($gracePeriod);

        return $clockedInAt->gt($allowedTime);
    }

    private function isLateClockIn(Employee $employee, Clocking $clocking, Carbon $clockedInAt): bool
    {
        return $this->resolveClockingActionType($clocking) !== ClockingActionEnum::CLOCK_OUT
            && $this->calculateLateClocking($employee, $clockedInAt, $clocking->workSchedule);
    }

    /**
     * The clocking is already saved here, so a notification that can not be sent is reported and never undoes it.
     */
    private function notifyLateClockIn(Employee $employee, Clocking $clocking): void
    {
        rescue(function () use ($employee, $clocking) {
            if ($clocking->is_late && $clocking->workSchedule && $employee->user) {
                $employee->user->notify(new LateClockInNotification($clocking));
            }
        });
    }

    private function resolveClockingActionType(Clocking $clocking): ?ClockingActionEnum
    {
        $timeTracker = null;
        if ($clocking->time_tracker_id) {
            $timeTracker = TimeTracker::find($clocking->time_tracker_id);
        }

        if (!$timeTracker) {
            return null;
        }

        if ($timeTracker->start_clocking_id == $clocking->id) {
            return ClockingActionEnum::CLOCK_IN;
        }

        if ($timeTracker->end_clocking_id == $clocking->id) {
            return ClockingActionEnum::CLOCK_OUT;
        }

        return null;
    }
}
