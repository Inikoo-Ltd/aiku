<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Actions\Production\JobOrderItem\SplitJobOrderItem;
use App\Actions\Production\JobOrderItemTask\ShareMixPool;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Models\Production\JobOrderItem;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureDayPlan;
use App\Models\Production\ManufactureDayPlanStep;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * A step of a draft plan longer than its artisan's day can be shared: its job line is split (SplitJobOrderItem), so the
 * other artisan makes their part of the line through every step left, and their part is locked to them before the
 * draft is proposed again. The split reaches the tablets at
 * once, so it is only ever done when the manager asks for it, never by proposing.
 */
class ShareManufactureDayPlanStep extends OrgAction
{
    use WithDayPlanAuthorisation;

    private const int MIN_SHARE_MINUTES = 15;

    public function handle(ManufactureDayPlanStep $step, int $employeeId, ?User $user = null): ManufactureDayPlan
    {
        $plan       = $step->manufactureDayPlan;
        $production = $plan->production;
        $date       = $plan->date->toDateString();
        if ($date < IndexJobOrderPlan::today($production)) {
            throw ValidationException::withMessages(['step' => __('This day is over')]);
        }
        $unit       = GetDayPlanWork::run($production, $date, [$step->job_order_item_task_id])->first();
        $artisans   = GetDayPlanArtisans::run($production, $date, $plan->off_employee_ids ?? [], [$employeeId, $step->employee_id]);
        $share      = collect(self::suggestions($plan, $step, $unit, $artisans, self::freeMinutes($plan, $artisans)))->firstWhere('employee_id', $employeeId);
        if (!$share) {
            throw ValidationException::withMessages(['step' => __('This step can no longer be shared with them. Propose the plan again')]);
        }

        return DB::transaction(function () use ($plan, $step, $employeeId, $share, $user) {
            $task = $step->jobOrderItemTask;
            $line = JobOrderItem::with(['jobOrder', 'tasks.sessions'])->lockForUpdate()->findOrFail($task->job_order_item_id);
            $kept = $line->quantity - $share['line_quantity'];
            if ($kept < 1 || !self::isWholeOpenLine($line) || !self::keepsWhatWasMade($line, $kept) || $line->tasks->firstWhere('id', $task->id)?->sessions->isNotEmpty()) {
                throw ValidationException::withMessages(['step' => __('This step can no longer be shared with them. Propose the plan again')]);
            }
            SplitJobOrderItem::make()->handle($line, [
                ['id' => $line->id, 'employee_id' => $line->employee_id, 'quantity' => $kept],
                ['employee_id' => $employeeId, 'quantity' => $share['line_quantity']],
            ]);

            $step->update(['is_locked' => true]);
            $sharedTask = JobOrderItemTask::where('artefact_manufacture_task_id', $task->artefact_manufacture_task_id)
                ->whereHas('jobOrderItem', fn ($query) => $query->where('split_from_id', $line->id)->where('employee_id', $employeeId))
                ->firstOrFail();
            $plan->steps()->create([
                'job_order_item_task_id' => $sharedTask->id,
                'employee_id'            => $employeeId,
                'position'               => 999,
                'quantity'               => $sharedTask->quantity_required,
                'is_locked'              => true,
                'data'                   => [],
            ]);

            return ProposeManufactureDayPlan::make()->action($plan->production, $plan->date->toDateString(), $user);
        });
    }

    /**
     * Who could take part of a step that does not fit in its artisan's day: each takes enough for the rest to fit, or
     * what fits in their free time. Only a draft step worked on its own, not started, on a whole job line that is open,
     * not split, carried or being received, where no step still being made has made more than the kept part needs
     * (finished steps give their extra pieces to the new part); the artisans with a speed of their own first.
     *
     * @param  array<string, mixed>|null  $unit
     * @param  Collection<int, array<string, mixed>>  $artisans  keyed by employee id
     * @param  array<int, int>  $free  minutes left in each artisan's day
     *
     * @return array<int, array{employee_id: int, name: string, quantity: float, line_quantity: int, minutes: int}>
     */
    public static function suggestions(ManufactureDayPlan $plan, ManufactureDayPlanStep $step, ?array $unit, Collection $artisans, array $free): array
    {
        $overflow = (int) $step->minutes - (int) $step->planned_minutes;
        if ($plan->isApproved() || !$step->employee_id || $step->unplaced_reason || $step->lead_id || $step->minutes === null || $overflow < self::MIN_SHARE_MINUTES
            || !$unit || $unit['tasks']->count() !== 1 || $unit['is_started'] || $unit['is_being_worked'] || $unit['is_development'] || $unit['is_untimed']) {
            return [];
        }

        $line = $unit['lead']->jobOrderItem;
        if (!self::isWholeOpenLine($line)) {
            return [];
        }

        $packedIn  = $line->artefact->packedIn();
        $inPacks   = $line->quantity % $packedIn === 0;
        $stepLeft  = (float) $unit['left'];
        $onlyFor   = $unit['allowed_ids'];

        return $artisans
            ->filter(fn (array $artisan) => !in_array($artisan['id'], [$step->employee_id, $line->employee_id], true) && $artisan['capacity'] > 0
                && (!$onlyFor || in_array($artisan['id'], $onlyFor)) && !in_array($artisan['id'], $unit['excluded_ids'])
                && ($free[$artisan['id']] ?? $artisan['capacity']) >= self::MIN_SHARE_MINUTES)
            ->map(function (array $artisan) use ($unit, $step, $overflow, $free, $line, $packedIn, $inPacks, $stepLeft) {
                $theirs = GetDayPlanWork::estimate($unit, $artisan['id']);
                if (!$theirs) {
                    return null;
                }
                $share        = min($overflow / $step->minutes, ($free[$artisan['id']] ?? $artisan['capacity']) / $theirs['minutes']);
                $lineQuantity = $inPacks ? (int) floor($line->quantity * $share / $packedIn) * $packedIn : (int) floor($line->quantity * $share);
                if ($lineQuantity < 1 || $lineQuantity >= $line->quantity || !self::keepsWhatWasMade($line, $line->quantity - $lineQuantity)) {
                    return null;
                }
                $part = $lineQuantity / $line->quantity;

                return [
                    'employee_id'   => $artisan['id'],
                    'name'          => $artisan['name'],
                    'quantity'      => round($stepLeft * $part, 3),
                    'line_quantity' => $lineQuantity,
                    'minutes'       => (int) ceil($theirs['minutes'] * $part),
                    'is_own_speed'  => isset($unit['speeds'][$artisan['id']]),
                ];
            })
            ->filter()
            ->sortBy([['is_own_speed', 'desc'], ['line_quantity', 'desc'], ['name', 'asc']])
            ->take(3)
            ->map(fn (array $suggestion) => collect($suggestion)->except('is_own_speed')->all())
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $artisans  keyed by employee id
     *
     * @return array<int, int> minutes left in each artisan's day as the plan stands, and on the day itself no more than
     *                         is left of their shift
     */
    public static function freeMinutes(ManufactureDayPlan $plan, Collection $artisans): array
    {
        $planned = $plan->steps()->whereNull('lead_id')->whereNull('unplaced_reason')->whereNotNull('employee_id')
            ->groupBy('employee_id')->selectRaw('employee_id, sum(coalesce(planned_minutes, 0)) as minutes')->pluck('minutes', 'employee_id');

        $now     = now(ManufacturePayrollAdjustment::timezone($plan->production));
        $nowAt   = $plan->date->toDateString() === $now->toDateString() ? $now->hour * 60 + $now->minute : null;

        return $artisans->map(fn (array $artisan) => max(0, min(
            $artisan['capacity'] - (int) ($planned[$artisan['id']] ?? 0),
            $nowAt === null ? PHP_INT_MAX : $artisan['end'] - max($artisan['start'], $nowAt)
        )))->all();
    }

    /**
     * SplitJobOrderItem's check that a part never asks for less than was made on a step, run here because the split is
     * called without its request validation, with one difference: a finished step may keep more than the line now
     * needs. The step shared is never started, so a finished step is an earlier one, and the pieces past the kept
     * part belong to the order: CreditOrderWorkToJobOrderItem counts them for the new part, which starts at the
     * shared step. Not for a step sharing a mix or its Making (ShareMixPool): crediting it gives the extra back to the
     * pool, where another job can take it before the new part. The job page's split still refuses it all, to keep what
     * a finished part's artisan made on that part.
     */
    private static function keepsWhatWasMade(JobOrderItem $line, int $quantity): bool
    {
        return $line->tasks->every(fn (JobOrderItemTask $task) => $task->isRecordedInKg()
            || ($task->state == JobOrderItemTaskStateEnum::DONE && !ShareMixPool::poolKey($task))
            || $task->requiredFor($quantity) >= (float) $task->quantity_made);
    }

    private static function isWholeOpenLine(JobOrderItem $line): bool
    {
        return !$line->split_from_id
            && (float) $line->quantity_received == 0
            && in_array($line->jobOrder->state, JobOrderStateEnum::open())
            && !$line->carriedTo()
            && !JobOrderItem::where('split_from_id', $line->id)->exists();
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer'],
        ];
    }

    public function action(ManufactureDayPlanStep $step, int $employeeId, ?User $user = null): ManufactureDayPlan
    {
        $this->asAction = true;
        $this->initialisationFromProduction($step->manufactureDayPlan->production, ['employee_id' => $employeeId]);

        return $this->handle($step, $this->validatedData['employee_id'], $user);
    }

    public function asController(ManufactureDayPlanStep $manufactureDayPlanStep, ActionRequest $request): ManufactureDayPlan
    {
        $this->initialisationFromProduction($manufactureDayPlanStep->manufactureDayPlan->production, $request);

        return $this->handle($manufactureDayPlanStep, $this->validatedData['employee_id'], $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
