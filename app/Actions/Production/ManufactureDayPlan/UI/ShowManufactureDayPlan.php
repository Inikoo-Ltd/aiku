<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan\UI;

use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanUnplacedReasonEnum;
use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Actions\Production\ManufactureDayPlan\GetDayPlanArtisans;
use App\Actions\Production\ManufactureDayPlan\GetDayPlanEarnings;
use App\Actions\Production\ManufactureDayPlan\GetDayPlanWork;
use App\Actions\Production\ManufactureDayPlan\ShareManufactureDayPlanStep;
use App\Actions\Production\ManufactureDayPlan\WithDayPlanAuthorisation;
use App\Actions\Production\Production\UI\ShowArtisansDashboard;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanMinutesSourceEnum;
use App\Models\Production\ArtisanExclusion;
use App\Models\Production\ManufactureDayPlan;
use App\Models\Production\ManufactureDayPlanStep;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The plan of a day as proposed or approved, with what is worth checking worked out again each time it is opened.
 */
class ShowManufactureDayPlan extends OrgAction
{
    use WithDayPlanAuthorisation;

    private string $date;

    public function authorize(ActionRequest $request): bool
    {
        return self::canView($request->user(), $this->production);
    }

    public function asController(Organisation $organisation, Production $production, ActionRequest $request): ?ManufactureDayPlan
    {
        $this->initialisationFromProduction($production, $request);
        $this->date = IndexJobOrderPlan::parseDate($request->query('date'), $production);

        return $this->handle($production, $this->date);
    }

    public function handle(Production $production, string $date): ?ManufactureDayPlan
    {
        return ManufactureDayPlan::where('production_id', $production->id)->whereDate('date', $date)->with('approvedBy')->first();
    }

    /**
     * @param  bool  $withEarnings  only for who can see artisan earnings (ShowArtisansDashboard::canSeeArtisanEarnings)
     *
     * @return array{artisans: array<int, array<string, mixed>>, steps: array<int, array<string, mixed>>, earnings?: array<int, array<string, mixed>>}
     */
    public function getBoard(Production $production, string $date, ?ManufactureDayPlan $plan, bool $withEarnings = false): array
    {
        $rows = $plan
            ? $plan->steps()
                ->with(['jobOrderItemTask.jobOrder.employee', 'jobOrderItemTask.jobOrderItem.artefact.artefactFamily', 'jobOrderItemTask.jobOrderItem.employee', 'jobOrderItemTask.jobOrderItem.jobOrder.employee', 'jobOrderItemTask.manufactureTask.artisans', 'jobOrderItemTask.recipeStep', 'jobOrderItemTask.employee'])
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->toBase()
                ->filter(fn (ManufactureDayPlanStep $row) => $row->jobOrderItemTask?->jobOrder && $row->jobOrderItemTask->jobOrderItem)
            : collect();

        $leads    = $rows->whereNull('lead_id');
        $members  = $rows->whereNotNull('lead_id')->groupBy('lead_id');
        $work     = $rows->isEmpty() ? collect() : GetDayPlanWork::run($production, $date, $rows->pluck('job_order_item_task_id')->all());
        $unitOf   = $work->flatMap(fn (array $unit, string $key) => $unit['tasks']->mapWithKeys(fn ($task) => ['t'.$task->id => $key]))->all();
        $leadOf   = $leads->filter(fn (ManufactureDayPlanStep $row) => isset($unitOf['t'.$row->job_order_item_task_id]))->keyBy(fn (ManufactureDayPlanStep $row) => $unitOf['t'.$row->job_order_item_task_id]);
        $stock    = GetDayPlanWork::stock($work);
        $artisans = GetDayPlanArtisans::run($production, $date, $plan->off_employee_ids ?? [], $leads->pluck('employee_id')->filter()->unique()->values()->all());
        $free     = $plan ? ShareManufactureDayPlanStep::freeMinutes($plan, $artisans) : [];

        $steps = $leads
            ->sortBy(fn (ManufactureDayPlanStep $row) => [$row->unplaced_reason ? 1 : 0, $row->position, $row->id])
            ->map(function (ManufactureDayPlanStep $row) use ($plan, $date, $members, $work, $unitOf, $leadOf, $artisans, $free, &$stock) {
                $unit  = $work->get($unitOf['t'.$row->job_order_item_task_id] ?? '');
                $short = [];
                if ($unit) {
                    $short = GetDayPlanWork::shortMaterials($unit, $stock);
                    if (!$row->unplaced_reason) {
                        GetDayPlanWork::takeMaterials($unit, $stock);
                    }
                }

                return [
                    ...$this->serializeStep($row, $members->get($row->id, collect()), $unit, $short, $unit ? $this->waitsFor($row, $unit, $work, $leadOf) : [], $date),
                    'share_with' => ShareManufactureDayPlanStep::suggestions($plan, $row, $unit, $artisans, $free),
                ];
            })
            ->values()
            ->all();

        $board = [
            'artisans' => $artisans->values()->all(),
            'steps'    => $steps,
        ];

        if ($withEarnings && $plan && self::isBeforeFirstShift($production, $date, $artisans)) {
            $board['earnings'] = GetDayPlanEarnings::run($production, $date, $artisans, $leads
                ->filter(fn (ManufactureDayPlanStep $row) => $row->employee_id && !$row->unplaced_reason)
                ->sortBy(fn (ManufactureDayPlanStep $row) => [$row->position, $row->id])
                ->map(fn (ManufactureDayPlanStep $row) => ['row' => $row, 'unit' => $work->get($unitOf['t'.$row->job_order_item_task_id] ?? '')])
                ->values());
        }

        return $board;
    }

    /**
     * Once work starts, finished steps leave the plan's open work and an estimate would shrink as they are made.
     *
     * @param  Collection<int, array<string, mixed>>  $artisans
     */
    public static function isBeforeFirstShift(Production $production, string $date, Collection $artisans): bool
    {
        $today = IndexJobOrderPlan::today($production);
        if ($date !== $today) {
            return $date > $today;
        }

        $now   = now(ManufacturePayrollAdjustment::timezone($production));
        $first = $artisans->whereNotNull('paid_minutes')->min('start');

        return $first !== null && $now->hour * 60 + $now->minute < $first;
    }

    /**
     * @param  array{rate: float, low: float|null, high: float|null, sessions: int}|null  $profile
     *
     * @return array{rate: float, low: float|null, high: float|null, sessions: int}|null
     */
    private static function roundedProfile(?array $profile): ?array
    {
        return $profile ? array_map(fn (float|int|null $value) => is_float($value) ? round($value, 1) : $value, $profile) : null;
    }

    /**
     * The earlier steps that will not be finished before this one, as the plan stands.
     *
     * @param  array<string, mixed>  $unit
     * @param  Collection<string, array<string, mixed>>  $work
     * @param  Collection<string, ManufactureDayPlanStep>  $leadOf
     *
     * @return array<int, string>
     */
    private function waitsFor(ManufactureDayPlanStep $row, array $unit, Collection $work, Collection $leadOf): array
    {
        $waits = collect($unit['waits_for'])->filter(function (string $key) use ($row, $leadOf) {
            $awaited = $leadOf->get($key);

            return match (true) {
                !$awaited || $awaited->unplaced_reason                                                  => true,
                $awaited->employee_id === $row->employee_id && $awaited->position > $row->position      => true,
                $awaited->minutes_source === ManufactureDayPlanMinutesSourceEnum::UNTIMED               => false,
                default                                                                                => $awaited->minutes === null || $awaited->planned_minutes < $awaited->minutes,
            };
        });

        return $waits->map(fn (string $key) => $work->get($key)['lead']->stepName())->merge($unit['blocked_by'])->unique()->values()->all();
    }

    /**
     * @param  Collection<int, ManufactureDayPlanStep>  $members
     * @param  array<string, mixed>|null  $unit
     * @param  array<int, string>  $short
     * @param  array<int, string>  $waitsFor
     *
     * @return array<string, mixed>
     */
    private function serializeStep(ManufactureDayPlanStep $row, Collection $members, ?array $unit, array $short, array $waitsFor, string $date): array
    {
        $task       = $row->jobOrderItemTask;
        $isFinished = $row->minutes !== null && $row->planned_minutes >= $row->minutes;
        $isDone     = $task->state == JobOrderItemTaskStateEnum::DONE;

        return [
            'id'                  => $row->id,
            'employee_id'         => $row->employee_id,
            'position'            => $row->position,
            'is_locked'           => $row->is_locked,
            'unplaced_reason'     => $row->unplaced_reason?->value,
            'unplaced_label'      => $row->unplaced_reason ? ManufactureDayPlanUnplacedReasonEnum::labels()[$row->unplaced_reason->value] : null,
            'minutes'             => $row->minutes,
            'planned_minutes'     => $row->planned_minutes,
            'source'              => $row->minutes_source?->value,
            'source_label'        => $row->minutes_source ? ManufactureDayPlanMinutesSourceEnum::labels()[$row->minutes_source->value] : null,
            'step'                => $task->stepName(),
            'artefact_id'         => $task->jobOrderItem->artefact_id,
            'artefact_code'       => $task->jobOrderItem->artefact?->code,
            'artefact_name'       => $task->jobOrderItem->artefact?->name,
            'reference'           => $task->jobOrder->reference,
            'job_order_slug'      => $task->jobOrder->slug,
            'also'                => $members->map(fn (ManufactureDayPlanStep $member) => $member->jobOrderItemTask->jobOrder->reference.' '.$member->jobOrderItemTask->jobOrderItem->artefact?->code)->values()->all(),
            'quantity'            => (float) $row->quantity,
            'unit'                => $task->unit(),
            'pack_size'           => $task->packSize(),
            'unit_name'           => $task->unitName(),
            'piece_name'          => $task->pieceName(),
            'now_with'            => $task->assignee() && $task->assigneeId() !== $row->employee_id ? $task->assignee()->contact_name : null,
            'is_excluded'         => $row->employee_id !== null && in_array($row->employee_id, $unit['excluded_ids'] ?? []),
            'excluded_ids'        => $unit['excluded_ids'] ?? [],
            'profile'             => $row->minutes_source === ManufactureDayPlanMinutesSourceEnum::ARTISAN ? self::roundedProfile($unit['profiles'][$row->employee_id] ?? null) : null,
            'only_for'            => $task->manufactureTask->artisans->pluck('id')->all(),
            'is_done'             => $isDone,
            'is_being_worked'     => (bool) ($unit['is_being_worked'] ?? false),
            'is_not_open'         => !$isDone && !$unit,
            'needed_by'           => $unit['needed_by'] ?? null,
            'is_late'             => ($unit['needed_by'] ?? null) !== null && $unit['needed_by'] <= $date && ($row->unplaced_reason || !$isFinished),
            'short_materials'     => $short,
            'materials_unchecked' => (bool) ($unit['has_unlisted_materials'] ?? false),
            'is_first_time'       => (bool) ($unit['is_first_time'] ?? false),
            'waits_for'           => $waitsFor,
            'not_applied'         => $row->data['not_applied'] ?? null,
        ];
    }

    /**
     * @return array<int, array{id: int, artisan: string, artefact_code: string, artefact_name: string|null, excluded_by: string|null, created_at: mixed}>
     */
    public function getExclusions(Production $production): array
    {
        return ArtisanExclusion::where('production_id', $production->id)
            ->whereHas('employee')
            ->whereHas('artefact')
            ->with(['employee', 'artefact', 'excludedBy'])
            ->get()
            ->sortBy([fn ($a, $b) => strnatcasecmp($a->employee->contact_name, $b->employee->contact_name), fn ($a, $b) => strnatcasecmp($a->artefact->code, $b->artefact->code)])
            ->map(fn (ArtisanExclusion $exclusion) => [
                'id'            => $exclusion->id,
                'artisan'       => $exclusion->employee->contact_name,
                'artefact_code' => $exclusion->artefact->code,
                'artefact_name' => $exclusion->artefact->name,
                'excluded_by'   => $exclusion->excludedBy?->contact_name,
                'created_at'    => $exclusion->created_at,
            ])
            ->values()
            ->all();
    }

    public function htmlResponse(?ManufactureDayPlan $plan, ActionRequest $request): Response
    {
        $routeParameters = Arr::only($request->route()->originalParameters(), ['organisation', 'production']);

        return Inertia::render(
            'Org/Production/ManufactureDayPlan',
            [
                'breadcrumbs' => array_merge(IndexJobOrderPlan::make()->getBreadcrumbs($routeParameters), [[
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => 'grp.org.productions.show.operations.day_plan_proposal', 'parameters' => $routeParameters],
                        'label' => __('Plan the day'),
                    ],
                ]]),
                'title'       => __('Plan the day'),
                'pageHead'    => [
                    'title' => __('Plan the day'),
                    'icon'  => ['icon' => ['fal', 'fa-calendar-check'], 'title' => __('Plan the day')],
                    'actions' => $plan?->approved_steps !== null && $this->date <= IndexJobOrderPlan::today($this->production) ? [[
                        'type'  => 'button',
                        'style' => 'tertiary',
                        'icon'  => 'fal fa-balance-scale',
                        'label' => __('Planned vs actual'),
                        'route' => [
                            'name'       => 'grp.org.productions.show.operations.day_plan_results',
                            'parameters' => $routeParameters + ['date' => $this->date],
                        ],
                    ]] : [],
                ],
                'date'          => $this->date,
                'today'         => IndexJobOrderPlan::today($this->production),
                'can_manage'    => self::canManage($request->user(), $this->production),
                'production_id' => $this->production->id,
                'plan'          => $plan ? [
                    'id'               => $plan->id,
                    'is_approved'      => $plan->isApproved(),
                    'approved_at'      => $plan->approved_at,
                    'approved_by'      => $plan->approvedBy?->contact_name,
                    'proposed_at'      => $plan->proposed_at,
                    'off_employee_ids' => $plan->off_employee_ids,
                ] : null,
                'settings' => [
                    'releases_by_day_plan' => $this->production->releasesByDayPlan(),
                    'productive_minutes'   => $this->production->dayPlanProductiveMinutes(),
                ],
                'exclusions' => $this->getExclusions($this->production),
                'currency_code' => $this->organisation->currency->code,
                'board'    => $this->getBoard($this->production, $this->date, $plan, ShowArtisansDashboard::canSeeArtisanEarnings($request->user(), $this->production)),
            ]
        );
    }
}
