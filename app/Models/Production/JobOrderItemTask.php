<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 08 Aug 2026 21:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Production;

use App\Events\BroadcastManufactureFloorChanged;
use App\Events\BroadcastPartnerProductionChanged;
use App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities;
use App\Actions\Production\JobOrderItemTask\ShareMixPool;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $production_id
 * @property int $job_order_id
 * @property int $job_order_item_id
 * @property int $manufacture_task_id
 * @property int|null $artefact_manufacture_task_id
 * @property string|null $label
 * @property int $position
 * @property JobOrderItemTaskStateEnum $state
 * @property numeric $quantity_required
 * @property numeric $quantity_made
 * @property numeric $quantity_rejected
 * @property int|null $combined_task_id
 * @property int|null $employee_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\JobOrderItemTaskAllotment> $allotments
 * @property-read Group|null $group
 * @property-read \App\Models\Production\JobOrder|null $jobOrder
 * @property-read \App\Models\Production\JobOrderItem|null $jobOrderItem
 * @property-read \App\Models\Production\ManufactureTask|null $manufactureTask
 * @property-read \App\Models\Production\ArtefactManufactureTask|null $recipeStep
 * @property-read Organisation $organisation
 * @property-read \App\Models\Production\Production|null $production
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\ManufactureTaskSession> $sessions
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\ManufactureTaskSessionShare> $sessionShares
 * @property-read \Illuminate\Database\Eloquent\Collection<int, JobOrderItemTask> $combinedMembers
 * @method static \Illuminate\Database\Eloquent\Builder<static>|JobOrderItemTask newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|JobOrderItemTask newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|JobOrderItemTask query()
 * @mixin \Eloquent
 */
class JobOrderItemTask extends Model
{
    /**
     * Who a step is for: its own operator, else the sub-job's, else the job order's.
     * Needs job_order_items and job_orders joined.
     */
    public const string ASSIGNEE_SQL = 'coalesce(job_order_item_tasks.employee_id, job_order_items.employee_id, job_orders.employee_id)';

    /**
     * A step split between artisans (HELP-5178) is for those artisans only.
     */
    public const string IS_SPLIT_SQL = 'exists (select 1 from job_order_item_task_allotments allotments where allotments.job_order_item_task_id = job_order_item_tasks.id)';

    public const string SPLIT_TO_SQL = 'exists (select 1 from job_order_item_task_allotments allotments where allotments.job_order_item_task_id = job_order_item_tasks.id and allotments.employee_id = ?)';

    private const string APPROVED_PLAN_STEPS_SQL = "from manufacture_day_plan_steps plan_steps
        join manufacture_day_plans plans on plans.id = plan_steps.manufacture_day_plan_id
        where plan_steps.job_order_item_task_id = job_order_item_tasks.id and plans.state = 'approved'";

    /**
     * Where a production releases work by day plan (HELP-5028), what artisans can see and start: a started step, a
     * trial run, or a step its latest approved plan up to the day (the binding) has on. Needs job_orders joined.
     */
    public const string RELEASED_BY_DAY_PLAN_SQL = "(job_order_item_tasks.state = 'in_progress' or ".self::IS_SPLIT_SQL." or not (".JobOrder::NOT_TRIAL_RUN_SQL.") or coalesce((
        select plan_steps.unplaced_reason is null and not jsonb_exists(plan_steps.data, 'not_applied') ".self::APPROVED_PLAN_STEPS_SQL."
        and plans.date <= ? order by plans.date desc limit 1), false))";

    /**
     * The step's place in an artisan's approved day: bindings are the day and the employee id.
     */
    public const string DAY_PLAN_POSITION_SQL = "(select plan_steps.position ".self::APPROVED_PLAN_STEPS_SQL."
        and plans.date = ? and plan_steps.employee_id = ? and plan_steps.unplaced_reason is null)";

    protected static function booted(): void
    {
        static::saved(function (self $model) {
            BroadcastManufactureFloorChanged::dispatchOncePerTransaction($model->production_id);
            if ($model->wasChanged('state')) {
                BroadcastPartnerProductionChanged::dispatchForJobOrder($model->job_order_id);
            }
        });
    }

    protected $guarded = [];

    protected $casts = [
        'state' => JobOrderItemTaskStateEnum::class,
    ];

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }

    public function jobOrderItem(): BelongsTo
    {
        return $this->belongsTo(JobOrderItem::class);
    }

    public function manufactureTask(): BelongsTo
    {
        return $this->belongsTo(ManufactureTask::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function unitsPerArtefact(): float
    {
        $units = (float) ($this->recipeStep?->units_per_artefact ?: 1);

        return $this->isRecordedInKg() ? $units : ArtefactManufactureTask::exactUnits($units);
    }

    public function requiredFor(float|int|string $artefacts): float
    {
        return round((float) $artefacts * $this->unitsPerArtefact(), 3);
    }

    public function artefactsIn(float|int|string|null $stepQuantity = null): float
    {
        return ArtefactManufactureTask::wholeArtefacts((float) ($stepQuantity ?? $this->quantity_made), $this->unitsPerArtefact());
    }

    public function isInRecipe(): bool
    {
        return $this->recipeStep !== null;
    }

    /**
     * @param  bool  $givesBack  whether a shared step asking for less hands back what it was given past that
     */
    public function setRequiredQuantity(float $quantity, bool $givesBack = true): self
    {
        $this->update(['quantity_required' => $quantity]);
        $this->fitAllotmentsToRequired();
        $task = CalculateJobOrderItemTaskQuantities::run($this);
        if (!ShareMixPool::poolKey($task)) {
            return $task;
        }
        ShareMixPool::make()->settle($task, $givesBack);

        return $task->refresh();
    }

    /**
     * A step asking for more than its line needs today comes down to that, or to what is made on it
     * when that is more: a count it kept because of an entry that was later lowered, moved away or
     * voided does not stay behind and keep the step open (HELP-5182). A count lowered on purpose,
     * like work credited to a carried job, is never raised back. With something made, kg and shared
     * steps, lines that no longer follow the recipe and a step holding an entry with extra a manager
     * authorised (that extra comes off through its own correction) are left as they are.
     */
    public function comeDownToLine(): self
    {
        if (!$this->isInRecipe()) {
            return $this;
        }

        $made = (float) $this->quantity_made;
        if ($made > 0 && ($this->isRecordedInKg() || ShareMixPool::poolKey($this) || !$this->jobOrderItem->followsRecipe() || $this->holdsAuthorisedExtra())) {
            return $this;
        }

        $needed = max($made, $this->requiredFor($this->jobOrderItem->quantity));
        if ((float) $this->quantity_required <= $needed) {
            return $this;
        }

        return $this->setRequiredQuantity($needed);
    }

    private function holdsAuthorisedExtra(): bool
    {
        $sessionIds = collect($this->jobOrder->data['overproductions'] ?? [])->pluck('session_id')->filter();

        return $sessionIds->isNotEmpty() && $this->sessions()->whereIn('id', $sessionIds)->exists();
    }

    public function mixBatchKg(): ?float
    {
        return $this->isRecordedInKg() ? ($this->recipeStep?->mix_batch_kg ?: null) : null;
    }

    public static function isWholeMixBatches(float $quantity, float $mixBatchKg): bool
    {
        $batches = $quantity / $mixBatchKg;

        return abs($batches - round($batches)) < 1e-6;
    }

    public static function wholeMixBatchesMessage(float $mixBatchKg): string
    {
        return __('This mix is made in whole batches of :kg kg, enter :kg, :double, :triple…', ['kg' => $mixBatchKg, 'double' => round(2 * $mixBatchKg, 3), 'triple' => round(3 * $mixBatchKg, 3)]);
    }

    /**
     * A combined mix is made in batches only when every line shares the same batch size.
     *
     * @param Collection<int, JobOrderItemTask> $members
     */
    public static function sharedMixBatchKg(Collection $members): ?float
    {
        $sizes = $members->map(fn (JobOrderItemTask $member) => $member->mixBatchKg())->unique();

        return $sizes->count() == 1 ? $sizes->first() : null;
    }

    /**
     * Model::refresh() leaves relations to pivot models as they were, and a recipe step is one.
     */
    public function refresh()
    {
        $this->unsetRelation('recipeStep');

        return parent::refresh();
    }

    /**
     * The whole product in development, or only this step of its recipe (HELP-4982: MMSS Packing while Making and Shrinking keep their targets).
     */
    public function isPaidAsDevelopment(): bool
    {
        return $this->jobOrderItem->artefact->isPaidAsDevelopment() || (bool) $this->recipeStep?->is_in_development;
    }

    public function recipeStep(): BelongsTo
    {
        return $this->belongsTo(ArtefactManufactureTask::class, 'artefact_manufacture_task_id');
    }

    /**
     * The task's name, with the step's label when the task is in the recipe more than once (Mixing – Red).
     */
    public function stepName(): string
    {
        return ArtefactManufactureTask::stepName($this->manufactureTask->name, $this->label);
    }

    /**
     * The same step on another line of the same artefact, such as a carried or split part of the order.
     */
    public function stepKey(): string
    {
        return ArtefactManufactureTask::key($this->manufacture_task_id, $this->label);
    }

    public function isRecordedInKg(): bool
    {
        return (bool) $this->manufactureTask?->is_recorded_in_kg;
    }

    public function unit(): ?string
    {
        return $this->isRecordedInKg() ? 'kg' : null;
    }

    /**
     * What the step counts, shown after its quantities (HELP-4672): null for kg, which the unit says.
     */
    public function unitName(): ?string
    {
        if ($this->isRecordedInKg()) {
            return null;
        }

        return $this->recipeStep?->unit_name
            ?: ($this->packSize() ? data_get($this->jobOrderItem?->artefact?->artefactFamily?->data, 'pack_name') : null)
            ?: null;
    }

    public function pieceName(): ?string
    {
        return $this->isRecordedInKg() || $this->unitsPerArtefact() > 1 ? null : $this->jobOrderItem?->artefact?->unitName();
    }

    public function packSize(): ?int
    {
        return $this->isRecordedInKg() ? null : ArtefactManufactureTask::packSize($this->unitsPerArtefact());
    }

    /**
     * A step limited to named artisans is open to all of them until it is given to one: the
     * operator of the job or the sub-job does not inherit it.
     */
    public function isRestricted(): bool
    {
        return (bool) $this->manufactureTask?->artisans->isNotEmpty();
    }

    public function isAllowedFor(?Employee $employee): bool
    {
        return !$this->isRestricted() || ($employee && $this->manufactureTask->artisans->contains('id', $employee->id));
    }

    /**
     * Addressed to this employee: one of the artisans it is split between, else named on the step or
     * inherited from the job, or one of the allowed artisans of a restricted step nobody has been given yet.
     */
    public function isFor(?Employee $employee): bool
    {
        if (!$employee) {
            return false;
        }

        if ($this->allotments->isNotEmpty()) {
            return $this->allotments->contains('employee_id', $employee->id);
        }

        return $this->assigneeId() == $employee->id
            || ($this->employee_id === null && $this->isRestricted() && $this->isAllowedFor($employee));
    }

    public function assigneeId(): ?int
    {
        return $this->employee_id ?? ($this->isRestricted() ? null : $this->jobOrderItem->artisanId());
    }

    public function assignee(): ?Employee
    {
        if ($this->employee_id) {
            return $this->employee;
        }

        return $this->isRestricted() ? null : $this->jobOrderItem->artisan();
    }

    public function isReleasedByDayPlan(string $today): bool
    {
        return self::whereKey($this->id)
            ->join('job_orders', 'job_orders.id', '=', 'job_order_item_tasks.job_order_id')
            ->whereRaw(self::RELEASED_BY_DAY_PLAN_SQL, [$today])
            ->exists();
    }

    public function scopeUnworked(Builder $query): Builder
    {
        return $query->where('state', JobOrderItemTaskStateEnum::TODO)
            ->whereDoesntHave('sessions')
            ->whereDoesntHave('sessionShares');
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereHas('jobOrder')->whereHas('jobOrderItem');
    }

    /**
     * @param Collection<int, JobOrderItemTask> $siblings tasks of the same job order item, including this one
     */
    /**
     * A step waits for the earlier steps its recipe step names in waits_for, or, when it names none, for every
     * earlier step that holds up later ones. A mix in kg stops holding others up once some of it is made.
     *
     * @param Collection<int, JobOrderItemTask> $siblings tasks of the same job order item, including this one
     */
    public function blockingStep(Collection $siblings): ?JobOrderItemTask
    {
        if ($this->state != JobOrderItemTaskStateEnum::TODO) {
            return null;
        }

        $waitsFor = $this->recipeStep?->waits_for;
        if ($waitsFor !== null) {
            $isAwaited = fn (JobOrderItemTask $sibling) => $sibling->id != $this->id && in_array($sibling->artefact_manufacture_task_id, $waitsFor);
        } else {
            $blockingStepIds = $this->jobOrderItem->artefact->manufactureTasks
                ->filter(fn (ManufactureTask $manufactureTask) => $manufactureTask->pivot->blocks_later_steps ?? true)
                ->map(fn (ManufactureTask $manufactureTask) => $manufactureTask->pivot->id);
            $isAwaited = fn (JobOrderItemTask $sibling) => $sibling->id == $this->id || $blockingStepIds->contains($sibling->artefact_manufacture_task_id);
        }

        $firstUnfinished = $siblings
            ->filter($isAwaited)
            ->when($waitsFor !== null, fn (Collection $awaited) => $awaited->push($this))
            ->sortBy([['position', 'asc'], ['id', 'asc']])
            ->first(fn (JobOrderItemTask $sibling) => $sibling->state != JobOrderItemTaskStateEnum::DONE
                && ($sibling->id == $this->id || !$sibling->isRecordedInKg() || (float) $sibling->quantity_made <= 0));

        return $firstUnfinished && $firstUnfinished->id != $this->id ? $firstUnfinished : null;
    }

    /**
     * Whether this step can only be worked once the earlier sibling step is: the steps it names in waits_for,
     * or, when it names none, every earlier step that holds up later ones.
     */
    public function awaits(JobOrderItemTask $earlier): bool
    {
        if ([$earlier->position, $earlier->id] >= [$this->position, $this->id]) {
            return false;
        }

        $waitsFor = $this->recipeStep?->waits_for;

        return $waitsFor !== null ? in_array($earlier->artefact_manufacture_task_id, $waitsFor) : ($earlier->recipeStep !== null && ($earlier->recipeStep->blocks_later_steps ?? true));
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ManufactureTaskSession::class);
    }

    public function sessionShares(): HasMany
    {
        return $this->hasMany(ManufactureTaskSessionShare::class);
    }

    public function allotments(): HasMany
    {
        return $this->hasMany(JobOrderItemTaskAllotment::class)->orderBy('id');
    }

    /**
     * What each artisan made on this step, by employee id, from their closed sessions.
     *
     * @return Collection<int, float>
     */
    public function madeByEmployee(): Collection
    {
        return $this->sessions()
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->where('is_combined', false)
            ->whereNotNull('employee_id')
            ->groupBy('employee_id')
            ->selectRaw('employee_id, sum(quantity_made) as made')
            ->pluck('made', 'employee_id')
            ->map(fn ($made) => (float) $made);
    }

    /**
     * The shares of a split step always add up to the step: more goes to whoever has most left, less
     * comes off whoever has most left, never below what an artisan already made.
     */
    public function fitAllotmentsToRequired(): void
    {
        $allotments = $this->allotments()->get();
        if ($allotments->isEmpty()) {
            return;
        }

        $made  = $this->madeByEmployee();
        $diff  = round((float) $this->quantity_required - (float) $allotments->sum('quantity'), 3);
        $rooms = $allotments->sortByDesc(fn (JobOrderItemTaskAllotment $allotment) => (float) $allotment->quantity - $made->get($allotment->employee_id, 0));

        if ($diff > 0) {
            $rooms->first()->update(['quantity' => round((float) $rooms->first()->quantity + $diff, 3)]);
        }

        foreach ($diff < 0 ? $rooms : [] as $allotment) {
            $taken = min(-$diff, max(0, round((float) $allotment->quantity - $made->get($allotment->employee_id, 0), 3)));
            if ($taken <= 0) {
                break;
            }
            $allotment->update(['quantity' => round((float) $allotment->quantity - $taken, 3)]);
            $diff = round($diff + $taken, 3);
        }

        $this->unsetRelation('allotments');
    }

    public function allotmentFor(?Employee $employee): ?JobOrderItemTaskAllotment
    {
        return $employee ? $this->allotments->firstWhere('employee_id', $employee->id) : null;
    }

    /**
     * A step is shared between artisans only when it counts pieces on its own: a step in kg, a mix
     * shared between lines or a step combined with other lines is worked whole.
     */
    public function canBeShared(): bool
    {
        return !$this->isRecordedInKg()
            && !ShareMixPool::poolKey($this)
            && $this->combined_task_id === null
            && !$this->jobOrderItem->repackSources($this->jobOrderItem->data)
            && !isset($this->jobOrderItem->data['fill']);
    }

    public function combinedMembers(): HasMany
    {
        return $this->hasMany(JobOrderItemTask::class, 'combined_task_id');
    }

    /**
     * The steps worked as one batch with this one, lead first, or just this step when it is not combined.
     *
     * @return Collection<int, JobOrderItemTask>
     */
    public function combinedGroup(): Collection
    {
        if (!$this->combined_task_id) {
            return collect([$this]);
        }

        $members = JobOrderItemTask::where('combined_task_id', $this->combined_task_id)
            ->live()
            ->orderByRaw('id = ? desc', [$this->combined_task_id])
            ->orderBy('id')
            ->get();

        return $members->count() > 1 ? $members->values() : collect([$this]);
    }

    /**
     * Who worked this step and for how long: its own closed sessions, plus its share of the
     * combined sessions it was made in. Needs sessions.user and sessionShares.session.user loaded.
     *
     * @return Collection<int, array{user: \App\Models\SysAdmin\User, hours: float, pay: float|null}>
     */
    public function closedWork(): Collection
    {
        $own = $this->sessions
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->where('is_combined', false)
            ->map(fn (ManufactureTaskSession $session) => [
                'user'  => $session->user,
                'hours' => $session->paidHours(),
                'pay'   => $session->pay === null ? null : (float) $session->pay,
            ]);

        $shared = $this->sessionShares
            ->filter(fn (ManufactureTaskSessionShare $share) => $share->session->state == ManufactureTaskSessionStateEnum::CLOSED)
            ->map(fn (ManufactureTaskSessionShare $share) => [
                'user'  => $share->session->user,
                'hours' => $share->session->paidHours() * (float) $share->share,
                'pay'   => $share->session->pay === null ? null : round((float) $share->session->pay * (float) $share->share, 2),
            ]);

        return $own->concat($shared)->values();
    }
}
