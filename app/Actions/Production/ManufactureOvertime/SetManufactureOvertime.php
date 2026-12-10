<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 10 Nov 2026 09:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureOvertime;

use App\Actions\OrgAction;
use App\Actions\Production\ManufactureArtisanDay\HydrateManufactureArtisanDays;
use App\Actions\Production\ManufactureTaskSession\StopManufactureTaskSessionsAfterShift;
use App\Actions\Production\ManufactureTaskSession\WithManufacturePayrollLock;
use App\Enums\Production\ManufactureOvertime\ManufactureOvertimeCompensationEnum;
use App\Enums\Production\ManufactureOvertime\ManufactureOvertimeDecisionEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\HumanResources\Employee;
use App\Models\Production\ManufactureArtisanDay;
use App\Models\Production\ManufactureOvertime;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * A manager's decision on overtime, for one artisan or several on the same day, each recorded on its own: planned slots
 * (optional, entered ahead or after, each paid at the normal rate or at 1.5 x band 0, HELP-5180), approved as paid or as time off in lieu, or not authorised with a reason. Changes
 * pay, so it goes through the payroll lock.
 */
class SetManufactureOvertime extends OrgAction
{
    use WithManufacturePayrollLock;

    public function handle(Production $production, Employee $employee, string $date, User $user, array $modelData): ManufactureOvertime
    {
        $overtime = ManufactureOvertime::firstOrNew([
            'production_id' => $production->id,
            'employee_id'   => $employee->id,
            'date'          => $date,
        ]);
        $day = ManufactureArtisanDay::where('production_id', $production->id)->where('employee_id', $employee->id)->where('date', $date)->first();

        $decision     = ManufactureOvertimeDecisionEnum::from($modelData['decision']);
        $compensation = $decision == ManufactureOvertimeDecisionEnum::APPROVED ? ManufactureOvertimeCompensationEnum::from($modelData['compensation']) : null;
        $keepsTimes   = $overtime->exists && !array_key_exists('slots', $modelData) && !Arr::get($modelData, 'planned_start');
        $slots        = $keepsTimes ? $overtime->plannedSlots() : $this->plannedSlots($production, $date, $modelData);
        $plannedStart = $slots ? $slots[0]['start'] : null;
        $plannedEnd   = $slots ? max(array_column($slots, 'end')) : null;

        $expectedMinutes = $day?->expected_minutes ?? HydrateManufactureArtisanDays::expectedMinutes($employee->scheduledShiftOn($date));
        if ($expectedMinutes === null) {
            throw ValidationException::withMessages([
                'days' => __(':name has no working hours set: set them on the employee before deciding overtime', ['name' => $employee->contact_name]),
            ]);
        }
        $plannedMinutes  = (int) array_sum(array_map(fn (array $slot) => $slot['start']->diffInMinutes($slot['end']), $slots));
        $approvedMinutes = match (true) {
            $decision != ManufactureOvertimeDecisionEnum::APPROVED => null,
            $day?->clocked_minutes !== null                        => max(0, $day->clocked_minutes - $expectedMinutes, $this->minutesOutsideShift($production, $employee, $date), $plannedMinutes),
            default                                                => $plannedMinutes,
        };

        $this->payrollEditor ??= $user;
        $workerId = $day?->user_id ?? $employee->user_id;
        $fields   = ['planned_start', 'planned_end', 'slots', 'decision', 'compensation', 'toil_ratio', 'reason', 'approved_minutes'];

        $this->changeInPayWeek($production, $overtime, $workerId, 'overtime', [Carbon::parse($date)], $fields, $modelData['lock_reason'] ?? null, function () use ($overtime, $production, $user, $day, $decision, $compensation, $slots, $plannedStart, $plannedEnd, $modelData, $workerId, $expectedMinutes, $approvedMinutes) {
            $keepsRatio = $overtime->exists && $overtime->compensation == ManufactureOvertimeCompensationEnum::TOIL && $overtime->toil_ratio !== null;

            $overtime->fill([
                'group_id'                => $production->group_id,
                'organisation_id'         => $production->organisation_id,
                'user_id'                 => $workerId,
                'planned_start'           => $plannedStart,
                'planned_end'             => $plannedEnd,
                'slots'                   => $slots ? array_map(fn (array $slot) => ['start' => $slot['start']->toIso8601ZuluString(), 'end' => $slot['end']->toIso8601ZuluString(), 'rate' => $slot['rate']], $slots) : null,
                'decision'                => $decision,
                'compensation'            => $compensation,
                'toil_ratio'              => $compensation == ManufactureOvertimeCompensationEnum::TOIL ? ($keepsRatio ? $overtime->toil_ratio : ManufactureOvertime::toilRatio($production)) : null,
                'reason'                  => trim((string) Arr::get($modelData, 'reason')) ?: null,
                'decided_clocked_minutes' => $day?->clocked_minutes,
                'expected_minutes'        => $expectedMinutes,
                'approved_minutes'        => $approvedMinutes,
                'decided_by_user_id'      => $user->id,
                'decided_at'              => now(),
            ]);
            $overtime->save();
            $this->clearShiftEndFlagsCovered($overtime);
        });

        return $overtime;
    }

    /**
     * Jobs flagged as left running at the end of the shift that ran on into the approved overtime are not left running:
     * the flag is taken off, so they are paid without a supervisor setting their times (HELP-5205). One still running
     * past the end of the overtime is flagged again then by production:stop_sessions_after_shift.
     */
    private function clearShiftEndFlagsCovered(ManufactureOvertime $overtime): void
    {
        $slots = $overtime->plannedSlots();
        if (!$overtime->isApproved() || !$slots) {
            return;
        }

        ManufactureTaskSession::where('production_id', $overtime->production_id)
            ->where('employee_id', $overtime->employee_id)
            ->whereNotNull('job_order_item_task_id')
            ->whereBetween('left_open_after_shift_at', [$slots[0]['start'], max(array_column($slots, 'end'))])
            ->whereNull('shift_end_resolved_at')
            ->whereIn('state', [ManufactureTaskSessionStateEnum::OPEN, ManufactureTaskSessionStateEnum::CLOSED])
            ->get()
            ->each(function (ManufactureTaskSession $session) use ($overtime) {
                $workEnd  = $overtime->workEndsAt($session->left_open_after_shift_at);
                $endsBy   = $workEnd->copy()->addMinutes(StopManufactureTaskSessionsAfterShift::GRACE_MINUTES);
                $covered  = $workEnd->greaterThan($session->left_open_after_shift_at)
                    && !$session->shiftEndPause()
                    && ($session->state == ManufactureTaskSessionStateEnum::OPEN ? now()->lessThanOrEqualTo($endsBy) : $session->ended_at->lessThanOrEqualTo($endsBy));
                if ($covered) {
                    $session->update([
                        'left_open_after_shift_at'  => null,
                        'shift_end_answer'          => null,
                        'shift_end_acknowledged_at' => null,
                        'shift_end_acknowledged_by' => null,
                    ]);
                }
            });
    }

    /**
     * Where pay is limited to the shift (HELP-4629), approving the day approves all the time clocked outside it: somebody
     * in early who also left early clocked no more than the shift, yet the early time is paid only when approved.
     */
    private function minutesOutsideShift(Production $production, Employee $employee, string $date): int
    {
        $clockings = HydrateManufactureArtisanDays::clockings([$employee->id], $date, $date);
        $paidTime  = HydrateManufactureArtisanDays::make()->paidTime($production, $clockings, collect());

        return (int) ceil((Arr::first($paidTime)['outside'] ?? 0) / 60);
    }

    /**
     * The planned slots, entered as the organisation's local times on the day. A single slot ending before it starts runs
     * past midnight; with several, each must end after it starts on the day, so no slot lands on the wrong day. Planned
     * times sent without slots are one slot at the day's default rate (1.5 x on a weekend). A decision saved with no
     * slots and no planned times sent (several days answered at once) keeps the times and rates each day already has.
     *
     * @return list<array{start: Carbon, end: Carbon, rate: string}> earliest first
     */
    private function plannedSlots(Production $production, string $date, array $modelData): array
    {
        $entered = Arr::get($modelData, 'slots') ?: (Arr::get($modelData, 'planned_start') && Arr::get($modelData, 'planned_end') ? [[
            'start' => $modelData['planned_start'],
            'end'   => $modelData['planned_end'],
        ]] : []);

        $timezone = $production->organisation->timezone?->name ?? config('app.timezone');
        $several  = count($entered) > 1;
        $slots    = collect($entered)->map(function (array $slot) use ($date, $timezone, $several) {
            $start = Carbon::parse($date.' '.$slot['start'], $timezone);
            $end   = Carbon::parse($date.' '.$slot['end'], $timezone);
            if ($end->equalTo($start) || ($several && $end->lessThan($start))) {
                throw ValidationException::withMessages(['slots' => $several
                    ? __('Each overtime time must end after it starts on the same day: enter a time running past midnight on its own')
                    : __('The planned overtime must end after it starts')]);
            }
            if ($end->lessThan($start)) {
                $end->addDay();
            }

            return ['start' => $start->utc(), 'end' => $end->utc(), 'rate' => $slot['rate'] ?? ManufactureOvertime::defaultRate($date)];
        })->sortBy(fn (array $slot) => $slot['start']->getTimestamp())->values()->all();

        foreach (array_slice($slots, 1) as $index => $slot) {
            if ($slot['start']->lessThan($slots[$index]['end'])) {
                throw ValidationException::withMessages(['slots' => __('Overtime slots cannot overlap')]);
            }
        }

        return $slots;
    }

    public function rules(): array
    {
        return [
            'date'          => ['required_without:days', 'date_format:Y-m-d'],
            'days'          => [$this->asAction ? 'sometimes' : 'required', 'array', 'min:1', 'max:200'],
            'days.*.employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id)],
            'days.*.date'   => ['required', 'date_format:Y-m-d'],
            'decision'      => ['required', Rule::enum(ManufactureOvertimeDecisionEnum::class)],
            'compensation'  => ['required_if:decision,'.ManufactureOvertimeDecisionEnum::APPROVED->value, 'nullable', Rule::enum(ManufactureOvertimeCompensationEnum::class)],
            'reason'        => ['required_if:decision,'.ManufactureOvertimeDecisionEnum::NOT_APPROVED->value, 'nullable', 'string', 'max:1000'],
            'planned_start' => ['nullable', 'required_with:planned_end', 'date_format:H:i'],
            'planned_end'   => ['nullable', 'required_with:planned_start', 'date_format:H:i'],
            'slots'         => ['sometimes', 'nullable', 'array', 'max:6'],
            'slots.*'       => ['array'],
            'slots.*.start' => ['required', 'date_format:H:i'],
            'slots.*.end'   => ['required', 'date_format:H:i'],
            'slots.*.rate'  => ['sometimes', 'nullable', Rule::in([ManufactureOvertime::RATE_NORMAL, ManufactureOvertime::RATE_TIME_AND_HALF])],
            'lock_reason'   => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
            "accounting.{$this->organisation->id}.edit",
        ]);
    }

    public function action(Production $production, Employee $employee, string $date, User $user, array $modelData): ManufactureOvertime
    {
        $this->asAction = true;
        $this->initialisationFromProduction($production, $modelData + ['date' => $date]);
        HydrateManufactureArtisanDays::run($production, Carbon::parse($date), Carbon::parse($date));

        $overtime = $this->handle($production, $employee, $date, $user, $this->validatedData);
        HydrateManufactureArtisanDays::run($production, Carbon::parse($date), Carbon::parse($date));

        return $overtime;
    }

    /**
     * Several artisans and days at once: the same times and decision, each recorded for its artisan and day.
     */
    public function asController(Organisation $organisation, Production $production, ActionRequest $request): void
    {
        $this->initialisationFromProduction($production, $request);
        $days      = collect($this->validatedData['days'] ?? []);
        $employees = Employee::whereIn('id', $days->pluck('employee_id'))->get()->keyBy('id');
        $from      = Carbon::parse($days->min('date'));
        $to        = Carbon::parse($days->max('date'));
        HydrateManufactureArtisanDays::run($production, $from, $to);

        DB::transaction(function () use ($production, $days, $employees, $request) {
            foreach ($days->unique(fn (array $day) => $day['employee_id'].'|'.$day['date']) as $day) {
                $this->handle($production, $employees[$day['employee_id']], $day['date'], $request->user(), $this->validatedData);
            }
        });

        HydrateManufactureArtisanDays::run($production, $from, $to);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
