<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\Production\Artisan\GetArtisanDepartments;
use App\Actions\Production\ManufactureArtisanDay\HydrateManufactureArtisanDays;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\HumanResources\Leave\LeaveStatusEnum;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\Holiday;
use App\Models\HumanResources\Leave;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\Production;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Who can be given work on a day and for how many minutes: the shift less its unpaid break, up to the productive time
 * set for the production, with holidays, approved leave and whoever the manager marked off taken out.
 */
class GetDayPlanArtisans
{
    use AsObject;

    /**
     * @param  array<int, int>  $offEmployeeIds
     * @param  array<int, int>  $alsoEmployeeIds  artisans to list even when they have not used the tablet lately
     * @param  bool  $fromNow  on the day itself, only the time left of the shift
     *
     * @return Collection<int, array{id: int, name: string, start: int, end: int, capacity: int, paid_minutes: int|null, reason: string|null, department_ids: array<int, int>}> keyed by employee id, start and end in minutes since midnight
     */
    public function handle(Production $production, string $date, array $offEmployeeIds = [], array $alsoEmployeeIds = [], bool $fromNow = false): Collection
    {
        $timezone    = ManufacturePayrollAdjustment::timezone($production);
        $now         = now($timezone);
        $roster      = HydrateManufactureArtisanDays::rosterEmployeeIds($production, $now->copy(), $now->copy());
        $departments = GetArtisanDepartments::make()->departmentIdsByArtisan($production);
        $employees   = Employee::where('organisation_id', $production->organisation_id)
            ->where('state', EmployeeStateEnum::WORKING)
            ->whereIn('id', array_unique([...$roster, ...$departments->keys()->all(), ...$alsoEmployeeIds]))
            ->whereNotIn('id', $production->data['hidden_artisan_ids'] ?? [])
            ->with('organisation.timezone')
            ->orderBy('contact_name')
            ->get();
        $isHoliday = Holiday::where('organisation_id', $production->organisation_id)
            ->whereDate('from', '<=', $date)
            ->whereDate('to', '>=', $date)
            ->exists();
        $leaves = Leave::whereIn('employee_id', $employees->pluck('id'))
            ->where('status', LeaveStatusEnum::APPROVED)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->get()
            ->groupBy('employee_id');
        $productiveMinutes = $production->dayPlanProductiveMinutes();

        return $employees->mapWithKeys(function (Employee $employee) use ($date, $now, $timezone, $fromNow, $isHoliday, $leaves, $offEmployeeIds, $productiveMinutes, $departments) {
            $shift    = $employee->scheduledShiftOn($date);
            $expected = HydrateManufactureArtisanDays::expectedMinutes($shift);
            $leave    = $leaves->get($employee->id, collect());
            $halfDays = $leave->filter(fn (Leave $leave) => $leave->is_half_day);
            $reason   = match (true) {
                in_array($employee->id, $offEmployeeIds)                          => 'off',
                $isHoliday                                                        => 'holiday',
                $leave->count() > $halfDays->count() || $halfDays->count() > 1    => 'leave',
                $shift === null                                                   => 'no_shift',
                $shift === []                                                     => 'day_off',
                default                                                           => null,
            };

            $start       = $end = $capacity = 0;
            $paidMinutes = null;
            if (!$reason) {
                $midnight = $shift['start']->copy()->setTimezone($timezone)->startOfDay();
                $start    = (int) $midnight->diffInMinutes($shift['start']);
                $end      = (int) $midnight->diffInMinutes($shift['end']);
                $capacity    = min($expected, $productiveMinutes);
                $paidMinutes = $expected;
                if ($halfDay = $halfDays->first()) {
                    $middle   = intdiv($start + $end, 2);
                    $capacity    = intdiv($capacity, 2);
                    $paidMinutes = intdiv($paidMinutes, 2);
                    $halfDay->session === 'Morning' ? $start = $middle : $end = $middle;
                }
                if ($fromNow && $now->toDateString() === $date) {
                    $start    = max($start, (int) $midnight->diffInMinutes($now));
                    $capacity = max(0, min($capacity, $end - $start));
                }
            }

            return [$employee->id => [
                'id'             => $employee->id,
                'name'           => $employee->contact_name,
                'start'          => $start,
                'end'            => $end,
                'capacity'       => $capacity,
                'paid_minutes'   => $paidMinutes,
                'reason'         => $reason ?? ($halfDays->isNotEmpty() ? 'half_day' : null),
                'department_ids' => $departments->get($employee->id, []),
            ]];
        });
    }
}
