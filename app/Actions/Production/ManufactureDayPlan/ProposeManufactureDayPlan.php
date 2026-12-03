<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanMinutesSourceEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanUnplacedReasonEnum;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureDayPlan;
use App\Models\Production\ManufactureDayPlanStep;
use App\Models\Production\Production;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Fills each artisan's day: what is being worked on stays with whoever works on it, then what the manager locked,
 * then the rest in GetDayPlanWork's order, each to the artisan with their own speed who would finish it first. A step
 * starts once the steps it waits for end, whoever does them, and takes its materials before later work does. With no
 * own speed it stays with its artisan, or goes to one of its department. Development work is only planned once
 * started, with whoever has it, or worked it last when they are away, at the pace of its product step so far, before anything else is
 * planned. Only writes the draft, never a job order.
 * ponytail: one greedy pass, never a swap of two artisans' work; an optimiser if managers keep moving the same steps.
 */
class ProposeManufactureDayPlan extends OrgAction
{
    use WithDayPlanAuthorisation;

    private const int MIN_PART_MINUTES = 15;

    /** @var array<int, array{id: int, name: string, start: int, end: int, capacity: int, reason: string|null, department_ids: array<int, int>}> */
    private array $artisans;

    /** @var array<int, int> */
    private array $freeAt;

    /** @var array<int, int> */
    private array $used;

    /** @var array<string, int|null> when each placed piece of work ends, null when it is not finished in the day */
    private array $endsAt;

    /** @var array<int, float> */
    private array $stock;

    /** @var array<string, array{employee_id: int|null, minutes: int|null, planned_minutes: int|null, source: ManufactureDayPlanMinutesSourceEnum|null, reason: ManufactureDayPlanUnplacedReasonEnum|null}> */
    private array $placed;

    public function handle(Production $production, string $date, ?User $user = null): ManufactureDayPlan
    {
        if ($date < IndexJobOrderPlan::today($production)) {
            throw ValidationException::withMessages(['date' => __('A plan is proposed for today or a later day')]);
        }

        return DB::transaction(function () use ($production, $date, $user) {
            ManufactureDayPlan::firstOrCreate(
                ['production_id' => $production->id, 'date' => $date],
                ['group_id' => $production->group_id, 'organisation_id' => $production->organisation_id]
            );
            $plan = ManufactureDayPlan::where('production_id', $production->id)->whereDate('date', $date)->lockForUpdate()->firstOrFail();
            if ($plan->isApproved()) {
                return $this->addNewWork($production, $plan);
            }

            $kept = $plan->steps()->whereNull('lead_id')->get()->keyBy('job_order_item_task_id');
            $work = GetDayPlanWork::run($production, $date);
            $this->schedule($production, $plan, $work, $kept);
            $this->save($plan, $work, $kept);
            $plan->update(['proposed_at' => now(), 'proposed_by_user_id' => $user?->id]);

            return $plan->refresh();
        });
    }

    /**
     * An approved plan is never proposed again: work raised since waits at the side for the manager to give out.
     * Steps with no timer join with whoever they already have, as when the plan was proposed.
     */
    private function addNewWork(Production $production, ManufactureDayPlan $plan): ManufactureDayPlan
    {
        $date   = $plan->date->toDateString();
        $onPlan = $plan->steps()->pluck('job_order_item_task_id');
        $newIds = GetDayPlanWork::run($production, $date)
            ->flatMap(fn (array $unit) => $unit['tasks']->pluck('id'))
            ->diff($onPlan)
            ->values()
            ->all();
        if (!$newIds) {
            return $plan;
        }

        $work        = GetDayPlanWork::run($production, $date, $newIds);
        $this->stock = GetDayPlanWork::stock($work);
        $position    = (int) $plan->steps()->max('position');
        $joined      = collect();
        foreach ($work as $unit) {
            $joins    = !$this->isLeftToExcluded($unit) && $unit['is_untimed'] && !$unit['is_development'] && ($unit['assignee_id'] || $unit['allowed_ids']) && !$unit['waits_for'] && !$unit['blocked_by'] && !GetDayPlanWork::shortMaterials($unit, $this->stock);
            $estimate = GetDayPlanWork::estimate($unit, null);
            $lead     = $this->saveUnit($plan, $unit, [
                'employee_id'     => $joins ? $unit['assignee_id'] : null,
                'minutes'         => $estimate['minutes'] ?? null,
                'planned_minutes' => null,
                'source'          => $estimate['source'] ?? ($unit['is_untimed'] ? ManufactureDayPlanMinutesSourceEnum::UNTIMED : null),
                'reason'          => $joins ? null : ManufactureDayPlanUnplacedReasonEnum::ADDED,
            ], ++$position);
            if ($joins) {
                GetDayPlanWork::takeMaterials($unit, $this->stock);
                $joined->push($lead);
            }
        }
        ApproveManufactureDayPlan::make()->apply($plan, $joined);

        return $plan->refresh();
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $work
     * @param  Collection<int, ManufactureDayPlanStep>  $kept  the draft's rows, by job step id
     */
    private function schedule(Production $production, ManufactureDayPlan $plan, Collection $work, Collection $kept): void
    {
        $alsoIds        = $work->flatMap(fn (array $unit) => [...$unit['allowed_ids'], $unit['working_employee_id'], $unit['assignee_id']])->filter()->unique()->values()->all();
        $this->artisans = GetDayPlanArtisans::run($production, $plan->date->toDateString(), $plan->off_employee_ids, $alsoIds, true)->all();
        $this->freeAt   = array_map(fn (array $artisan) => $artisan['start'], $this->artisans);
        $this->used     = array_fill_keys(array_keys($this->artisans), 0);
        $this->stock    = GetDayPlanWork::stock($work);
        $this->endsAt   = [];
        $this->placed   = [];

        $rows = $work->map(fn (array $unit) => self::keptRow($unit, $kept));

        foreach ($work->filter(fn (array $unit) => $unit['is_being_worked']) as $unit) {
            $this->placeFixed($unit, $unit['working_employee_id'], $rows->get($unit['key']));
        }

        $startedDevelopment = $work->filter(fn (array $unit) => !isset($this->placed[$unit['key']]) && !$rows->get($unit['key'])?->is_locked && $unit['is_development'] && $unit['is_started'] && ($unit['assignee_id'] ?? $unit['last_worker_id']));
        foreach ($startedDevelopment as $unit) {
            $here = collect([$unit['assignee_id'], $unit['last_worker_id']])->filter()->first(fn (int $id) => ($this->artisans[$id]['capacity'] ?? 0) > 0);
            $this->placeFixed($unit, $here ?? $unit['assignee_id'] ?? $unit['last_worker_id'], $rows->get($unit['key']));
        }

        $locked = $work
            ->filter(fn (array $unit) => !isset($this->placed[$unit['key']]) && $rows->get($unit['key'])?->is_locked)
            ->sortBy(fn (array $unit) => $rows->get($unit['key'])->position);
        foreach ($locked as $unit) {
            $row      = $rows->get($unit['key']);
            $lockedTo = self::lockedTo($row);
            $lockedTo
                ? $this->placeFixed($unit, $lockedTo, $row)
                : $this->leaveOut($unit, ManufactureDayPlanUnplacedReasonEnum::REMOVED, $row);
        }

        $pending = $work->filter(fn (array $unit) => !isset($this->placed[$unit['key']]))->all();
        do {
            $hasPlaced = false;
            foreach ($pending as $key => $unit) {
                if (!$this->isReady($unit)) {
                    continue;
                }
                $this->placeBest($unit, $rows->get($key));
                unset($pending[$key]);
                $hasPlaced = true;
                break;
            }
        } while ($hasPlaced);

        foreach ($pending as $key => $unit) {
            $this->leaveOut($unit, ManufactureDayPlanUnplacedReasonEnum::WAITS, $rows->get($key));
        }
    }

    /**
     * @param  array<string, mixed>  $unit
     */
    private function isReady(array $unit): bool
    {
        return !$unit['blocked_by']
            && collect($unit['waits_for'])->every(fn (string $key) => isset($this->endsAt[$key]));
    }

    /**
     * Work somebody is on, or the manager gave to somebody: it stays with them even past their day.
     *
     * @param  array<string, mixed>  $unit
     */
    private function placeFixed(array $unit, ?int $employeeId, ?ManufactureDayPlanStep $row): void
    {
        if (!$employeeId || !isset($this->artisans[$employeeId]) || ($this->artisans[$employeeId]['capacity'] <= 0 && !$unit['is_being_worked'])) {
            $this->leaveOut($unit, ManufactureDayPlanUnplacedReasonEnum::NO_ARTISAN, $row);

            return;
        }

        $estimate = self::estimateOf($unit, $employeeId, $row);
        $left     = $this->artisans[$employeeId]['capacity'] - $this->used[$employeeId];
        $minutes  = $estimate['minutes'] ?? null;
        $this->place($unit, $employeeId, $estimate, $minutes !== null && $left > 0 ? min($minutes, $left) : $minutes);
    }

    /**
     * @param  array<string, mixed>  $unit
     */
    private function placeBest(array $unit, ?ManufactureDayPlanStep $row): void
    {
        if ($unit['is_development']) {
            $this->leaveOut($unit, ManufactureDayPlanUnplacedReasonEnum::DEVELOPMENT, $row);

            return;
        }
        if (GetDayPlanWork::shortMaterials($unit, $this->stock)) {
            $this->leaveOut($unit, ManufactureDayPlanUnplacedReasonEnum::MATERIALS, $row);

            return;
        }
        if ($unit['is_untimed']) {
            $this->placeUntimed($unit, $row);

            return;
        }

        $allowed = collect($this->artisans)
            ->filter(fn (array $artisan) => $artisan['capacity'] > 0 && (!$unit['allowed_ids'] || in_array($artisan['id'], $unit['allowed_ids'])));
        $suggested  = $allowed->reject(fn (array $artisan) => in_array($artisan['id'], $unit['excluded_ids']));
        $department = $unit['lead']->jobOrderItem->artefact->artefact_department_id;
        $choices    = $unit['is_started'] && $unit['assignee_id'] ? [
            $allowed->filter(fn (array $artisan) => $artisan['id'] === $unit['assignee_id']),
        ] : [
            $suggested->filter(fn (array $artisan) => isset($unit['speeds'][$artisan['id']])),
            $suggested->filter(fn (array $artisan) => $artisan['id'] === $unit['assignee_id']),
            $suggested->filter(fn (array $artisan) => $unit['allowed_ids'] || ($department && in_array($department, $artisan['department_ids']))),
        ];

        $hasTime = $hasArtisan = false;
        foreach ($choices as $artisans) {
            $best = null;
            foreach ($artisans as $artisan) {
                $hasArtisan = true;
                $estimate   = self::estimateOf($unit, $artisan['id'], $row);
                if (!$estimate) {
                    continue;
                }
                $hasTime = true;
                $begin   = $this->beginsAt($unit, $artisan['id']);
                $fits    = min($estimate['minutes'], $artisan['capacity'] - $this->used[$artisan['id']], $artisan['end'] - $begin);
                if ($fits < min($estimate['minutes'], self::MIN_PART_MINUTES)) {
                    continue;
                }
                $score = [$fits < $estimate['minutes'] ? 1 : 0, $begin + $estimate['minutes'], $this->used[$artisan['id']], $artisan['name']];
                if (!$best || $score < $best['score']) {
                    $best = ['score' => $score, 'id' => $artisan['id'], 'estimate' => $estimate, 'fits' => $fits];
                }
            }
            if ($best) {
                $this->place($unit, $best['id'], $best['estimate'], $best['fits']);

                return;
            }
        }

        $this->leaveOut($unit, match (true) {
            $hasTime                                                      => ManufactureDayPlanUnplacedReasonEnum::DAY_FULL,
            !$hasArtisan || self::estimateOf($unit, null, $row) !== null   => ManufactureDayPlanUnplacedReasonEnum::NO_ARTISAN,
            default                                                       => ManufactureDayPlanUnplacedReasonEnum::NO_TIME,
        }, $row);
    }

    /**
     * Not started, and only with or open to artisans excluded from its product.
     *
     * @param  array<string, mixed>  $unit
     */
    private function isLeftToExcluded(array $unit): bool
    {
        if ($unit['is_started']) {
            return false;
        }

        return $unit['assignee_id']
            ? in_array($unit['assignee_id'], $unit['excluded_ids'])
            : $unit['allowed_ids'] && !array_diff($unit['allowed_ids'], $unit['excluded_ids']);
    }

    /**
     * Steps with no timer keep their artisan; one limited to named artisans stays open to all of them until it is given to one.
     *
     * @param  array<string, mixed>  $unit
     */
    private function placeUntimed(array $unit, ?ManufactureDayPlanStep $row): void
    {
        $assigneeId = $unit['assignee_id'];
        $isOpenTo   = !$assigneeId && collect($unit['allowed_ids'])->diff($unit['excluded_ids'])->contains(fn (int $id) => ($this->artisans[$id]['capacity'] ?? 0) > 0);
        if ($this->isLeftToExcluded($unit) || !$isOpenTo && (!$assigneeId || ($this->artisans[$assigneeId]['capacity'] ?? 0) <= 0)) {
            $this->leaveOut($unit, ManufactureDayPlanUnplacedReasonEnum::NO_ARTISAN, $row);

            return;
        }

        $this->place($unit, $assigneeId, ['minutes' => null, 'source' => ManufactureDayPlanMinutesSourceEnum::UNTIMED], null);
    }

    /**
     * @param  array<string, mixed>  $unit
     */
    private function beginsAt(array $unit, int $employeeId): int
    {
        return max($this->freeAt[$employeeId], $this->waitsUntil($unit));
    }

    /**
     * @param  array<string, mixed>  $unit
     */
    private function waitsUntil(array $unit): int
    {
        return max([0, ...array_map(fn (string $key) => $this->endsAt[$key] ?? 0, $unit['waits_for'])]);
    }

    /**
     * @param  array<string, mixed>  $unit
     * @param  array{minutes: int|null, source: ManufactureDayPlanMinutesSourceEnum}|null  $estimate
     */
    private function place(array $unit, ?int $employeeId, ?array $estimate, ?int $plannedMinutes): void
    {
        $begin   = $employeeId ? $this->beginsAt($unit, $employeeId) : $this->waitsUntil($unit);
        $minutes = $estimate['minutes'] ?? null;
        if ($employeeId && $plannedMinutes !== null) {
            $this->freeAt[$employeeId] = $begin + $plannedMinutes;
            $this->used[$employeeId]  += $plannedMinutes;
        }
        GetDayPlanWork::takeMaterials($unit, $this->stock);

        $this->endsAt[$unit['key']] = match (true) {
            $unit['is_untimed']                                    => $begin,
            $minutes !== null && $plannedMinutes >= $minutes       => $begin + $plannedMinutes,
            default                                                => null,
        };
        $this->placed[$unit['key']] = [
            'employee_id'     => $employeeId,
            'minutes'         => $minutes,
            'planned_minutes' => $plannedMinutes,
            'source'          => $estimate['source'] ?? ($unit['is_untimed'] ? ManufactureDayPlanMinutesSourceEnum::UNTIMED : null),
            'reason'          => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $unit
     */
    private function leaveOut(array $unit, ManufactureDayPlanUnplacedReasonEnum $reason, ?ManufactureDayPlanStep $row): void
    {
        $estimate                   = self::estimateOf($unit, null, $row);
        $this->placed[$unit['key']] = [
            'employee_id'     => null,
            'minutes'         => $estimate['minutes'] ?? null,
            'planned_minutes' => null,
            'source'          => $estimate['source'] ?? null,
            'reason'          => $reason,
        ];
    }

    /**
     * The minutes the manager typed, else what GetDayPlanWork works out.
     *
     * @param  array<string, mixed>  $unit
     *
     * @return array{minutes: int, source: ManufactureDayPlanMinutesSourceEnum}|null
     */
    public static function estimateOf(array $unit, ?int $employeeId, ?ManufactureDayPlanStep $row): ?array
    {
        if ($row?->minutes_source === ManufactureDayPlanMinutesSourceEnum::MANUAL && $row->minutes) {
            return ['minutes' => $row->minutes, 'source' => ManufactureDayPlanMinutesSourceEnum::MANUAL];
        }

        return GetDayPlanWork::estimate($unit, $employeeId);
    }

    /**
     * Who a locked step is for, also while they are away and it is off their day.
     */
    private static function lockedTo(?ManufactureDayPlanStep $row): ?int
    {
        return $row?->is_locked ? ($row->employee_id ?? $row->data['locked_to'] ?? null) : null;
    }

    /**
     * @param  array<string, mixed>  $unit
     * @param  Collection<int, ManufactureDayPlanStep>  $kept
     */
    private static function keptRow(array $unit, Collection $kept): ?ManufactureDayPlanStep
    {
        return $kept->get($unit['lead']->id)
            ?? $unit['tasks']->map(fn (JobOrderItemTask $task) => $kept->get($task->id))->filter()->first();
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $work
     * @param  Collection<int, ManufactureDayPlanStep>  $kept
     */
    private function save(ManufactureDayPlan $plan, Collection $work, Collection $kept): void
    {
        $plan->steps()->delete();

        $positions = [];
        foreach ($this->placed as $key => $placement) {
            $unit     = $work->get($key);
            $row      = self::keptRow($unit, $kept);
            $lane     = $placement['reason'] ? 'out' : (int) $placement['employee_id'];
            $position = $positions[$lane] = ($positions[$lane] ?? 0) + 1;
            $this->saveUnit($plan, $unit, $placement, $position, $row);
        }
    }

    /**
     * @param  array<string, mixed>  $unit
     * @param  array{employee_id: int|null, minutes: int|null, planned_minutes: int|null, source: ManufactureDayPlanMinutesSourceEnum|null, reason: ManufactureDayPlanUnplacedReasonEnum|null}  $placement
     */
    private function saveUnit(ManufactureDayPlan $plan, array $unit, array $placement, int $position, ?ManufactureDayPlanStep $row = null): ManufactureDayPlanStep
    {
        $lead = $plan->steps()->create([
            'job_order_item_task_id' => $unit['lead']->id,
            'employee_id'            => $placement['employee_id'],
            'position'               => $position,
            'quantity'               => $unit['left'],
            'minutes'                => $placement['minutes'],
            'planned_minutes'        => $placement['planned_minutes'],
            'minutes_source'         => $placement['source'],
            'unplaced_reason'        => $placement['reason'],
            'is_locked'              => (bool) $row?->is_locked,
            'data'                   => $placement['employee_id'] ? [] : array_filter(['locked_to' => self::lockedTo($row)]),
        ]);
        foreach ($unit['tasks']->where('id', '!=', $unit['lead']->id) as $task) {
            $plan->steps()->create([
                'job_order_item_task_id' => $task->id,
                'lead_id'                => $lead->id,
                'employee_id'            => $placement['employee_id'],
                'position'               => $position,
                'quantity'               => max(0, (float) $task->quantity_required - (float) $task->quantity_made),
                'unplaced_reason'        => $placement['reason'],
            ]);
        }

        return $lead;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function action(Production $production, string $date, ?User $user = null): ManufactureDayPlan
    {
        $this->asAction = true;
        $this->initialisationFromProduction($production, ['date' => $date]);

        return $this->handle($production, $this->validatedData['date'], $user);
    }

    public function asController(Production $production, ActionRequest $request): ManufactureDayPlan
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($production, $this->validatedData['date'], $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
