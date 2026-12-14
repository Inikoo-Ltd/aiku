<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureTaskSession;

use App\Actions\Goods\ProductDevelopment\Recipe\RecordTrialRunFormulation;
use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\FillToOrder;
use App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities;
use App\Actions\Production\JobOrderItemTask\ShareMixPool;
use App\Actions\Production\ManufactureArtisanDay\HydrateManufactureArtisanDays;
use App\Enums\Production\Artisan\ArtisanPayTypeEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionTimeEditReasonEnum;
use App\Models\HumanResources\Employee;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\Production;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class AddMissedManufactureTaskSession extends OrgAction
{
    use WithManufacturePayrollLock;
    use WithManufactureNotPaidWarning;

    /**
     * Work an artisan did on a job step without recording it on the tablet (HELP-5249, INI-738) is added by a supervisor as a
     * finished session with the times really worked and what was made, instead of a short session started on the tablet
     * afterwards and stretched. It fits in what is left on the step: a step already finished needs its job raised first.
     * A shared mix or a combined batch is shared out between lines, so it is still entered on the tablet. A step
     * recorded by quantity only has no timer, so the session has no hours, as when it is closed on the tablet.
     *
     * @param  array{employee_id: int, job_order_item_task_id: int, started_at: string, ended_at: string, quantity_made: float|string, note?: string|null, impossible_rate_confirmed?: bool, not_paid_confirmed?: bool, lock_reason?: string|null}  $modelData
     */
    public function handle(Production $production, array $modelData): ManufactureTaskSession
    {
        return DB::transaction(function () use ($production, $modelData) {
            $employee  = Employee::find($modelData['employee_id']);
            $worker    = $employee->getUser();
            $startedAt = Carbon::parse($modelData['started_at'])->setTimezone(config('app.timezone'))->startOfMinute();
            $endedAt   = Carbon::parse($modelData['ended_at'])->setTimezone(config('app.timezone'))->startOfMinute();
            $quantity  = (float) $modelData['quantity_made'];

            if (!HydrateManufactureArtisanDays::isArtisan($production, $employee)) {
                $this->refuse('employee_id', __('This person is not an artisan of this production'));
            }
            if (!$worker) {
                $this->refuse('employee_id', __('This artisan has no user for the tablet'));
            }
            if ($this->payrollEditor && $this->payrollEditor->id == $worker->id) {
                $this->refuse('employee_id', __('You cannot add a session for yourself, ask a supervisor'));
            }
            if ($endedAt->lessThanOrEqualTo($startedAt)) {
                $this->refuse('ended_at', __('The end must be after the start'));
            }
            if ($endedAt->greaterThan(now())) {
                $this->refuse('ended_at', __('The end cannot be in the future'));
            }

            $jobOrderId = JobOrderItemTask::whereKey($modelData['job_order_item_task_id'])->value('job_order_id');
            JobOrder::whereKey($jobOrderId)->lockForUpdate()->first();
            $task = JobOrderItemTask::lockForUpdate()->with(['jobOrder', 'jobOrderItem.artefact', 'jobOrderItem.tasks', 'manufactureTask.artisans', 'allotments'])->find($modelData['job_order_item_task_id']);
            $this->checkStep($production, $task, $employee, $quantity);

            if ($task->manufactureTask->is_quantity_only) {
                $startedAt = $endedAt->copy();
            }

            User::whereKey($worker->id)->lockForUpdate()->first();
            $overlapping = $startedAt->lessThan($endedAt) ? ManufactureTaskSession::overlapping($worker->id, $startedAt, $endedAt) : null;
            if ($overlapping) {
                $this->refuse('started_at', __('This overlaps their :what from :from to :to', [
                    'what' => $overlapping->manufactureTask?->name ?? $overlapping->activityLabel(),
                    'from' => $this->localTime($overlapping->started_at),
                    'to'   => $overlapping->ended_at ? $this->localTime($overlapping->ended_at) : __('now'),
                ]));
            }

            if (!$task->manufactureTask->is_quantity_only && empty($modelData['not_paid_confirmed']) && ($warning = $this->notPaidWarning($production, $employee, $worker, $startedAt, $endedAt))) {
                $this->refuse('not_paid', $warning);
            }

            $session = new ManufactureTaskSession([
                'group_id'               => $production->group_id,
                'organisation_id'        => $production->organisation_id,
                'production_id'          => $production->id,
                'job_order_item_task_id' => $task->id,
                'manufacture_task_id'    => $task->manufacture_task_id,
                'user_id'                => $worker->id,
                'employee_id'            => $employee->id,
                'state'                  => ManufactureTaskSessionStateEnum::CLOSED,
                'activity_type'          => $task->isPaidAsDevelopment() ? ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT : ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
                'started_at'             => $startedAt,
                'ended_at'               => $endedAt,
                'quantity_made'          => $quantity,
                'quantity_rejected'      => 0,
                'is_combined'            => false,
                'time_edit_reason'       => ManufactureTaskSessionTimeEditReasonEnum::FORGOT_TO_START,
                'time_edit_note'         => trim($modelData['note'] ?? '') ?: null,
                'time_edited_by'         => $this->payrollEditor?->id,
                'time_edited_at'         => now(),
            ]);
            $session->setRelation('jobOrderItemTask', $task);
            $session->standard_rate = $session->activity_type == ManufactureTaskSessionActivityTypeEnum::PRODUCTION ? $session->recipeStandardRate() : null;
            CloseManufactureTaskSession::make()->applyPayTerms($session, $employee->artisan_pay_type ?? ArtisanPayTypeEnum::PIECE_RATE);
            CalculateManufactureTaskSessionBreakMinutes::run($session, $endedAt);

            if (!$task->manufactureTask->is_quantity_only && empty($modelData['impossible_rate_confirmed']) && CloseManufactureTaskSession::make()->isImpossibleRate($session)) {
                $this->refuse('impossible_rate', __(':made in :minutes min is :rate per hour against a target of :target, save again if this is right', [
                    'made'    => $quantity,
                    'minutes' => round($session->paidHours() * 60, 1),
                    'rate'    => number_format($quantity / max($session->paidHours(), 1 / 3600)),
                    'target'  => (float) $session->standard_rate,
                ]));
            }

            return $this->changeInPayWeek($production, $session, $worker->id, 'missed_session', [$startedAt, $endedAt], ['started_at', 'ended_at', 'quantity_made', 'hours', 'band_code', 'pay'], $modelData['lock_reason'] ?? null, function () use ($session, $task) {
                $session->save();

                $task = CalculateJobOrderItemTaskQuantities::run($task);
                FillToOrder::make()->release($task->jobOrderItem);

                return EditManufactureTaskSessionTimes::make()->recalculate($session);
            });
        });
    }

    /**
     * The same rules as starting and closing the step on the tablet, but for a supervisor: any artisan allowed
     * on the step, any step of a job on the floor, and no more than is left on it or on the artisan's share.
     */
    private function checkStep(Production $production, ?JobOrderItemTask $task, Employee $employee, float $quantity): void
    {
        if (!$task || !$task->jobOrder || $task->jobOrder->production_id != $production->id) {
            $this->refuse('job_order_item_task_id', __('Pick a step of a job of this production'));
        }
        if ($task->jobOrder->state != JobOrderStateEnum::CONFIRMED || (float) $task->jobOrderItem->quantity_received > 0) {
            $this->refuse('job_order_item_task_id', __(':reference is not on the floor or is already being received', ['reference' => $task->jobOrder->reference]));
        }
        if ($task->jobOrder->isOnHold()) {
            $this->refuse('job_order_item_task_id', __('Job order :reference is on hold', ['reference' => $task->jobOrder->reference]));
        }
        if ($task->combined_task_id !== null || $task->combinedMembers()->exists() || ShareMixPool::poolKey($task)) {
            $this->refuse('job_order_item_task_id', __('This step is shared between lines, enter it on the tablet'));
        }
        if (RecordTrialRunFormulation::isNeededToStart($task->jobOrder)) {
            $this->refuse('job_order_item_task_id', __('Record the formulation of this trial run first'));
        }
        if ($task->allotments->isEmpty() && ManufactureTaskSession::where('job_order_item_task_id', $task->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)->exists()) {
            $this->refuse('job_order_item_task_id', __('Someone is working on this step on the tablet now, add it once they finish'));
        }
        if (!$task->isAllowedFor($employee)) {
            $this->refuse('employee_id', __('Only :names can do :step', ['names' => $task->manufactureTask->artisans->pluck('contact_name')->implode(', '), 'step' => $task->stepName()]));
        }
        if ($task->state == JobOrderItemTaskStateEnum::TODO && ($blocking = $task->blockingStep($task->jobOrderItem->tasks))) {
            $this->refuse('job_order_item_task_id', __('Finish :step first', ['step' => $blocking->stepName()]));
        }

        if ($quantity <= 0) {
            $this->refuse('quantity_made', __('Enter what was made'));
        }
        $left = max(0, round((float) $task->quantity_required - (float) $task->quantity_made, 3));
        if ($left <= 0) {
            $this->refuse('quantity_made', __(':step on :reference is already finished, raise the job quantity first', ['step' => $task->stepName(), 'reference' => $task->jobOrder->reference]));
        }
        if (!$task->isRecordedInKg() && $quantity > $left) {
            $this->refuse('quantity_made', __('Only :left left on :step of :reference, raise the job quantity first', ['left' => $left, 'step' => $task->stepName(), 'reference' => $task->jobOrder->reference]));
        }
        $packSize = $task->packSize();
        if ($packSize && $quantity != floor($quantity) && abs($quantity - $left) > 0.001) {
            $this->refuse('quantity_made', __('This step is counted in whole packs of :size, enter a whole number', ['size' => $packSize]));
        }
        $mixBatchKg = $task->mixBatchKg();
        if ($mixBatchKg && !JobOrderItemTask::isWholeMixBatches($quantity, $mixBatchKg)) {
            $this->refuse('quantity_made', JobOrderItemTask::wholeMixBatchesMessage($mixBatchKg));
        }

        if ($task->allotments->isNotEmpty()) {
            $allotment = $task->allotmentFor($employee);
            if (!$allotment) {
                $this->refuse('employee_id', __('This step is split between :names', ['names' => $task->allotments->map(fn ($share) => $share->employee?->contact_name)->filter()->implode(', ')]));
            }
            $shareLeft = max(0, round((float) $allotment->quantity - $task->madeByEmployee()->get($employee->id, 0), 3));
            if ($quantity > $shareLeft) {
                $this->refuse('quantity_made', __('Only :left left on :name\'s share of :step', ['left' => $shareLeft, 'name' => $employee->contact_name, 'step' => $task->stepName()]));
            }
        }
    }

    private function localTime(Carbon $moment, string $format = 'D j M H:i'): string
    {
        return $moment->copy()->setTimezone($this->organisation->timezone?->name ?? config('app.timezone'))->format($format);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function rules(): array
    {
        return [
            'employee_id'               => ['required', 'integer', Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id)],
            'job_order_item_task_id'    => ['required', 'integer'],
            'started_at'                => ['required', 'date'],
            'ended_at'                  => ['required', 'date'],
            'quantity_made'             => ['required', 'numeric', 'min:0'],
            'note'                      => ['sometimes', 'nullable', 'string', 'max:1000'],
            'impossible_rate_confirmed' => ['sometimes', 'boolean'],
            'not_paid_confirmed'        => ['sometimes', 'boolean'],
            'lock_reason'               => ['sometimes', 'nullable', 'string', 'max:1000'],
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

    public function action(Production $production, array $modelData, ?User $editor = null): ManufactureTaskSession
    {
        $this->asAction      = true;
        $this->payrollEditor = $editor;
        $this->initialisationFromProduction($production, $modelData);

        return $this->handle($production, $this->validatedData);
    }

    public function asController(Production $production, ActionRequest $request): ManufactureTaskSession
    {
        $this->payrollEditor = $request->user();
        $this->initialisationFromProduction($production, $request);

        return $this->handle($production, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
