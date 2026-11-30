<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artisan;

use App\Actions\Production\ManufactureArtisanDay\HydrateManufactureArtisanDays;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\Production\Artefact;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\ArtisanExclusion;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\Production;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The fastest working artisans for each unfinished step, from what they recorded on the same step (task, label and
 * units per artefact, and target) of the product's family. A session made against a target far from today's is left
 * out: AWFO filling went from 17 to 170 an hour, so its older sessions cannot be compared with the newer ones. Only a guide for whoever assigns the step: it never touches pay.
 */
class GetStepArtisanSuggestions
{
    use AsObject;

    public const int MAX_SUGGESTIONS = 3;
    public const int MIN_SESSIONS = 3;
    public const int MIN_SESSION_MINUTES = 15;
    public const int LOOK_BACK_DAYS = 180;
    public const int MIN_PROFILE_SESSIONS = 5;
    public const int HALF_LIFE_DAYS = 30;
    public const float MAX_TARGET_CHANGE = 1.5;

    private const string PAID_HOURS_SQL = '(extract(epoch from manufacture_task_sessions.ended_at - manufacture_task_sessions.started_at) / 3600 - manufacture_task_sessions.break_minutes / 60.0)';

    /**
     * @param  Collection<int, JobOrderItemTask>  $tasks  with jobOrderItem.artefact, recipeStep and manufactureTask.artisans
     *
     * @return array<int, array<int, array{id: int, name: string, rate: float, low: float|null, high: float|null, hours: float, sessions: int, clocked_in: bool}>> keyed by job step id
     */
    public function handle(Production $production, Collection $tasks): array
    {
        $tasks = $tasks->toBase()->filter(
            fn (JobOrderItemTask $task) => $task->state != JobOrderItemTaskStateEnum::DONE
            && $task->recipeStep
            && $task->jobOrderItem->artefact
            && $task->quantity_required > $task->quantity_made
            && !$task->isPaidAsDevelopment()
        );
        if ($tasks->isEmpty()) {
            return [];
        }

        $speeds   = $this->speeds($production, $tasks->map(fn (JobOrderItemTask $task) => self::stepOfTask($task)));
        $excluded = ArtisanExclusion::employeeIdsByArtefact($tasks->map(fn (JobOrderItemTask $task) => $task->jobOrderItem->artefact_id));

        return $tasks->mapWithKeys(function (JobOrderItemTask $task) use ($speeds, $excluded) {
            $left = (float) $task->quantity_required - (float) $task->quantity_made;

            return [
                $task->id => $speeds->get(self::stepKey(self::stepOfTask($task)), collect())
                    ->filter(fn (object $speed) => !$task->isRestricted() || $task->manufactureTask->artisans->contains('id', $speed->employee_id))
                    ->reject(fn (object $speed) => in_array($speed->employee_id, $excluded[$task->jobOrderItem->artefact_id] ?? []))
                    ->take(self::MAX_SUGGESTIONS)
                    ->map(fn (object $speed) => [
                        'id'         => $speed->employee_id,
                        'name'       => $speed->contact_name,
                        'rate'       => round((float) $speed->rate, 1),
                        'low'        => $speed->low === null ? null : round($speed->low, 1),
                        'high'       => $speed->high === null ? null : round($speed->high, 1),
                        'hours'      => round($left / (float) $speed->rate, 1),
                        'sessions'   => (int) $speed->sessions,
                        'clocked_in' => (bool) $speed->clocked_in,
                    ])
                    ->values()
                    ->all(),
            ];
        })->all();
    }

    /**
     * @param  Collection<int, array{artefact: Artefact, step: ArtefactManufactureTask, left: float}>  $steps
     *
     * @return Collection<string, Collection<int, object>> by stepKey(), fastest first
     */
    public function speeds(Production $production, Collection $steps): Collection
    {
        $sessions  = $this->comparableSessions($production, $steps);
        $clockedIn = DB::table('timesheets')
            ->where('subject_type', 'Employee')
            ->whereIn('subject_id', $sessions->flatten(1)->pluck('employee_id')->unique()->values())
            ->whereDate('date', now(ManufacturePayrollAdjustment::timezone($production))->toDateString())
            ->pluck('subject_id')
            ->flip();

        return $sessions->map(
            fn (Collection $ofStep) => $ofStep
            ->groupBy('employee_id')
            ->filter(fn (Collection $own) => $own->count() >= self::MIN_SESSIONS)
            ->map(fn (Collection $own, int $employeeId) => (object) [
                'employee_id'  => $employeeId,
                'contact_name' => $own->first()->contact_name,
                'rate'         => self::rateAt($own, 0.5),
                'low'          => $own->count() >= self::MIN_PROFILE_SESSIONS ? self::rateAt($own, 0.25) : null,
                'high'         => $own->count() >= self::MIN_PROFILE_SESSIONS ? self::rateAt($own, 0.75) : null,
                'sessions'     => $own->count(),
                'clocked_in'   => $clockedIn->has($employeeId),
            ])
            ->sortBy([['rate', 'desc'], ['contact_name', 'asc']])
            ->values()
        )->filter(fn (Collection $speeds) => $speeds->isNotEmpty());
    }

    /**
     * The units per hour of all the artisans together on each step, for an artisan with no speed of their own.
     *
     * @param  Collection<int, array{artefact: Artefact, step: ArtefactManufactureTask, left: float}>  $steps
     *
     * @return Collection<string, float> by stepKey()
     */
    public function teamRates(Production $production, Collection $steps): Collection
    {
        return $this->comparableSessions($production, $steps)
            ->filter(fn (Collection $sessions) => $sessions->count() >= self::MIN_SESSIONS)
            ->map(fn (Collection $sessions) => self::rateAt($sessions, 0.5));
    }

    /**
     * The speed a share of the work is slower than: 0.5 is the median. From MIN_PROFILE_SESSIONS a session counts half
     * as much for every HALF_LIFE_DAYS of age; with fewer, one unusual recent session would decide the speed.
     *
     * @param  Collection<int, object>  $sessions
     */
    private static function rateAt(Collection $sessions, float $share): float
    {
        $isWeighted = $sessions->count() >= self::MIN_PROFILE_SESSIONS;
        $weights    = $sessions->sortBy([['rate', 'asc'], ['id', 'asc']])->values()->map(fn (object $session) => [
            'rate'   => (float) $session->rate,
            'weight' => $isWeighted ? 0.5 ** (max(0, (float) $session->age_days) / self::HALF_LIFE_DAYS) : 1.0,
        ]);
        $target   = $weights->sum('weight') * $share;
        $sum      = 0.0;
        $previous = null;
        foreach ($weights as $session) {
            $at = $sum + $session['weight'] / 2;
            if ($at >= $target) {
                return $previous
                    ? $previous['rate'] + ($session['rate'] - $previous['rate']) * ($target - $previous['at']) / ($at - $previous['at'])
                    : $session['rate'];
            }
            $previous = ['rate' => $session['rate'], 'at' => $at];
            $sum     += $session['weight'];
        }

        return $previous['rate'];
    }

    /**
     * @param  Collection<int, array{artefact: Artefact, step: ArtefactManufactureTask, left: float}>  $steps
     *
     * @return Collection<string, Collection<int, object>> by stepKey()
     */
    private function comparableSessions(Production $production, Collection $steps): Collection
    {
        $artefacts = $steps->pluck('artefact');

        return DB::table('manufacture_task_sessions')
            ->join('job_order_item_tasks', 'job_order_item_tasks.id', 'manufacture_task_sessions.job_order_item_task_id')
            ->join('artefacts_manufacture_tasks', 'artefacts_manufacture_tasks.id', 'job_order_item_tasks.artefact_manufacture_task_id')
            ->join('artefacts', 'artefacts.id', 'artefacts_manufacture_tasks.artefact_id')
            ->join('employees', 'employees.id', 'manufacture_task_sessions.employee_id')
            ->whereIn('manufacture_task_sessions.id', HydrateManufactureArtisanDays::artisanSessions($production)->select('id'))
            ->where('employees.state', EmployeeStateEnum::WORKING->value)
            ->whereNull('employees.deleted_at')
            ->where('manufacture_task_sessions.state', ManufactureTaskSessionStateEnum::CLOSED->value)
            ->where('manufacture_task_sessions.activity_type', ManufactureTaskSessionActivityTypeEnum::PRODUCTION->value)
            ->where('manufacture_task_sessions.is_combined', false)
            ->where('manufacture_task_sessions.quantity_made', '>', 0)
            ->where('manufacture_task_sessions.started_at', '>=', now()->subDays(self::LOOK_BACK_DAYS))
            ->where(fn ($query) => $query->whereNull('manufacture_task_sessions.left_open_after_shift_at')->orWhereNotNull('manufacture_task_sessions.shift_end_resolved_at'))
            ->whereRaw(self::PAID_HOURS_SQL.' >= ?', [self::MIN_SESSION_MINUTES / 60])
            ->where(
                fn ($query) => $query
                ->whereRaw('coalesce(artefacts_manufacture_tasks.standard_rate, 0) = 0')
                ->orWhereRaw(
                    'manufacture_task_sessions.standard_rate between artefacts_manufacture_tasks.standard_rate / ?::numeric and artefacts_manufacture_tasks.standard_rate * ?::numeric',
                    [self::MAX_TARGET_CHANGE, self::MAX_TARGET_CHANGE]
                )
            )
            ->whereIn('artefacts_manufacture_tasks.manufacture_task_id', $steps->pluck('step.manufacture_task_id')->unique()->values())
            ->where(
                fn ($query) => $query
                ->whereIn('artefacts.artefact_family_id', $artefacts->pluck('artefact_family_id')->filter()->unique()->values())
                ->orWhereIn('artefacts.id', $artefacts->whereNull('artefact_family_id')->pluck('id')->unique()->values())
            )
            ->select([
                'manufacture_task_sessions.id',
                'employees.id as employee_id',
                'employees.contact_name',
                'artefacts_manufacture_tasks.manufacture_task_id',
                'artefacts_manufacture_tasks.units_per_artefact',
                'artefacts_manufacture_tasks.standard_rate',
                'artefacts_manufacture_tasks.label as step_label',
                DB::raw("coalesce('family-' || artefacts.artefact_family_id, 'artefact-' || artefacts.id) as product"),
                DB::raw('manufacture_task_sessions.quantity_made / '.self::PAID_HOURS_SQL.' as rate'),
            ])
            ->selectRaw('extract(epoch from ?::timestamptz - manufacture_task_sessions.started_at) / 86400 as age_days', [now()->toIso8601String()])
            ->get()
            ->groupBy(fn (object $session) => self::key($session->product, $session->manufacture_task_id, $session->step_label, $session->units_per_artefact, $session->standard_rate));
    }

    /**
     * @return array{artefact: Artefact, step: ArtefactManufactureTask, left: float}
     */
    public static function stepOfTask(JobOrderItemTask $task): array
    {
        return [
            'artefact' => $task->jobOrderItem->artefact,
            'step'     => $task->recipeStep,
            'left'     => (float) $task->quantity_required - (float) $task->quantity_made,
        ];
    }

    /**
     * @param  array{artefact: Artefact, step: ArtefactManufactureTask, left: float}  $step
     */
    public static function stepKey(array $step): string
    {
        $artefact = $step['artefact'];

        return self::key(
            $artefact->artefact_family_id ? 'family-'.$artefact->artefact_family_id : 'artefact-'.$artefact->id,
            $step['step']->manufacture_task_id,
            $step['step']->label,
            $step['step']->units_per_artefact,
            $step['step']->standard_rate
        );
    }

    private static function key(string $product, int $manufactureTaskId, ?string $label, float|string $unitsPerArtefact, float|string|null $target): string
    {
        return $product.'|'.ArtefactManufactureTask::key($manufactureTaskId, $label).'|'.(float) $unitsPerArtefact.'|'.(float) $target;
    }
}
