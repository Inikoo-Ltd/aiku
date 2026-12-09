<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\JobOrderItemTask;

use App\Actions\OrgAction;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Events\BroadcastManufactureFloorChanged;
use App\Models\HumanResources\Employee;
use App\Models\Production\JobOrderItemTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class SplitJobOrderItemTask extends OrgAction
{
    private JobOrderItemTask $jobOrderItemTask;

    /**
     * Shares one step of a line between artisans who work it at the same time (HELP-5178): each gets
     * a quantity of the step, the rest of the line stays one job. An empty list gives the step back
     * to its single operator. Re-balancing is the same call with new quantities.
     *
     * @param  array<int, array{employee_id: int, quantity: float}>  $allotments
     */
    public function handle(JobOrderItemTask $jobOrderItemTask, array $allotments): JobOrderItemTask
    {
        DB::transaction(function () use ($jobOrderItemTask, $allotments) {
            JobOrderItemTask::lockForUpdate()->find($jobOrderItemTask->id);
            $jobOrderItemTask->allotments()->delete();
            foreach ($allotments as $allotment) {
                $jobOrderItemTask->allotments()->create([
                    'employee_id' => $allotment['employee_id'],
                    'quantity'    => $allotment['quantity'],
                ]);
            }
        });

        BroadcastManufactureFloorChanged::dispatch($jobOrderItemTask->production_id);

        return $jobOrderItemTask->unsetRelation('allotments');
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
        ]);
    }

    public function rules(): array
    {
        return [
            'allotments'               => ['present', 'array'],
            'allotments.*.employee_id' => ['required', 'integer', 'distinct', Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id)],
            'allotments.*.quantity'    => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $task        = $this->jobOrderItemTask;
        $allotments  = collect($this->get('allotments'));
        $error       = fn (string $message) => $validator->errors()->add('allotments', $message);

        if (!in_array($task->jobOrder->state, JobOrderStateEnum::open()) || (float) $task->jobOrderItem->quantity_received > 0 || $task->state == JobOrderItemTaskStateEnum::DONE) {
            $error(__('This step is finished, it can no longer be split.'));

            return;
        }

        if ($allotments->isEmpty()) {
            if ($task->sessions()->where('state', ManufactureTaskSessionStateEnum::OPEN)->count() > 1) {
                $error(__('Several artisans are working on :step now, wait until only one is.', ['step' => $task->stepName()]));
            }

            return;
        }

        if (!$task->canBeShared()) {
            $error(__(':step is weighed or shared with other lines, it cannot be split between artisans.', ['step' => $task->stepName()]));

            return;
        }

        if ($allotments->count() < 2) {
            $error(__('Choose at least two artisans, or assign the step to one.'));

            return;
        }

        $required = round((float) $task->quantity_required, 3);
        if (abs($allotments->sum(fn (array $allotment) => (float) $allotment['quantity']) - $required) > 0.001) {
            $error(__('The artisans must share exactly :total.', ['total' => $required]));

            return;
        }

        if ($required == floor($required) && $allotments->contains(fn (array $allotment) => (float) $allotment['quantity'] != floor((float) $allotment['quantity']))) {
            $error(__('Give each artisan a whole number.'));

            return;
        }

        $allowed = $task->manufactureTask->artisans;
        foreach ($allotments as $allotment) {
            if ($allowed->isNotEmpty() && !$allowed->contains('id', $allotment['employee_id'])) {
                $error(__('Only :names can do :step', ['names' => $allowed->pluck('contact_name')->implode(', '), 'step' => $task->stepName()]));

                return;
            }
        }

        $byEmployee = $allotments->keyBy('employee_id');
        foreach ($task->madeByEmployee() as $employeeId => $made) {
            if ($made > 0 && (float) ($byEmployee->get($employeeId)['quantity'] ?? 0) < $made) {
                $error(__(':artisan already made :made of :step, give them at least that.', [
                    'artisan' => Employee::find($employeeId)?->contact_name ?? __('Someone'),
                    'made'    => $made,
                    'step'    => $task->stepName(),
                ]));

                return;
            }
        }

        $workingOutside = $task->sessions()
            ->where('state', ManufactureTaskSessionStateEnum::OPEN)
            ->whereNotIn('employee_id', $byEmployee->keys())
            ->with('employee')
            ->first();
        if ($workingOutside) {
            $error(__(':artisan is working on :step now, include them.', ['artisan' => $workingOutside->employee?->contact_name ?? __('Someone'), 'step' => $task->stepName()]));
        }
    }

    public function asController(JobOrderItemTask $jobOrderItemTask, ActionRequest $request): JobOrderItemTask
    {
        $this->jobOrderItemTask = $jobOrderItemTask;
        $this->initialisationFromProduction($jobOrderItemTask->production, $request);

        return $this->handle($jobOrderItemTask, $this->validatedData['allotments']);
    }

    /**
     * @param  array<int, array{employee_id: int, quantity: float}>  $allotments
     */
    public function action(JobOrderItemTask $jobOrderItemTask, array $allotments): JobOrderItemTask
    {
        $this->asAction         = true;
        $this->jobOrderItemTask = $jobOrderItemTask;
        $this->initialisationFromProduction($jobOrderItemTask->production, ['allotments' => $allotments]);

        return $this->handle($jobOrderItemTask, $this->validatedData['allotments']);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
