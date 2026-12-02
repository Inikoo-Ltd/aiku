<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Actions\Production\JobOrder\UpdateJobOrder;
use App\Actions\Production\JobOrderItemTask\AssignJobOrderItemTask;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Events\BroadcastManufactureFloorChanged;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureDayPlan;
use App\Models\Production\ManufactureDayPlanStep;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The only way a day plan reaches the job orders: each planned step is given to its artisan and its job dated. Every
 * step is checked again first, since jobs may have moved on since the proposal; those that cannot be applied stay on
 * the plan with why. Nobody on a step loses it, and a job already planned for a later day keeps that day.
 */
class ApproveManufactureDayPlan extends OrgAction
{
    use WithDayPlanAuthorisation;

    private ManufactureDayPlan $plan;

    public function handle(ManufactureDayPlan $plan, ?User $user = null): ManufactureDayPlan
    {
        return DB::transaction(function () use ($plan, $user) {
            $plan = ManufactureDayPlan::lockForUpdate()->findOrFail($plan->id);
            if ($plan->isApproved()) {
                throw ValidationException::withMessages(['plan' => __('This plan is already approved')]);
            }
            if ($plan->date->toDateString() < IndexJobOrderPlan::today($plan->production)) {
                throw ValidationException::withMessages(['plan' => __('This day is over')]);
            }

            $leads = $plan->steps()->whereNull('lead_id')->whereNull('unplaced_reason')->orderBy('position')->orderBy('id')->get();
            if ($leads->isEmpty()) {
                throw ValidationException::withMessages(['plan' => __('There is nothing planned to approve')]);
            }

            $this->apply($plan, $leads);
            $plan->update([
                'state'               => ManufactureDayPlanStateEnum::APPROVED,
                'approved_at'         => now(),
                'approved_by_user_id' => $user?->id,
                'approved_steps'      => $this->approvedSteps($plan),
            ]);

            return $plan;
        });
    }

    /**
     * The plan as it is approved, with the names to show it by: later moves change its rows, and sending a job back to
     * the backlog deletes them. The quantity is the day's part of what is left.
     *
     * @return array<int, array<string, mixed>>
     */
    private function approvedSteps(ManufactureDayPlan $plan): array
    {
        return $plan->steps()
            ->whereNull('lead_id')
            ->whereNull('unplaced_reason')
            ->with(['employee', 'members.jobOrderItemTask', 'jobOrderItemTask.jobOrder', 'jobOrderItemTask.jobOrderItem.artefact.artefactFamily', 'jobOrderItemTask.manufactureTask', 'jobOrderItemTask.recipeStep'])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(function (ManufactureDayPlanStep $row) {
                $task  = $row->jobOrderItemTask;
                $tasks = $row->members->map(fn (ManufactureDayPlanStep $member) => $member->jobOrderItemTask)->prepend($task);
                $left  = $tasks->sum(fn (JobOrderItemTask $task) => max(0, (float) $task->quantity_required - (float) $task->quantity_made));
                $part  = $row->minutes ? min(1, (int) $row->planned_minutes / $row->minutes) : 1;

                return [
                    'task_ids'      => $tasks->pluck('id')->all(),
                    'employee_id'   => $row->employee_id,
                    'employee'      => $row->employee?->contact_name,
                    'minutes'       => $row->planned_minutes,
                    'source'        => $row->minutes_source?->value,
                    'quantity'      => round($left * $part, 3),
                    'not_applied'   => $row->data['not_applied'] ?? null,
                    'step'          => $task->stepName(),
                    'artefact_code' => $task->jobOrderItem?->artefact?->code,
                    'reference'     => $task->jobOrder?->reference,
                    'unit'          => $task->unit(),
                    'pack_size'     => $task->packSize(),
                    'unit_name'     => $task->unitName(),
                    'piece_name'    => $task->pieceName(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, ManufactureDayPlanStep>  $leads
     */
    public function apply(ManufactureDayPlan $plan, Collection $leads): void
    {
        $date  = $plan->date->toDateString();
        $rows  = $leads->mapWithKeys(fn (ManufactureDayPlanStep $lead) => [$lead->id => collect([$lead])->concat($lead->members()->orderBy('id')->get())]);
        $tasks = JobOrderItemTask::whereIn('id', $rows->flatten(1)->pluck('job_order_item_task_id'))->pluck('job_order_id', 'id');
        JobOrder::whereIn('id', $tasks->values()->unique())->orderBy('id')->lockForUpdate()->get();

        foreach ($leads as $lead) {
            $group = JobOrderItemTask::with(['jobOrder', 'jobOrderItem.jobOrder', 'manufactureTask.artisans', 'sessions' => fn ($query) => $query->where('state', ManufactureTaskSessionStateEnum::OPEN)])
                ->whereIn('id', $rows->get($lead->id)->pluck('job_order_item_task_id'))
                ->orderBy('id')
                ->get();
            $refusal = $this->refusal($group, $lead);
            $rows->get($lead->id)->each(fn (ManufactureDayPlanStep $row) => $row->update(['data' => array_filter(['not_applied' => $refusal])]));
            if ($refusal) {
                continue;
            }

            foreach ($group->reject(fn (JobOrderItemTask $task) => $task->state == JobOrderItemTaskStateEnum::DONE) as $task) {
                if ($lead->employee_id && $task->refresh()->assigneeId() !== $lead->employee_id) {
                    AssignJobOrderItemTask::make()->action($task, $lead->employee_id);
                }
                $jobOrder = JobOrder::findOrFail($task->job_order_id);
                if (!$jobOrder->planned_for || $jobOrder->planned_for->toDateString() < $date) {
                    UpdateJobOrder::make()->action($jobOrder->organisation, $jobOrder, ['planned_for' => $date]);
                }
            }
        }
        BroadcastManufactureFloorChanged::dispatchOncePerTransaction($plan->production_id);
    }

    /**
     * @param  Collection<int, JobOrderItemTask>  $group
     */
    private function refusal(Collection $group, ManufactureDayPlanStep $lead): ?string
    {
        $open = $group->filter(fn (JobOrderItemTask $task) => $task->jobOrder && $task->jobOrderItem && $task->state != JobOrderItemTaskStateEnum::DONE);
        $jobOrders = $open->map(fn (JobOrderItemTask $task) => $task->jobOrder);
        $workingOn = $group->flatMap(fn (JobOrderItemTask $task) => $task->sessions);

        return match (true) {
            $open->isEmpty() => __('Already finished'),
            $jobOrders->contains(fn (JobOrder $jobOrder) => $jobOrder->isOnHold()) => __('Its job order is on hold'),
            $jobOrders->contains(fn (JobOrder $jobOrder) => !in_array($jobOrder->state, [JobOrderStateEnum::IN_PROCESS, JobOrderStateEnum::CONFIRMED]) || $jobOrder->isAwaitingRelease()) => __('Its job order is not open'),
            $workingOn->isNotEmpty() && $workingOn->contains(fn ($session) => $session->employee_id !== $lead->employee_id) => __('Somebody else is working on it'),
            $lead->employee_id && $lead->employee?->state !== EmployeeStateEnum::WORKING => __('Its artisan no longer works here'),
            $lead->employee_id && $open->contains(fn (JobOrderItemTask $task) => !$task->isAllowedFor($lead->employee)) => __('Its artisan is not one of those allowed to do it'),
            default => null,
        };
    }

    public function action(ManufactureDayPlan $plan, ?User $user = null): ManufactureDayPlan
    {
        $this->asAction = true;
        $this->initialisationFromProduction($plan->production, []);

        return $this->handle($plan, $user);
    }

    public function asController(ManufactureDayPlan $manufactureDayPlan, ActionRequest $request): ManufactureDayPlan
    {
        $this->initialisationFromProduction($manufactureDayPlan->production, $request);

        return $this->handle($manufactureDayPlan, $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
