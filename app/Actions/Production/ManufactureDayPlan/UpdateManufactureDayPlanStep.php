<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Actions\Production\JobOrderItemTask\AssignJobOrderItemTask;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanMinutesSourceEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanUnplacedReasonEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Events\BroadcastManufactureFloorChanged;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureDayPlan;
use App\Models\Production\ManufactureDayPlanStep;
use App\Models\Production\ManufactureTaskSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Moves a piece of work to an artisan, another place in their day or off the plan, locks it, or sets how long it
 * takes. A moved step is locked, so proposing again keeps it. On an approved plan the change reaches the floor at
 * once and, like every change here, is kept in the step's history.
 */
class UpdateManufactureDayPlanStep extends OrgAction
{
    use WithDayPlanAuthorisation;

    /**
     * @param  array{employee_id?: int|null, position?: int, is_locked?: bool, minutes?: int|null}  $modelData
     */
    public function handle(ManufactureDayPlanStep $step, array $modelData): ManufactureDayPlanStep
    {
        return DB::transaction(function () use ($step, $modelData) {
            $plan = ManufactureDayPlan::lockForUpdate()->findOrFail($step->manufacture_day_plan_id);
            if ($plan->date->toDateString() < IndexJobOrderPlan::today($plan->production)) {
                throw ValidationException::withMessages(['step' => __('This day is over')]);
            }
            $step = ManufactureDayPlanStep::findOrFail($step->lead_id ?? $step->id);
            $unit = $this->unit($plan, $step);
            $from = $step->employee_id;

            if (array_key_exists('minutes', $modelData)) {
                $step->minutes        = $modelData['minutes'];
                $step->minutes_source = $modelData['minutes'] ? ManufactureDayPlanMinutesSourceEnum::MANUAL : null;
            }
            if (array_key_exists('employee_id', $modelData)) {
                $this->move($plan, $step, $modelData['employee_id'], $modelData['position'] ?? null);
            }
            if (array_key_exists('is_locked', $modelData)) {
                $step->is_locked = $modelData['is_locked'];
            }
            if ($unit && $step->minutes_source !== ManufactureDayPlanMinutesSourceEnum::MANUAL) {
                $estimate             = GetDayPlanWork::estimate($unit, $step->employee_id);
                $step->minutes        = $estimate['minutes'] ?? null;
                $step->minutes_source = $estimate['source'] ?? ($unit['is_untimed'] ? ManufactureDayPlanMinutesSourceEnum::UNTIMED : null);
            }
            $step->save();
            $step->members()->update(Arr::only($step->getAttributes(), ['employee_id', 'position', 'unplaced_reason']));

            foreach (array_unique(array_filter([$from, $step->employee_id])) as $employeeId) {
                $this->fillDay($plan, $employeeId);
            }

            $step->refresh();
            if ($plan->isApproved() && array_key_exists('employee_id', $modelData)) {
                if ($step->unplaced_reason) {
                    $this->takeBack($step, $from);
                } else {
                    ApproveManufactureDayPlan::make()->apply($plan, collect([$step]));
                }
                BroadcastManufactureFloorChanged::dispatchOncePerTransaction($plan->production_id);
                if ($notApplied = $step->refresh()->data['not_applied'] ?? null) {
                    throw ValidationException::withMessages(['step' => $notApplied]);
                }
            }

            return $step;
        });
    }

    /**
     * Taken off an approved plan, a step given to the artisan goes back to nobody; the artisan of the whole job stays.
     */
    private function takeBack(ManufactureDayPlanStep $step, ?int $employeeId): void
    {
        JobOrderItemTask::whereIn('id', [$step->job_order_item_task_id, ...$step->members()->pluck('job_order_item_task_id')->all()])
            ->where('state', '!=', JobOrderItemTaskStateEnum::DONE)
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId), fn ($query) => $query->whereRaw('false'))
            ->get()
            ->each(fn (JobOrderItemTask $task) => AssignJobOrderItemTask::make()->action($task, null));
    }

    private function unit(ManufactureDayPlan $plan, ManufactureDayPlanStep $step): ?array
    {
        $taskIds = [$step->job_order_item_task_id, ...$step->members()->pluck('job_order_item_task_id')->all()];

        return GetDayPlanWork::run($plan->production, $plan->date->toDateString(), $taskIds)
            ->first(fn (array $unit) => $unit['tasks']->contains('id', $step->job_order_item_task_id));
    }

    private function move(ManufactureDayPlan $plan, ManufactureDayPlanStep $step, ?int $employeeId, ?int $position): void
    {
        $taskIds = [$step->job_order_item_task_id, ...$step->members()->pluck('job_order_item_task_id')->all()];
        $task    = JobOrderItemTask::with('manufactureTask.artisans')->findOrFail($step->job_order_item_task_id);
        $isOn    = ManufactureTaskSession::whereIn('job_order_item_task_id', $taskIds)->where('state', ManufactureTaskSessionStateEnum::OPEN)->exists();

        if ($isOn && $employeeId !== $step->employee_id) {
            throw ValidationException::withMessages(['step' => __('Somebody is working on this step')]);
        }
        $allowed = $task->manufactureTask->artisans;
        if ($employeeId && $allowed->isNotEmpty() && !$allowed->contains('id', $employeeId)) {
            throw ValidationException::withMessages(['step' => __('Only :names can do :step', ['names' => $allowed->pluck('contact_name')->implode(', '), 'step' => $task->stepName()])]);
        }

        $others = $plan->steps()
            ->whereNull('lead_id')
            ->whereKeyNot($step->id)
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId)->whereNull('unplaced_reason'), fn ($query) => $query->whereNotNull('unplaced_reason'))
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        $position = min(max(1, $position ?? $others->count() + 1), $others->count() + 1);
        foreach ($others->values() as $index => $other) {
            $place = $index + 1 < $position ? $index + 1 : $index + 2;
            ManufactureDayPlanStep::where('id', $other->id)->orWhere('lead_id', $other->id)->update(['position' => $place]);
        }

        $step->fill([
            'employee_id'     => $employeeId,
            'position'        => $position,
            'unplaced_reason' => $employeeId ? null : ManufactureDayPlanUnplacedReasonEnum::REMOVED,
            'is_locked'       => true,
            'data'            => [],
        ]);
    }

    /**
     * Works out again how much of each piece of work fits in the artisan's day, in order. What does not fit shows as an overload.
     */
    private function fillDay(ManufactureDayPlan $plan, int $employeeId): void
    {
        $artisan = GetDayPlanArtisans::run($plan->production, $plan->date->toDateString(), $plan->off_employee_ids, [$employeeId])->get($employeeId);
        $left    = $artisan['capacity'] ?? 0;
        $steps   = $plan->steps()->whereNull('lead_id')->whereNull('unplaced_reason')->where('employee_id', $employeeId)->orderBy('position')->orderBy('id')->get();
        foreach ($steps as $step) {
            $planned = $step->minutes !== null && $left > 0 ? min($step->minutes, $left) : $step->minutes;
            ManufactureDayPlanStep::whereKey($step->id)->update(['planned_minutes' => $planned]);
            $left -= (int) $planned;
        }
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['sometimes', 'nullable', 'integer', Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id)->where('state', 'working')],
            'position'    => ['sometimes', 'integer', 'min:1', 'max:999'],
            'is_locked'   => ['sometimes', 'boolean'],
            'minutes'     => ['sometimes', 'nullable', 'integer', 'min:1', 'max:6000'],
        ];
    }

    public function action(ManufactureDayPlanStep $step, array $modelData): ManufactureDayPlanStep
    {
        $this->asAction = true;
        $this->initialisationFromProduction($step->manufactureDayPlan->production, $modelData);

        return $this->handle($step, $this->validatedData);
    }

    public function asController(ManufactureDayPlanStep $manufactureDayPlanStep, ActionRequest $request): ManufactureDayPlanStep
    {
        $this->initialisationFromProduction($manufactureDayPlanStep->manufactureDayPlan->production, $request);

        return $this->handle($manufactureDayPlanStep, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
