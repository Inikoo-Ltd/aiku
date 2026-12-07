<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\Production\Artefact\GetFirstTimeRecipeSteps;
use App\Actions\Production\Artisan\GetStepArtisanSuggestions;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Actions\Production\JobOrderItemTask\ShareMixPool;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemPriorityEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanMinutesSourceEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\ArtisanExclusion;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureDayPlanStep;
use App\Models\Production\Production;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The work that could go on a day plan, in the order it should be done. A piece of work is one step, or the steps
 * worked as one: a combined batch, or the lines sharing a mix or its Making (ShareMixPool). Jobs on hold, trial runs,
 * drafts the development team asked for and jobs dated after the day are left out, and so is what an approved plan
 * of an earlier day still to come is expected to finish.
 */
class GetDayPlanWork
{
    use AsObject;

    /**
     * @param  array<int, int>|null  $onlyTaskIds  look only at these steps, whatever their date
     *
     * @return Collection<string, array{
     *     key: string, lead: JobOrderItemTask, tasks: Collection<int, JobOrderItemTask>, left: float,
     *     waits_for: array<int, string>, blocked_by: array<int, string>, rank: array<int, mixed>, needed_by: string|null,
     *     working_employee_id: int|null, is_being_worked: bool, is_started: bool, assignee_id: int|null, allowed_ids: array<int, int>,
     *     excluded_ids: array<int, int>, profiles: array<int, array{rate: float, low: float|null, high: float|null, sessions: int}>,
     *     is_development: bool, is_first_time: bool, is_untimed: bool, speeds: array<int, float>, usual: array{minutes: float, source: ManufactureDayPlanMinutesSourceEnum}|null,
     *     so_far: float|null, last_worker_id: int|null,
     *     materials: array<int, array{code: string, units: float}>, has_unlisted_materials: bool
     * }>
     */
    public function handle(Production $production, string $date, ?array $onlyTaskIds = null): Collection
    {
        $expectedDone = $this->expectedDone($production, $date);
        $tasks        = $this->tasks($production, $date, $onlyTaskIds)->whereNotIn('id', $onlyTaskIds === null ? $expectedDone : [])->values();
        if ($tasks->isEmpty()) {
            return collect();
        }

        $groups = $tasks->groupBy(fn (JobOrderItemTask $task) => $this->unitKey($task));
        $heldIn = JobOrderItemTask::whereIn('combined_task_id', $tasks->pluck('combined_task_id')->filter()->unique())
            ->where('state', '!=', JobOrderItemTaskStateEnum::DONE)
            ->whereHas('jobOrder', fn ($query) => $query->whereRaw('not ('.JobOrder::NOT_ON_HOLD_SQL.')'))
            ->pluck('combined_task_id')
            ->all();
        $groups = $groups->reject(fn (Collection $group) => in_array($group->first()->combined_task_id, $heldIn, true) && $group->first()->combined_task_id);

        $unitOfTask = $groups->flatMap(fn (Collection $group, string $key) => $group->mapWithKeys(fn (JobOrderItemTask $task) => ['t'.$task->id => $key]))->all();
        $steps      = $tasks->filter(fn (JobOrderItemTask $task) => $task->recipeStep !== null)->map(fn (JobOrderItemTask $task) => GetStepArtisanSuggestions::stepOfTask($task))->values();
        $speeds     = GetStepArtisanSuggestions::make()->speeds($production, $steps);
        $teamRates  = GetStepArtisanSuggestions::make()->teamRates($production, $steps);
        $excluded   = ArtisanExclusion::employeeIdsByArtefact($tasks->map(fn (JobOrderItemTask $task) => $task->jobOrderItem->artefact_id));
        $demand     = $this->demand($tasks->pluck('job_order_id')->unique()->values()->all());
        $materials  = $this->materials($tasks->pluck('id')->all());
        $firstTime  = GetFirstTimeRecipeSteps::run($tasks->map(fn (JobOrderItemTask $task) => $task->jobOrderItem->artefact_id))->flatten(1)->pluck('id')->all();
        $soFar      = $this->soFar($tasks->filter(fn (JobOrderItemTask $task) => $task->state == JobOrderItemTaskStateEnum::IN_PROGRESS && $task->isPaidAsDevelopment())->pluck('artefact_manufacture_task_id')->filter()->unique()->values()->all());

        return $groups
            ->map(function (Collection $group, string $key) use ($date, $unitOfTask, $expectedDone, $speeds, $teamRates, $excluded, $demand, $materials, $soFar, $firstTime) {
                $lead     = $group->firstWhere('id', $group->first()->combined_task_id) ?? $group->first();
                $sessions = $group->flatMap(fn (JobOrderItemTask $task) => $task->sessions);
                $waits    = $group->flatMap(fn (JobOrderItemTask $task) => $this->awaited($task))->reject(fn (JobOrderItemTask $awaited) => in_array($awaited->id, $expectedDone));
                $allowed  = $lead->isRestricted() ? $lead->manufactureTask->artisans->pluck('id')->all() : [];

                return [
                    'key'                    => $key,
                    'lead'                   => $lead,
                    'tasks'                  => $group->values(),
                    'left'                   => $group->sum(fn (JobOrderItemTask $task) => $this->left($task)),
                    'waits_for'              => $waits->map(fn (JobOrderItemTask $awaited) => $unitOfTask['t'.$awaited->id] ?? null)->filter()->unique()->reject(fn (string $awaitedKey) => $awaitedKey === $key)->values()->all(),
                    'blocked_by'             => $waits->filter(fn (JobOrderItemTask $awaited) => !isset($unitOfTask['t'.$awaited->id]))->map(fn (JobOrderItemTask $awaited) => $awaited->stepName())->unique()->values()->all(),
                    'rank'                   => $group->map(fn (JobOrderItemTask $task) => $this->rank($task, $date, $demand->get($task->job_order_id)))->sort()->first(),
                    'needed_by'              => $group->map(fn (JobOrderItemTask $task) => $demand->get($task->job_order_id)['needed_by'] ?? null)->filter()->min(),
                    'working_employee_id'    => $sessions->first()?->employee_id,
                    'is_being_worked'        => $sessions->isNotEmpty(),
                    'is_started'             => $group->contains(fn (JobOrderItemTask $task) => $task->state == JobOrderItemTaskStateEnum::IN_PROGRESS),
                    'assignee_id'            => $group->map(fn (JobOrderItemTask $task) => $task->assigneeId())->filter()->first(),
                    'allowed_ids'            => $allowed,
                    'excluded_ids'           => $group->flatMap(fn (JobOrderItemTask $task) => $excluded[$task->jobOrderItem->artefact_id] ?? [])->unique()->values()->all(),
                    'profiles'               => $this->profiles($group, $speeds),
                    'is_development'         => $group->contains(fn (JobOrderItemTask $task) => $task->isPaidAsDevelopment()),
                    'is_first_time'          => $group->contains(fn (JobOrderItemTask $task) => in_array($task->artefact_manufacture_task_id, $firstTime)),
                    'is_untimed'             => (bool) $lead->manufactureTask->is_quantity_only,
                    'speeds'                 => $this->ownMinutes($group, $speeds),
                    'usual'                  => $this->usualMinutes($group, $teamRates),
                    'so_far'                 => $this->soFarMinutes($group, $soFar),
                    'last_worker_id'         => $soFar->whereIn('job_order_item_task_id', $group->pluck('id'))->sortByDesc('ended_at')->first()?->employee_id,
                    'materials'              => $this->materialsOf($group, $materials),
                    'has_unlisted_materials' => $group->contains(fn (JobOrderItemTask $task) => $task->recipeStep?->artefact->recipeSteps->every(fn ($step) => $step->rawMaterials->isEmpty()) ?? true),
                ];
            })
            ->sortBy('rank');
    }

    /**
     * Own speed, else the target, else the team's usual speed. Development work has none of them (no target, and speeds
     * count production sessions only), so started development work takes its product step's pace so far. Null when
     * nothing says how long.
     *
     * @param  array<string, mixed>  $unit
     *
     * @return array{minutes: int, source: ManufactureDayPlanMinutesSourceEnum}|null
     */
    public static function estimate(array $unit, ?int $employeeId): ?array
    {
        if ($unit['is_untimed']) {
            return null;
        }
        if (!$unit['is_development']) {
            if ($employeeId && isset($unit['speeds'][$employeeId])) {
                return ['minutes' => max(1, (int) ceil($unit['speeds'][$employeeId])), 'source' => ManufactureDayPlanMinutesSourceEnum::ARTISAN];
            }
            if ($unit['usual']) {
                return ['minutes' => max(1, (int) ceil($unit['usual']['minutes'])), 'source' => $unit['usual']['source']];
            }
        }

        return $unit['is_development'] && ($unit['so_far'] ?? null) !== null ? ['minutes' => max(1, (int) ceil($unit['so_far'])), 'source' => ManufactureDayPlanMinutesSourceEnum::SO_FAR] : null;
    }

    /**
     * What each SKO can give, in units, shared out to the work in the order it is planned.
     *
     * @param  Collection<string, array<string, mixed>>  $work
     *
     * @return array<int, float> by org stock id
     */
    public static function stock(Collection $work): array
    {
        return DB::table('org_stocks')
            ->whereIn('id', $work->flatMap(fn (array $unit) => array_keys($unit['materials']))->unique()->values())
            ->selectRaw('id, greatest(0, coalesce(quantity_available, 0)) * coalesce(nullif(packed_in, 0), 1) as units')
            ->pluck('units', 'id')
            ->map(fn ($units) => (float) $units)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $unit
     * @param  array<int, float>  $stock
     *
     * @return array<int, string> codes of the materials there is not enough of
     */
    public static function shortMaterials(array $unit, array $stock): array
    {
        return collect($unit['materials'])
            ->filter(fn (array $material, int $orgStockId) => $material['units'] > round($stock[$orgStockId] ?? 0, 3))
            ->pluck('code')
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $unit
     * @param  array<int, float>  $stock
     */
    public static function takeMaterials(array $unit, array &$stock): void
    {
        foreach ($unit['materials'] as $orgStockId => $material) {
            $stock[$orgStockId] = max(0, ($stock[$orgStockId] ?? 0) - $material['units']);
        }
    }

    private function unitKey(JobOrderItemTask $task): string
    {
        if ($task->combined_task_id) {
            return 'combined-'.$task->combined_task_id;
        }

        $poolKey = $task->state == JobOrderItemTaskStateEnum::TODO ? ShareMixPool::poolKey($task) : null;

        return $poolKey ? 'shared-'.md5($poolKey.'#'.$task->assigneeId()) : 'step-'.$task->id;
    }

    /**
     * @return Collection<int, JobOrderItemTask>
     */
    private function tasks(Production $production, string $date, ?array $onlyTaskIds): Collection
    {
        return JobOrderItemTask::where('production_id', $production->id)
            ->where('state', '!=', JobOrderItemTaskStateEnum::DONE)
            ->whereColumn('quantity_required', '>', 'quantity_made')
            ->when($onlyTaskIds !== null, fn ($query) => $query->whereIn('id', $onlyTaskIds))
            ->whereHas('jobOrderItem')
            ->whereHas('jobOrder', fn ($query) => $query
                ->whereIn('state', [JobOrderStateEnum::IN_PROCESS, JobOrderStateEnum::CONFIRMED])
                ->whereRaw(JobOrder::NOT_ON_HOLD_SQL)
                ->whereRaw(JobOrder::NOT_TRIAL_RUN_SQL)
                ->where(fn ($query) => $query->where('state', JobOrderStateEnum::CONFIRMED)->orWhereRaw('not '.JobOrder::REQUESTED_BY_DEVELOPMENT_SQL))
                ->when($onlyTaskIds === null, fn ($query) => $query->where(fn ($query) => $query->whereNull('planned_for')->orWhereDate('planned_for', '<=', $date))))
            ->with([
                'jobOrder.employee',
                'jobOrderItem.employee',
                'jobOrderItem.jobOrder.employee',
                'jobOrderItem.artefact.artefactFamily',
                'jobOrderItem.artefact.manufactureTasks',
                'jobOrderItem.tasks.recipeStep',
                'jobOrderItem.tasks.manufactureTask',
                'recipeStep.rawMaterials',
                'recipeStep.artefact.recipeSteps.manufactureTask',
                'recipeStep.artefact.recipeSteps.rawMaterials',
                'manufactureTask.artisans',
                'employee',
                'sessions' => fn ($query) => $query->where('state', ManufactureTaskSessionStateEnum::OPEN),
            ])
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * @return array<int, int>
     */
    private function expectedDone(Production $production, string $date): array
    {
        $today = IndexJobOrderPlan::today($production);
        if ($date <= $today) {
            return [];
        }

        $steps = ManufactureDayPlanStep::whereHas('manufactureDayPlan', fn ($query) => $query
            ->where('production_id', $production->id)
            ->where('state', ManufactureDayPlanStateEnum::APPROVED)
            ->whereDate('date', '>=', $today)
            ->whereDate('date', '<', $date))
            ->whereNull('unplaced_reason')
            ->get();
        $finished = $steps->filter(fn (ManufactureDayPlanStep $step) => !$step->lead_id && $step->minutes !== null && $step->planned_minutes >= $step->minutes)->pluck('id');

        return $steps->filter(fn (ManufactureDayPlanStep $step) => $finished->contains($step->lead_id ?? $step->id))->pluck('job_order_item_task_id')->unique()->values()->all();
    }

    /**
     * @return Collection<int, JobOrderItemTask>
     */
    private function awaited(JobOrderItemTask $task): Collection
    {
        if ($task->state != JobOrderItemTaskStateEnum::TODO) {
            return collect();
        }

        return $task->jobOrderItem->tasks->toBase()->filter(
            fn (JobOrderItemTask $sibling) => $sibling->state != JobOrderItemTaskStateEnum::DONE
            && $task->awaits($sibling)
            && !($sibling->isRecordedInKg() && (float) $sibling->quantity_made > 0)
        );
    }

    private function left(JobOrderItemTask $task): float
    {
        return max(0, (float) $task->quantity_required - (float) $task->quantity_made);
    }

    /**
     * Late or due by the day first, then what is already planned, then the rest by needed-by date, priority and age.
     *
     * @param  array{needed_by: string|null, priority: int}|null  $demand
     *
     * @return array<int, int|string>
     */
    private function rank(JobOrderItemTask $task, string $date, ?array $demand): array
    {
        $neededBy = $demand['needed_by'] ?? null;
        $jobOrder = $task->jobOrder;

        return [
            match (true) {
                $neededBy !== null && $neededBy <= $date => 0,
                $jobOrder->planned_for !== null          => 1,
                default                                  => 2,
            },
            $neededBy ?? '9999-12-31',
            $demand['priority'] ?? 2,
            $jobOrder->planned_for?->toDateString() ?? '9999-12-31',
            $jobOrder->plan_position ?? 99999,
            $jobOrder->created_at?->timestamp ?? 0,
            $task->job_order_item_id,
            $task->position,
            $task->id,
        ];
    }

    /**
     * @param  array<int, int>  $jobOrderIds
     *
     * @return Collection<int, array{needed_by: string|null, priority: int}> by job order id, priority 0 the most urgent
     */
    private function demand(array $jobOrderIds): Collection
    {
        $order = array_flip([
            ShoppingListItemPriorityEnum::URGENT->value,
            ShoppingListItemPriorityEnum::HIGH->value,
            ShoppingListItemPriorityEnum::NORMAL->value,
            ShoppingListItemPriorityEnum::LOW->value,
        ]);

        return PartnerShoppingListItem::whereIn('job_order_id', $jobOrderIds)
            ->toBase()
            ->get(['job_order_id', 'needed_by', 'priority'])
            ->groupBy('job_order_id')
            ->map(fn (Collection $lines) => [
                'needed_by' => ($neededBy = $lines->pluck('needed_by')->filter()->min()) ? substr($neededBy, 0, 10) : null,
                'priority'  => $lines->map(fn (object $line) => Arr::get($order, $line->priority, 2))->min(),
            ]);
    }

    /**
     * @param  Collection<int, JobOrderItemTask>  $group
     * @param  Collection<string, Collection<int, object>>  $speeds
     *
     * @return array<int, float> minutes by employee id, only for artisans with a speed on every step of the group
     */
    private function ownMinutes(Collection $group, Collection $speeds): array
    {
        if ($group->contains(fn (JobOrderItemTask $task) => !$task->recipeStep)) {
            return [];
        }

        return $group
            ->flatMap(fn (JobOrderItemTask $task) => $speeds->get(GetStepArtisanSuggestions::stepKey(GetStepArtisanSuggestions::stepOfTask($task)), collect())
                ->map(fn (object $speed) => ['id' => $speed->employee_id, 'minutes' => $this->left($task) / (float) $speed->rate * 60]))
            ->groupBy('id')
            ->filter(fn (Collection $rows) => $rows->count() === $group->count())
            ->map(fn (Collection $rows) => $rows->sum('minutes'))
            ->all();
    }

    /**
     * How each artisan does on a step worked on its own; steps worked together count different things.
     *
     * @param  Collection<int, JobOrderItemTask>  $group
     * @param  Collection<string, Collection<int, object>>  $speeds
     *
     * @return array<int, array{rate: float, low: float|null, high: float|null, sessions: int}> by employee id
     */
    private function profiles(Collection $group, Collection $speeds): array
    {
        $task = $group->first();
        if ($group->count() > 1 || !$task->recipeStep) {
            return [];
        }

        return $speeds->get(GetStepArtisanSuggestions::stepKey(GetStepArtisanSuggestions::stepOfTask($task)), collect())
            ->mapWithKeys(fn (object $speed) => [$speed->employee_id => [
                'rate'     => $speed->rate,
                'low'      => $speed->low,
                'high'     => $speed->high,
                'sessions' => $speed->sessions,
            ]])
            ->all();
    }

    /**
     * @param  Collection<int, JobOrderItemTask>  $group
     * @param  Collection<string, float>  $teamRates
     *
     * @return array{minutes: float, source: ManufactureDayPlanMinutesSourceEnum}|null
     */
    private function usualMinutes(Collection $group, Collection $teamRates): ?array
    {
        $minutes = 0;
        $source  = ManufactureDayPlanMinutesSourceEnum::TARGET;
        foreach ($group as $task) {
            $rate = (float) ($task->recipeStep?->standard_rate ?? $task->manufactureTask->standard_rate);
            if ($rate <= 0) {
                $rate   = $task->recipeStep ? (float) $teamRates->get(GetStepArtisanSuggestions::stepKey(GetStepArtisanSuggestions::stepOfTask($task)), 0) : 0;
                $source = ManufactureDayPlanMinutesSourceEnum::TEAM;
            }
            if ($rate <= 0) {
                return null;
            }
            $minutes += $this->left($task) / $rate * 60;
        }

        return ['minutes' => $minutes, 'source' => $source];
    }

    /**
     * What closed sessions of the last 180 days made on the product steps of started work, and in how many paid hours,
     * per job step. Combined sessions are left out (their quantity is the batch's, not the step's), and so are sessions
     * left open past the shift and not yet sorted out.
     *
     * @param  array<int, int>  $recipeStepIds  artefact_manufacture_task ids
     *
     * @return Collection<int, object{artefact_manufacture_task_id: int, job_order_item_task_id: int, made: float, hours: float, employee_id: int|null, ended_at: string}>
     */
    private function soFar(array $recipeStepIds): Collection
    {
        if (!$recipeStepIds) {
            return collect();
        }

        return DB::table('manufacture_task_sessions')
            ->join('job_order_item_tasks', 'job_order_item_tasks.id', 'manufacture_task_sessions.job_order_item_task_id')
            ->whereIn('job_order_item_tasks.artefact_manufacture_task_id', $recipeStepIds)
            ->where('manufacture_task_sessions.state', ManufactureTaskSessionStateEnum::CLOSED)
            ->where('manufacture_task_sessions.is_combined', false)
            ->where('manufacture_task_sessions.ended_at', '>=', now()->subDays(GetStepArtisanSuggestions::LOOK_BACK_DAYS))
            ->where(fn ($query) => $query->whereNull('manufacture_task_sessions.left_open_after_shift_at')->orWhereNotNull('manufacture_task_sessions.shift_end_resolved_at'))
            ->groupBy('job_order_item_tasks.artefact_manufacture_task_id', 'manufacture_task_sessions.job_order_item_task_id')
            ->selectRaw('job_order_item_tasks.artefact_manufacture_task_id, manufacture_task_sessions.job_order_item_task_id')
            ->selectRaw('coalesce(sum(manufacture_task_sessions.quantity_made) filter (where manufacture_task_sessions.hours > 0), 0) as made, coalesce(sum(manufacture_task_sessions.hours) filter (where manufacture_task_sessions.hours > 0), 0) as hours, max(manufacture_task_sessions.ended_at) as ended_at')
            ->selectRaw('(array_agg(manufacture_task_sessions.employee_id order by manufacture_task_sessions.ended_at desc))[1] as employee_id')
            ->get();
    }

    /**
     * Minutes to finish every step of the group at the pace its product step has had so far, on this job or others;
     * null unless each has one.
     *
     * @param  Collection<int, JobOrderItemTask>  $group
     * @param  Collection<int, object>  $soFar
     */
    private function soFarMinutes(Collection $group, Collection $soFar): ?float
    {
        $minutes = 0;
        foreach ($group as $task) {
            $sessions = $soFar->where('artefact_manufacture_task_id', $task->artefact_manufacture_task_id);
            $made     = (float) $sessions->sum('made');
            $hours    = (float) $sessions->sum('hours');
            if (!$task->artefact_manufacture_task_id || $made <= 0 || $hours <= 0) {
                return null;
            }
            $minutes += $this->left($task) / ($made / $hours) * 60;
        }

        return $minutes;
    }

    /**
     * @param  array<int, int>  $taskIds
     *
     * @return Collection<int, Collection<int, object>> by job step id
     */
    private function materials(array $taskIds): Collection
    {
        return DB::table('job_order_item_tasks')
            ->join('job_order_items', 'job_order_items.id', 'job_order_item_tasks.job_order_item_id')
            ->join('recipe_step_raw_materials', 'recipe_step_raw_materials.artefact_manufacture_task_id', 'job_order_item_tasks.artefact_manufacture_task_id')
            ->join('raw_materials', 'raw_materials.id', 'recipe_step_raw_materials.raw_material_id')
            ->join('org_stocks', 'org_stocks.id', 'raw_materials.org_stock_id')
            ->whereIn('job_order_item_tasks.id', $taskIds)
            ->whereNull('raw_materials.artefact_id')
            ->whereNull('raw_materials.deleted_at')
            ->select([
                'job_order_item_tasks.id as task_id',
                'org_stocks.id as org_stock_id',
                'org_stocks.code',
            ])
            ->selectRaw('job_order_items.quantity * greatest(0, 1 - coalesce(job_order_item_tasks.quantity_made / nullif(job_order_item_tasks.quantity_required, 0), 0)) * recipe_step_raw_materials.quantity_per_unit as units')
            ->get()
            ->groupBy('task_id');
    }

    /**
     * @param  Collection<int, JobOrderItemTask>  $group
     * @param  Collection<int, Collection<int, object>>  $materials
     *
     * @return array<int, array{code: string, units: float}> by org stock id
     */
    private function materialsOf(Collection $group, Collection $materials): array
    {
        return $group
            ->flatMap(fn (JobOrderItemTask $task) => $materials->get($task->id, collect()))
            ->groupBy('org_stock_id')
            ->map(fn (Collection $rows) => ['code' => $rows->first()->code, 'units' => round($rows->sum(fn (object $row) => (float) $row->units), 3)])
            ->all();
    }
}
