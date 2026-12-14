<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 09 Aug 2026 15:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureTaskSession\UI;

use App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\OverrideManufactureTaskSessionBand;
use App\Actions\OrgAction;
use App\Actions\Production\Artisan\GetArtisanWorkAreas;
use App\Actions\Production\Artisan\SetArtisanPayType;
use App\Actions\Production\ManufactureArtisanDay\HydrateManufactureArtisanDays;
use App\Actions\Production\Production\SetProductionRawMaterialBatches;
use App\Actions\Production\Production\UI\ShowArtisansDashboard;
use App\Enums\Production\Artisan\ArtisanPayTypeEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionBandOverrideReasonEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionTimeEditReasonEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionUnderTargetReasonEnum;
use App\Models\HumanResources\Employee;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\ManufactureArtisanDay;
use App\Models\Production\ManufactureBreak;
use App\Models\Production\ManufacturePayBand;
use App\Models\Production\ManufactureTask;
use App\Models\Production\ManufacturePreparationReason;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class IndexArtisans extends OrgAction
{
    private bool $canChangeLockedWeek = false;
    private Carbon $lockedBefore;
    private bool $canSeePay = false;
    private bool $isProductionManager = false;

    public function authorize(ActionRequest $request): bool
    {
        $this->canEdit = $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
        ]);
        $this->canChangeLockedWeek  = ManufacturePayrollAdjustment::canChangeLockedWeek($request->user(), $this->production);
        $this->lockedBefore         = ManufacturePayrollAdjustment::lockedBefore($this->production);
        $this->canSeePay            = ShowArtisansDashboard::canSeeArtisanEarnings($request->user(), $this->production);
        $this->isProductionManager  = $request->user()->authTo('org-supervisor.'.$this->organisation->id);

        return ShowArtisansDashboard::canSeeArtisans($request->user(), $this->production);
    }

    public function asController(Organisation $organisation, Production $production, ActionRequest $request): Production
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($production);
    }

    public function handle(Production $production): Production
    {
        return $production;
    }

    public function rules(): array
    {
        return [
            'from'                => ['sometimes', 'date'],
            'to'                  => ['sometimes', 'date', 'after_or_equal:from'],
            'manufacture_task_id' => ['sometimes', 'integer'],
            'under_target'        => ['sometimes', 'boolean'],
            'artisan_pay_type'    => ['sometimes', 'nullable', Rule::enum(ArtisanPayTypeEnum::class)],
            'time_edited'         => ['sometimes', 'boolean'],
            'band_overridden'     => ['sometimes', 'boolean'],
            'activity'            => ['sometimes', 'nullable', Rule::in(['production', ...array_map(fn (ManufactureTaskSessionActivityTypeEnum $activity) => $activity->value, ManufactureTaskSessionActivityTypeEnum::floorActivities())])],
            'preparation_reason'  => ['sometimes', 'nullable', 'string', 'regex:/^(none|\d+)$/'],
            'break_overrun'       => ['sometimes', 'boolean'],
            'work_area_id'        => ['sometimes', 'nullable', 'integer'],
        ];
    }

    public function htmlResponse(Production $production, ActionRequest $request): Response
    {
        $from             = Carbon::parse(Arr::get($this->validatedData, 'from', now()->startOfWeek()->toDateString()))->startOfDay();
        $to               = Carbon::parse(Arr::get($this->validatedData, 'to', now()->toDateString()))->endOfDay();
        $manufactureTaskId = Arr::get($this->validatedData, 'manufacture_task_id');
        $underTargetOnly   = (bool) Arr::get($this->validatedData, 'under_target', false);
        $payType           = Arr::get($this->validatedData, 'artisan_pay_type');
        $timeEditedOnly    = (bool) Arr::get($this->validatedData, 'time_edited', false);
        $bandOverriddenOnly = (bool) Arr::get($this->validatedData, 'band_overridden', false);
        $activity          = Arr::get($this->validatedData, 'activity');
        $preparationReason = $activity == ManufactureTaskSessionActivityTypeEnum::PREPARATION->value ? Arr::get($this->validatedData, 'preparation_reason') : null;
        $breakOverrunOnly  = (bool) Arr::get($this->validatedData, 'break_overrun', false);
        $breakTolerance    = ManufactureBreak::overrunToleranceMinutes($production);
        $workAreaId        = Arr::get($this->validatedData, 'work_area_id');
        $artisanWorkAreas  = GetArtisanWorkAreas::run($production);

        $sessions = ManufactureTaskSession::where('manufacture_task_sessions.production_id', $production->id)
            ->whereIn('manufacture_task_sessions.state', [
                ManufactureTaskSessionStateEnum::CLOSED,
                ManufactureTaskSessionStateEnum::VOIDED,
            ])
            ->whereBetween('ended_at', [$from, $to])
            ->when($manufactureTaskId, fn ($query) => $query->where('manufacture_task_id', $manufactureTaskId))
            ->when($underTargetOnly, fn ($query) => $query->where('is_under_target', true))
            ->when($payType, fn ($query) => $query->where('artisan_pay_type', $payType))
            ->when($timeEditedOnly, fn ($query) => $query->whereNotNull('time_edited_at'))
            ->when($bandOverriddenOnly, fn ($query) => $query->whereNotNull('band_override_code'))
            ->when($activity == 'production', fn ($query) => $query->whereNotNull('job_order_item_task_id'))
            ->when($activity && $activity != 'production', fn ($query) => $query->whereNull('job_order_item_task_id')->where('activity_type', $activity))
            ->when($preparationReason == 'none', fn ($query) => $query->whereNull('preparation_reason_id'))
            ->when($preparationReason && $preparationReason != 'none', fn ($query) => $query->where('preparation_reason_id', (int) $preparationReason))
            ->when($workAreaId, fn ($query) => $query->whereIn('employee_id', GetArtisanWorkAreas::make()->employeeIds($production, (int) $workAreaId)))
            ->with(['user', 'employee', 'manufactureTask', 'underTargetReviewer', 'timeEditor', 'bandOverrider', 'jobOrderItemTask.recipeStep', 'jobOrderItemTask.manufactureTask', 'jobOrderItemTask.jobOrderItem.artefact.artefactFamily', 'jobOrderItemTask.jobOrderItem.tasks.manufactureTask', 'jobOrderItemTask.jobOrder', 'jobOrder', 'preparationReason', 'movedInto.manufactureTask', 'movedPreparation'])
            ->orderByDesc('ended_at')
            ->get();

        $payTypeHistory = $this->payTypeHistory($sessions->pluck('employee')->filter()->unique('id'));

        $bandOrder = ['0', '1', '2', '3', 'D', 'DG'];
        $bands     = fn (Collection $sessions): array => $sessions
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->whereNotNull('band_code')
            ->groupBy('band_code')
            ->map(fn (Collection $bandSessions, string|int $band) => [
                'band'   => (string) $band,
                'hours'  => round($bandSessions->sum(fn (ManufactureTaskSession $session) => $session->paidHours()), 2),
                'earned' => $this->canSeePay ? round((float) $bandSessions->sum('pay'), 2) : null,
            ])
            ->sortBy(fn (array $split) => array_search($split['band'], $bandOrder, true) === false ? PHP_INT_MAX : array_search($split['band'], $bandOrder, true))
            ->values()
            ->all();

        $totals = function (Collection $sessions) use ($bands): array {
            $closed = $sessions->where('state', ManufactureTaskSessionStateEnum::CLOSED);

            return [
                'bands'             => $bands($sessions),
                'number_sessions'   => $closed->count(),
                'hours'             => round($closed->sum(fn (ManufactureTaskSession $session) => $session->paidHours()), 2),
                'quantity_made'     => round((float)$closed->sum('quantity_made'), 2),
                'quantity_rejected' => round((float)$closed->sum('quantity_rejected'), 2),
                'earned'            => $this->canSeePay ? round((float)$closed->sum('pay'), 2) : null,
            ];
        };

        $packSizes = ArtefactManufactureTask::packSizes();
        $canCorrect = fn (ManufactureTaskSession $session) => $this->canChangeAt($session->ended_at)
            && $session->state == ManufactureTaskSessionStateEnum::CLOSED
            && !$session->is_combined
            && in_array($session->jobOrderItemTask->jobOrder->state, JobOrderStateEnum::open());
        $canMove    = fn (ManufactureTaskSession $session) => $canCorrect($session)
            && $session->jobOrderItemTask->jobOrderItem->quantity_received <= 0;

        $userId         = $request->user()->id;
        $payrollChanges = ManufacturePayrollAdjustment::where('model_type', 'ManufactureTaskSession')
            ->whereIn('model_id', $sessions->pluck('id'))
            ->with(['production.organisation', 'user', 'changedBy', 'approvedBy'])
            ->orderBy('id')
            ->get()
            ->keyBy('model_id');
        $timeEdit       = fn (ManufactureTaskSession $session) => [
            'locked_for_payroll'       => $session->ended_at->lessThan($this->lockedBefore),
            'payroll_change'           => $payrollChanges->get($session->id)?->toPayrollChange($this->canSeePay, $request->user()),
            'time_edit'                => $session->time_edited_at ? [
                'reason'              => ManufactureTaskSessionTimeEditReasonEnum::labels()[$session->time_edit_reason?->value] ?? null,
                'note'                => $session->time_edit_note,
                'edited_by'           => $session->timeEditor?->contact_name ?: $session->timeEditor?->username,
                'edited_at'           => $session->time_edited_at,
                'original_started_at' => $session->original_started_at,
                'original_ended_at'   => $session->original_ended_at,
            ] : null,
            'left_open_after_shift_at' => $session->left_open_after_shift_at,
            'times_route'              => $this->canChangeAt($session->ended_at)
                && $session->state == ManufactureTaskSessionStateEnum::CLOSED
                && $session->user_id != $userId ? [
                    'name'       => 'grp.models.manufacture-task-session.times',
                    'parameters' => ['manufactureTaskSession' => $session->id],
                ] : null,
        ];

        $measuredBands = ManufacturePayBand::where('production_id', $production->id)
            ->where(fn ($query) => $query->whereNotNull('target_multiplier')->orWhere('code', '0'))
            ->orderByDesc('effective_from')
            ->get();
        $bandTargets   = fn (ManufactureTaskSession $session): array => $session->standard_rate === null
            || $session->state != ManufactureTaskSessionStateEnum::CLOSED
            || $session->artisan_pay_type == ArtisanPayTypeEnum::HOURLY
            || $session->activity_type != ManufactureTaskSessionActivityTypeEnum::PRODUCTION
            ? []
            : $measuredBands
                ->filter(fn (ManufacturePayBand $band) => $band->effective_from->lessThanOrEqualTo($session->ended_at) && (!$band->effective_to || $band->effective_to->greaterThan($session->ended_at)))
                ->unique('code')
                ->sortBy(fn (ManufacturePayBand $band) => (float) ($band->target_multiplier ?? 1))
                ->map(fn (ManufacturePayBand $band) => [
                    'band'           => $band->code,
                    'units_per_hour' => (int) ceil(isset($session->tier_thresholds['thresholds'][$band->code]) ? (float) $session->tier_thresholds['thresholds'][$band->code] : (float) $session->standard_rate * (float) ($band->target_multiplier ?? 1)),
                ])
                ->values()
                ->all();

        $serializeSession = fn (ManufactureTaskSession $session) => $timeEdit($session) + [
            'id'                  => $session->id,
            'state'               => $session->state,
            'task_name'           => $session->stepName(),
            'artefact_code'       => $session->artefactCode(),
            'job_order_reference' => $session->jobOrderItemTask->jobOrder->reference,
            'started_at'          => $session->started_at,
            'ended_at'            => $session->ended_at,
            'break_minutes'       => (int)$session->break_minutes,
            'quantity_made'       => (float)$session->quantity_made,
            'pack_size'           => $packSizes[$session->jobOrderItemTask->artefact_manufacture_task_id] ?? null,
            'unit'                => $session->jobOrderItemTask->unit(),
            'unit_name'           => $session->is_combined ? null : $session->jobOrderItemTask->unitName(),
            'piece_name'          => $session->is_combined ? null : $session->jobOrderItemTask->pieceName(),
            'correct_route'       => $canCorrect($session) ? [
                'name'       => 'grp.models.manufacture-task-session.correct',
                'parameters' => ['manufactureTaskSession' => $session->id],
            ] : null,
            'move_targets_route'  => $canMove($session) ? [
                'name'       => 'grp.json.manufacture_task_session.move_targets',
                'parameters' => ['manufactureTaskSession' => $session->id],
            ] : null,
            'quantity_rejected'   => (float)$session->quantity_rejected,
            'preparation_minutes' => $session->movedPreparation ? (int) round($session->movedPreparation->started_at->diffInSeconds($session->movedPreparation->ended_at) / 60) : null,
            'earned'              => $this->canSeePay ? round((float)$session->pay, 2) : null,
            'is_paid'             => $session->pay !== null,
            'units_per_hour'      => $session->paidHours() > 0 ? round($session->quantity_made / $session->paidHours(), 1) : null,
            'standard_rate'       => $session->standard_rate === null ? null : (float)$session->standard_rate,
            'edited_tiers'        => $session->tier_thresholds,
            'band_targets'        => $bandTargets($session),
            'paid_units_per_hour' => $session->units_per_hour === null ? null : (int) $session->units_per_hour,
            'band_code'           => $session->state == ManufactureTaskSessionStateEnum::CLOSED ? $session->band_code : null,
            'band_override'       => $session->band_override_code !== null ? [
                'calculated_band' => $session->calculated_band_code,
                'band'            => $session->band_override_code,
                'reason'          => ManufactureTaskSessionBandOverrideReasonEnum::labels()[$session->band_override_reason?->value] ?? null,
                'note'            => $session->band_override_note,
                'overridden_by'   => $session->bandOverrider?->contact_name ?: $session->bandOverrider?->username,
                'overridden_at'   => $session->band_overridden_at,
            ] : null,
            'band_route'          => $this->isProductionManager && $this->canChangeAt($session->ended_at) && $session->user_id != $userId && $session->state == ManufactureTaskSessionStateEnum::CLOSED && (OverrideManufactureTaskSessionBand::canBeOverridden($session) || $session->band_override_code !== null) ? [
                'name'       => 'grp.models.manufacture-task-session.band',
                'parameters' => ['manufactureTaskSession' => $session->id],
            ] : null,
            'is_under_target'     => $session->is_under_target && $session->state == ManufactureTaskSessionStateEnum::CLOSED,
            'is_impossible_rate'  => $session->state == ManufactureTaskSessionStateEnum::CLOSED && $session->paidHours() > 0 && CloseManufactureTaskSession::make()->isImpossibleRate($session),
            'is_hourly'           => $session->artisan_pay_type == ArtisanPayTypeEnum::HOURLY,
            'under_target_review' => $session->under_target_reviewed_at ? [
                'reason'      => ManufactureTaskSessionUnderTargetReasonEnum::labels()[$session->under_target_reason?->value] ?? null,
                'note'        => $session->under_target_note,
                'reviewed_by' => $session->underTargetReviewer?->contact_name ?: $session->underTargetReviewer?->username,
                'reviewed_at' => $session->under_target_reviewed_at,
            ] : null,
            'review_route'        => $this->canChangeAt($session->ended_at) && $session->is_under_target && $session->state == ManufactureTaskSessionStateEnum::CLOSED ? [
                'name'       => 'grp.models.manufacture-task-session.under_target_review',
                'parameters' => ['manufactureTaskSession' => $session->id],
            ] : null,
            'void_route'          => $this->canChangeAt($session->ended_at) && $session->state == ManufactureTaskSessionStateEnum::CLOSED ? [
                'name'       => 'grp.models.manufacture-task-session.void',
                'parameters' => ['manufactureTaskSession' => $session->id],
            ] : null,
        ];

        $artisans = $sessions
            ->groupBy('user_id')
            ->map(function (Collection $allUserSessions) use ($totals, $bands, $serializeSession, $timeEdit, $from, $to, $payTypeHistory, $artisanWorkAreas) {
                /** @var ManufactureTaskSession $first */
                $first         = $allUserSessions->first();
                $userSessions  = $allUserSessions->reject(fn (ManufactureTaskSession $session) => $session->isNonProductive());
                $artisanTotals = $totals($userSessions);
                $employee      = $allUserSessions->first(fn (ManufactureTaskSession $session) => $session->employee)?->employee;

                return [
                    'user_id'           => $first->user_id,
                    'worker'            => $first->user->contact_name ?: $first->user->username,
                    'artisan_pay_type'  => $employee?->artisan_pay_type,
                    'pay_type_route'    => $this->production->paysBySpeed() && $this->canEdit && $employee?->organisation_id == $this->organisation->id ? [
                        'name'       => 'grp.org.productions.show.artisans.pay_type.update',
                        'parameters' => ['organisation' => $this->organisation->slug, 'production' => $this->production->slug, 'employee' => $employee->id],
                    ] : null,
                    'pay_type_history'  => $employee ? $payTypeHistory->get($employee->id, []) : [],
                    'work_areas'        => $employee ? $artisanWorkAreas->get($employee->id, []) : [],
                    'work_areas_route'  => $this->canEdit && $employee?->organisation_id == $this->organisation->id ? [
                        'name'       => 'grp.org.productions.show.artisans.work_areas.update',
                        'parameters' => ['organisation' => $this->organisation->slug, 'production' => $this->production->slug, 'employee' => $employee->id],
                    ] : null,
                    'is_guru'           => $this->production->paysBySpeed() && $employee?->guru_since && $employee->guru_since->lessThanOrEqualTo($to) && (!$employee->guru_until || $employee->guru_until->greaterThanOrEqualTo($from->copy()->startOfDay())),
                    'guru_since'        => $employee?->guru_since?->toDateString(),
                    'guru_until'        => $employee?->guru_until?->toDateString(),
                    'guru_route'        => $this->production->paysBySpeed() && ($this->canEdit || $this->canChangeLockedWeek) && $employee?->organisation_id == $this->organisation->id ? [
                        'name'       => 'grp.org.productions.show.artisans.guru.update',
                        'parameters' => ['organisation' => $this->organisation->slug, 'production' => $this->production->slug, 'employee' => $employee->id],
                    ] : null,
                    'is_agency_worker'  => (bool) $employee?->is_agency_worker,
                    'agency_route'      => $this->canEdit && $employee?->organisation_id == $this->organisation->id ? [
                        'name'       => 'grp.org.productions.show.artisans.agency.update',
                        'parameters' => ['organisation' => $this->organisation->slug, 'production' => $this->production->slug, 'employee' => $employee->id],
                    ] : null,
                    'number_sessions'   => $artisanTotals['number_sessions'],
                    'hours_worked'      => $artisanTotals['hours'],
                    'quantity_made'     => $artisanTotals['quantity_made'],
                    'quantity_rejected' => $artisanTotals['quantity_rejected'],
                    'earned'            => $artisanTotals['earned'],
                    'bands'             => $bands($allUserSessions),
                    'non_productive'    => $this->nonProductiveSummary($allUserSessions->filter(fn (ManufactureTaskSession $session) => $session->isNonProductive()), $timeEdit),
                    'under_target_open' => $userSessions->filter(fn (ManufactureTaskSession $session) => $session->is_under_target && $session->state == ManufactureTaskSessionStateEnum::CLOSED && !$session->under_target_reviewed_at)->count(),
                    'jobs'              => $userSessions
                        ->groupBy('jobOrderItemTask.job_order_item_id')
                        ->map(function (Collection $jobSessions, int $jobOrderItemId) use ($serializeSession, $totals) {
                            /** @var ManufactureTaskSession $firstJobSession */
                            $firstJobSession = $jobSessions->first();

                            return [
                                'job_order_item_id'   => $jobOrderItemId,
                                'job_order_reference' => $firstJobSession->jobOrderItemTask->jobOrder->reference,
                                'artefact_code'       => $firstJobSession->jobOrderItemTask->jobOrderItem->artefact->code,
                                'steps'               => $jobSessions
                                    ->groupBy('job_order_item_task_id')
                                    ->map(fn (Collection $stepSessions) => [
                                        'manufacture_task_id' => $stepSessions->first()->manufacture_task_id,
                                        'task_name'           => $stepSessions->first()->stepName(),
                                        'sessions'            => $stepSessions->map($serializeSession)->values(),
                                    ] + $totals($stepSessions))
                                    ->values(),
                            ] + $totals($jobSessions);
                        })
                        ->values(),
                ];
            })
            ->sortByDesc(fn (array $artisan) => [$artisan['quantity_made'], $artisan['non_productive']['hours']])
            ->values();

        return Inertia::render(
            'Org/Production/Artisans',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => __('Performance'),
                'pageHead'    => [
                    'title' => __('Performance'),
                    'icon'  => [
                        'icon'  => ['fal', 'fa-user-hard-hat'],
                        'title' => __('Performance'),
                    ],
                ],
                'period'   => [
                    'from' => $from->toDateString(),
                    'to'   => $to->toDateString(),
                ],
                'manufacture_task_id' => $manufactureTaskId ? (int)$manufactureTaskId : null,
                'under_target'        => $underTargetOnly,
                'time_edited'         => $timeEditedOnly,
                'band_overridden'     => $bandOverriddenOnly,
                'band_override_reasons' => array_map(fn (ManufactureTaskSessionBandOverrideReasonEnum $reason) => [
                    'value' => $reason->value,
                    'label' => ManufactureTaskSessionBandOverrideReasonEnum::labels()[$reason->value],
                ], ManufactureTaskSessionBandOverrideReasonEnum::cases()),
                'override_bands'      => $measuredBands->pluck('code')->when($production->paysDevelopment(), fn (Collection $codes) => $codes->push(OverrideManufactureTaskSessionBand::DEVELOPMENT))->unique()->sortBy(fn (string $code) => array_search($code, $bandOrder, true))->values()->all(),
                'time_edit_reasons'   => array_map(fn (ManufactureTaskSessionTimeEditReasonEnum $reason) => [
                    'value' => $reason->value,
                    'label' => ManufactureTaskSessionTimeEditReasonEnum::labels()[$reason->value],
                ], ManufactureTaskSessionTimeEditReasonEnum::supervisorReasons()),
                'left_open'           => $this->leftOpenSessions($production, $from, $to),
                'daily_hours_warnings' => $this->dailyHoursWarnings($production, $from, $to),
                'payroll_lock'         => $this->payrollLock($production, $from),
                'development_time'     => $this->developmentTime($production, $from, $to, $request->user()),
                'missed_session'       => $this->missedSession($production, $from, $to),
                'payroll_changes'      => $this->payrollChanges($production, $from, $to, $request->user()),
                'artisan_pay_type'    => $payType,
                'artisan_pay_types'   => ArtisanPayTypeEnum::labels(),
                'work_area_id'        => $workAreaId ? (int) $workAreaId : null,
                'work_areas'          => GetArtisanWorkAreas::make()->options($production),
                'pay_type_effective_from' => SetArtisanPayType::effectiveFrom()->toDateString(),
                'currency_code'           => $this->organisation->currency->code,
                'can_see_pay'             => $this->canSeePay,
                'pays_by_speed'           => $production->paysBySpeed(),
                'under_target_reasons' => ManufactureTaskSessionUnderTargetReasonEnum::labels(),
                'non_productive_activities' => array_map(fn (ManufactureTaskSessionActivityTypeEnum $activity) => [
                    'value' => $activity->value,
                    'label' => ManufactureTaskSessionActivityTypeEnum::labels()[$activity->value],
                ], ManufactureTaskSessionActivityTypeEnum::floorActivities()),
                'manufacture_tasks'   => ManufactureTask::withTrashed()
                    ->where('production_id', $production->id)
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'activity'                  => $activity,
                'preparation_reason'        => $preparationReason,
                'preparation_reasons'       => ManufacturePreparationReason::forProduction($production)->map(fn (ManufacturePreparationReason $reason) => [
                    'id'       => $reason->id,
                    'name'     => $reason->name,
                    'is_other' => $reason->is_other,
                ])->all(),
                'retired_preparation_reasons' => ManufacturePreparationReason::onlyTrashed()->where('production_id', $production->id)
                    ->whereIn('id', ManufactureTaskSession::select('preparation_reason_id')->where('production_id', $production->id)->whereNotNull('preparation_reason_id'))
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'preparation_reasons_route' => $this->canEdit ? [
                    'name'       => 'grp.models.production.preparation_reasons.update',
                    'parameters' => ['production' => $production->id],
                ] : null,
                'raw_material_batches'      => SetProductionRawMaterialBatches::canSet($request->user(), $production) ? [
                    'enabled' => $production->recordsRawMaterialBatches(),
                    'route'   => [
                        'name'       => 'grp.models.production.raw_material_batches.update',
                        'parameters' => ['production' => $production->id],
                    ],
                ] : null,
                'activity_totals'           => $activity && $activity != 'production' ? $this->activityTotals($sessions) : null,
                'break_overrun'             => $breakOverrunOnly,
                'break_overrun_tolerance_minutes' => $breakTolerance,
                'break_overrun_tolerance_route'   => $this->canSeePay ? [
                    'name'       => 'grp.org.productions.show.artisans.break_overrun_tolerance',
                    'parameters' => ['organisation' => $this->organisation->slug, 'production' => $production->slug],
                ] : null,
                'short_preparation_minutes' => ManufactureTaskSession::shortPreparationMinutes($production),
                'short_preparation_route'   => $this->canSeePay ? [
                    'name'       => 'grp.org.productions.show.artisans.short_preparation',
                    'parameters' => ['organisation' => $this->organisation->slug, 'production' => $production->slug],
                ] : null,
                'breaks'                    => $this->breakDays($production, $from, $to, $breakTolerance, $breakOverrunOnly),
                'break_issues'              => $this->breakIssues($production, $breakTolerance, $request->user()->id),
                'artisans' => $artisans,
                'product_costs' => $this->canSeePay ? $this->productCosts($sessions) : [],
            ]
        );
    }

    /**
     * Labour cost per piece for each product and step across all artisans, with each artisan's own cost to compare them.
     *
     * @param Collection<int, ManufactureTaskSession> $sessions
     */
    private function productCosts(Collection $sessions): array
    {
        $costs = fn (Collection $sessions): array => [
            'quantity_made' => round((float) $sessions->sum('quantity_made'), 2),
            'hours'         => round($sessions->sum(fn (ManufactureTaskSession $session) => $session->paidHours()), 2),
            'earned'        => round((float) $sessions->sum('pay'), 2),
        ];

        return $sessions
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->reject(fn (ManufactureTaskSession $session) => $session->isNonProductive() || $session->pay === null)
            ->groupBy(fn (ManufactureTaskSession $session) => $session->artefactCode().'|'.$session->stepName())
            ->map(function (Collection $productSessions) use ($costs) {
                /** @var ManufactureTaskSession $first */
                $first = $productSessions->first();

                return [
                    'artefact_code' => $first->artefactCode(),
                    'task_name'     => $first->stepName(),
                    'unit'          => $first->jobOrderItemTask->unit(),
                    'pack_size'     => ArtefactManufactureTask::packSizes()[$first->jobOrderItemTask->artefact_manufacture_task_id] ?? null,
                    'unit_name'     => $first->is_combined ? null : $first->jobOrderItemTask->unitName(),
                    'piece_name'    => $first->is_combined ? null : $first->jobOrderItemTask->pieceName(),
                    'artisans'      => $productSessions
                        ->groupBy('user_id')
                        ->map(fn (Collection $artisanSessions) => [
                            'user_id' => $artisanSessions->first()->user_id,
                            'worker'  => $artisanSessions->first()->user->contact_name ?: $artisanSessions->first()->user->username,
                        ] + $costs($artisanSessions))
                        ->sortBy(fn (array $artisan) => $artisan['quantity_made'] > 0 ? $artisan['earned'] / $artisan['quantity_made'] : PHP_INT_MAX)
                        ->values()
                        ->all(),
                ] + $costs($productSessions);
            })
            ->filter(fn (array $product) => $product['quantity_made'] > 0)
            ->sortBy(['artefact_code', 'task_name'])
            ->values()
            ->all();
    }

    /**
     * Preparation and cleaning are kept out of units, targets and earnings: hours per activity by day, week and job order.
     *
     * @param Collection<int, ManufactureTaskSession> $sessions
     */
    private function nonProductiveSummary(Collection $sessions, callable $timeEdit): array
    {
        $closed = $sessions->where('state', ManufactureTaskSessionStateEnum::CLOSED);

        $hoursByActivity = function (Collection $sessions): array {
            $hours = [];
            foreach (ManufactureTaskSessionActivityTypeEnum::floorActivities() as $activity) {
                $hours[$activity->value] = round($sessions->where('activity_type', $activity)->sum(fn (ManufactureTaskSession $session) => $session->paidHours()), 2);
            }

            return $hours;
        };

        $groupedHours = fn (callable $key, callable $label) => $closed
            ->groupBy($key)
            ->sortKeys()
            ->map(fn (Collection $group, string $groupKey) => ['key' => $groupKey, 'label' => $label($group->first(), $groupKey), 'hours' => $hoursByActivity($group)])
            ->values();

        return [
            'hours'      => round($closed->sum(fn (ManufactureTaskSession $session) => $session->paidHours()), 2),
            'pay'        => !$this->canSeePay || $closed->whereNotNull('pay')->isEmpty() ? null : round((float) $closed->sum('pay'), 2),
            'activities' => $hoursByActivity($closed),
            'days'       => $groupedHours(fn (ManufactureTaskSession $session) => $session->ended_at->toDateString(), fn ($session, string $date) => $date),
            'weeks'      => $groupedHours(fn (ManufactureTaskSession $session) => $session->ended_at->copy()->startOfWeek()->toDateString(), fn ($session, string $date) => $date),
            'job_orders' => $groupedHours(fn (ManufactureTaskSession $session) => (string) ($session->job_order_id ?? ''), fn (ManufactureTaskSession $session) => $session->jobOrder?->reference),
            'sessions'   => $sessions->map(fn (ManufactureTaskSession $session) => $timeEdit($session) + [
                'id'                  => $session->id,
                'state'               => $session->state,
                'activity'            => $session->activityLabel(),
                'reason'              => $session->activity_type == ManufactureTaskSessionActivityTypeEnum::PREPARATION ? ($session->preparationReason?->name ?? __('No reason recorded')) : null,
                'reason_note'         => $session->preparation_reason_note ? ($session->preparation_reason_note_en ?? $session->preparation_reason_note) : null,
                'reason_note_original' => $session->preparation_reason_note && $session->preparation_reason_note_en && $session->preparation_reason_note_en !== $session->preparation_reason_note ? $session->preparation_reason_note : null,
                'job_order_reference' => $session->jobOrder?->reference,
                'started_at'          => $session->started_at,
                'ended_at'            => $session->ended_at,
                'break_minutes'       => (int) $session->break_minutes,
                'pay'                 => !$this->canSeePay || $session->pay === null ? null : (float) $session->pay,
                'band_code'           => $session->state == ManufactureTaskSessionStateEnum::CLOSED ? $session->band_code : null,
                'moved_into'          => $session->movedInto?->stepName(),
                'undo_move_route'     => $session->movedInto && $this->canChangeAt($session->started_at) ? [
                    'name'       => 'grp.models.manufacture-task-session.undo_preparation_move',
                    'parameters' => ['manufactureTaskSession' => $session->id],
                ] : null,
                'void_route'          => $this->canChangeAt($session->ended_at) && $session->state == ManufactureTaskSessionStateEnum::CLOSED ? [
                    'name'       => 'grp.models.manufacture-task-session.void',
                    'parameters' => ['manufactureTaskSession' => $session->id],
                ] : null,
            ])->values(),
        ];
    }

    /**
     * Time and sessions of the chosen activity for the period, per artisan and, for Preparation, per reason:
     * "Other" is split by the English text typed, and sessions from before reasons were asked count as "No reason recorded".
     *
     * @param Collection<int, ManufactureTaskSession> $sessions
     */
    private function activityTotals(Collection $sessions): array
    {
        $closed = $sessions->where('state', ManufactureTaskSessionStateEnum::CLOSED);
        $totals = fn (Collection $group) => [
            'hours'           => round($group->sum(fn (ManufactureTaskSession $session) => $session->paidHours()), 2),
            'number_sessions' => $group->count(),
        ];

        $reasonNote = fn (ManufactureTaskSession $session) => trim($session->preparation_reason_note_en ?? $session->preparation_reason_note ?? '');

        return [
            'total'    => $totals($closed),
            'reasons'  => $closed->where('activity_type', ManufactureTaskSessionActivityTypeEnum::PREPARATION)
                ->groupBy(fn (ManufactureTaskSession $session) => (string) ($session->preparation_reason_id ?? 'none'))
                ->map(fn (Collection $group, string $key) => [
                    'key'   => $key,
                    'label' => $group->first()->preparationReason?->name ?? __('No reason recorded'),
                    'notes' => $group->first()->preparationReason?->is_other ? $group
                        ->groupBy(fn (ManufactureTaskSession $session) => mb_strtolower($reasonNote($session)))
                        ->map(fn (Collection $noteGroup) => ['label' => $reasonNote($noteGroup->first())] + $totals($noteGroup))
                        ->sortByDesc('hours')
                        ->values()
                        ->all() : [],
                ] + $totals($group))
                ->sortByDesc('hours')
                ->values()
                ->all(),
            'artisans' => $closed->groupBy('user_id')
                ->map(fn (Collection $group) => ['worker' => $group->first()->user->contact_name ?: $group->first()->user->username] + $totals($group))
                ->sortByDesc('hours')
                ->values()
                ->all(),
        ];
    }

    /**
     * Breaks taken on the tablet, per artisan and day: how many, the minutes planned, taken and over the plan.
     * With the overrun filter only the breaks that ran over by more than the tolerance are counted.
     */
    private function breakDays(Production $production, Carbon $from, Carbon $to, int $tolerance, bool $overrunOnly): array
    {
        return ManufactureBreak::where('production_id', $production->id)
            ->whereNotNull('planned_minutes')
            ->whereBetween('started_at', [$from, $to])
            ->with('user')
            ->orderBy('started_at')
            ->get()
            ->filter(fn (ManufactureBreak $break) => !$overrunOnly || $break->isOverrun($tolerance))
            ->groupBy(fn (ManufactureBreak $break) => $break->user_id.'|'.$break->started_at->toDateString())
            ->map(fn (Collection $breaks) => [
                'user_id'         => $breaks->first()->user_id,
                'worker'          => $breaks->first()->user->contact_name ?: $breaks->first()->user->username,
                'date'            => $breaks->first()->started_at->toDateString(),
                'number_breaks'   => $breaks->count(),
                'times'           => $breaks->map(fn (ManufactureBreak $break) => [
                    'id'              => $break->id,
                    'started_at'      => $break->started_at,
                    'ended_at'        => $break->ended_at,
                    'planned_minutes' => $break->planned_minutes,
                    'actual_minutes'  => $break->actualMinutes(),
                    'overrun_minutes' => $break->overrunMinutes(),
                    'is_overrun'      => $break->isOverrun($tolerance),
                ])->values()->all(),
                'planned_minutes' => $breaks->sum('planned_minutes'),
                'actual_minutes'  => $breaks->sum(fn (ManufactureBreak $break) => $break->actualMinutes()),
                'overrun_minutes' => $breaks->sum(fn (ManufactureBreak $break) => $break->overrunMinutes()),
                'number_overrun'  => $breaks->filter(fn (ManufactureBreak $break) => $break->isOverrun($tolerance))->count(),
                'is_open'         => $breaks->contains(fn (ManufactureBreak $break) => $break->ended_at === null),
            ])
            ->sortBy([['date', 'desc'], ['worker', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Breaks running over right now, and breaks left open after the shift that a supervisor has not set the end of yet.
     */
    /**
     * Development work kept on paper is added for an artisan of the period by whoever may change its times, and the
     * Production Manager switches Development on the tablet on and off per artisan (HELP-4648).
     *
     * @return array{route: array{name: string, parameters: array<string, int>}, artisans: array<int, array<string, mixed>>, history: array<int, array<string, mixed>>}|null
     */
    private function developmentTime(Production $production, Carbon $from, Carbon $to, User $user): ?array
    {
        if (!($this->canEdit || $this->canChangeLockedWeek) || !$production->paysDevelopment()) {
            return null;
        }

        $canSwitch = $user->authTo('org-supervisor.'.$production->organisation_id);
        $artisans  = Employee::whereIn('id', HydrateManufactureArtisanDays::rosterEmployeeIds($production, $from, $to))
            ->with($canSwitch ? ['organisation.timezone', 'audits' => fn ($query) => $query->where('event', 'updated')->whereRaw("(jsonb_exists(new_values, 'development_on_tablet') or jsonb_exists(new_values, 'development_on_tablet_until'))")->with('user')] : ['organisation.timezone'])
            ->orderBy('contact_name')
            ->get();

        return [
            'route'    => [
                'name'       => 'grp.models.production.development_time.store',
                'parameters' => ['production' => $production->id],
            ],
            'artisans' => $artisans->map(fn (Employee $employee) => [
                'id'           => $employee->id,
                'name'         => $employee->contact_name,
                'on_tablet'    => $employee->canStartDevelopment(),
                'until'        => $employee->canStartDevelopment() ? $employee->development_on_tablet_until?->toDateString() : null,
                'switch_route' => $canSwitch ? [
                    'name'       => 'grp.models.production.artisan.development_on_tablet.update',
                    'parameters' => ['production' => $production->id, 'employee' => $employee->id],
                ] : null,
            ])->all(),
            'history'  => !$canSwitch ? [] : $artisans
                ->flatMap(fn (Employee $employee) => $employee->audits->map(fn ($audit) => [
                    'id'         => $audit->id,
                    'artisan'    => $employee->contact_name,
                    'changed_at' => $audit->created_at->toIso8601String(),
                    'by'         => $audit->user?->contact_name ?: $audit->user?->username,
                    'on'         => array_key_exists('development_on_tablet', $audit->new_values) ? (bool) $audit->new_values['development_on_tablet'] : true,
                    'until'      => ($until = $audit->new_values['development_on_tablet_until'] ?? null) ? substr((string) $until, 0, 10) : null,
                ]))
                ->sortByDesc('id')
                ->values()
                ->all(),
        ];
    }

    /**
     * Work done on a job step but not recorded on the tablet, added by a supervisor (INI-738).
     */
    private function missedSession(Production $production, Carbon $from, Carbon $to): ?array
    {
        if (!($this->canEdit || $this->canChangeLockedWeek)) {
            return null;
        }

        return [
            'route'       => [
                'name'       => 'grp.models.production.missed_session.store',
                'parameters' => ['production' => $production->id],
            ],
            'steps_route' => [
                'name'       => 'grp.json.production.missed_session_steps',
                'parameters' => ['production' => $production->id],
            ],
            'artisans'    => Employee::whereIn('id', HydrateManufactureArtisanDays::rosterEmployeeIds($production, $from, $to))
                ->orderBy('contact_name')
                ->get(['id', 'contact_name'])
                ->map(fn (Employee $employee) => ['id' => $employee->id, 'name' => $employee->contact_name])
                ->all(),
        ];
    }

    /**
     * Supervisors change the open pay weeks; a week locked for payroll only the accountant and the production manager.
     */
    private function canChangeAt(Carbon $moment): bool
    {
        return $moment->lessThan($this->lockedBefore) ? $this->canChangeLockedWeek : $this->canEdit;
    }

    /**
     * @return array{locked_before: string, period_locked: bool, can_change: bool, reminder: string|null}
     */
    private function payrollLock(Production $production, Carbon $from): array
    {
        $timezone = ManufacturePayrollAdjustment::timezone($production);
        $reminder = null;

        if ($this->canEdit && now()->setTimezone($timezone)->isMonday()) {
            $weekStart = Carbon::parse(now()->setTimezone($timezone)->subWeek()->startOfWeek(Carbon::MONDAY)->toDateString());
            $weekEnd   = $weekStart->copy()->addDays(6);
            HydrateManufactureArtisanDays::run($production, $weekStart, $weekEnd);

            $openDays = ManufactureArtisanDay::where('production_id', $production->id)
                ->whereBetween('date', [$weekStart->toDateString(), $weekEnd->toDateString()])
                ->where('is_warning_open', true)
                ->count();
            $leftOpen = ManufactureTaskSession::where('production_id', $production->id)
                ->whereIn('state', [ManufactureTaskSessionStateEnum::OPEN, ManufactureTaskSessionStateEnum::CLOSED])
                ->whereNotNull('job_order_item_task_id')
                ->whereNotNull('left_open_after_shift_at')
                ->whereNull('shift_end_resolved_at')
                ->whereNull('shift_end_acknowledged_at')
                ->where('started_at', '<', $this->lockedBefore->copy()->addWeek())
                ->count();

            $reminder = __('Last week locks at midnight tonight – :count still need dealing with', [
                'count' => trans_choice(':count day|:count days', $openDays, ['count' => $openDays]).($leftOpen ? ', '.trans_choice(':count job left running|:count jobs left running', $leftOpen, ['count' => $leftOpen]) : ''),
            ]);
        }

        return [
            'locked_before' => $this->lockedBefore->toDateString(),
            'period_locked' => $from->lessThan($this->lockedBefore),
            'can_change'    => $this->canChangeLockedWeek,
            'reminder'      => $reminder,
        ];
    }

    /**
     * Changes made to locked pay weeks shown in the period, those the accountant has not approved first.
     */
    private function payrollChanges(Production $production, Carbon $from, Carbon $to, User $viewer): array
    {
        return ManufacturePayrollAdjustment::where('production_id', $production->id)
            ->whereBetween('pay_week', [$from->copy()->startOfWeek(Carbon::MONDAY)->toDateString(), $to->toDateString()])
            ->with(['production.organisation', 'user', 'changedBy', 'approvedBy'])
            ->orderByRaw('needs_approval and approved_at is null desc')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ManufacturePayrollAdjustment $adjustment) => $adjustment->toPayrollChange($this->canSeePay, $viewer))
            ->all();
    }

    private function breakIssues(Production $production, int $tolerance, int $viewerId): array
    {
        return ManufactureBreak::where('production_id', $production->id)
            ->whereNotNull('planned_minutes')
            ->whereNull('corrected_at')
            ->where('started_at', '>=', now()->subDays(ManufactureBreak::ISSUES_LOOKBACK_DAYS))
            ->where(fn ($query) => $query->whereNotNull('left_open_after_shift_at')->orWhereNull('ended_at'))
            ->with('user')
            ->orderBy('started_at')
            ->get()
            ->filter(fn (ManufactureBreak $break) => $break->left_open_after_shift_at || $break->isOverrun($tolerance))
            ->map(fn (ManufactureBreak $break) => [
                'id'                       => $break->id,
                'worker'                   => $break->user->contact_name ?: $break->user->username,
                'started_at'               => $break->started_at,
                'ended_at'                 => $break->ended_at,
                'planned_minutes'          => $break->planned_minutes,
                'actual_minutes'           => $break->actualMinutes(),
                'overrun_minutes'          => $break->overrunMinutes(),
                'left_open_after_shift_at' => $break->left_open_after_shift_at,
                'locked_for_payroll'       => $break->started_at->lessThan($this->lockedBefore),
                'correct_route'            => $break->left_open_after_shift_at
                    && $this->canChangeAt($break->started_at)
                    && $break->user_id != $viewerId ? [
                        'name'       => 'grp.models.manufacture-break.correct_end',
                        'parameters' => ['manufactureBreak' => $break->id],
                    ] : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Production sessions paused or still running when the operator's shift ended in the period, flagged by production:stop_sessions_after_shift,
     * until the operator says they finished before the end of the shift, carries on after a clock-out over it, a supervisor sets the times
     * or marks it as seen. Shifts in a week locked for payroll only show to those who can still change that week.
     */
    private function leftOpenSessions(Production $production, Carbon $from, Carbon $to): array
    {
        return ManufactureTaskSession::where('production_id', $production->id)
            ->whereIn('state', [ManufactureTaskSessionStateEnum::OPEN, ManufactureTaskSessionStateEnum::CLOSED])
            ->whereNotNull('job_order_item_task_id')
            ->whereBetween('left_open_after_shift_at', [$from, $to])
            ->whereNull('shift_end_resolved_at')
            ->whereNull('shift_end_acknowledged_at')
            ->when(!$this->canChangeLockedWeek, fn ($query) => $query->where('left_open_after_shift_at', '>=', $this->lockedBefore))
            ->with(['user', 'manufactureTask', 'jobOrder', 'jobOrderItemTask.jobOrder'])
            ->orderBy('started_at')
            ->get()
            ->map(function (ManufactureTaskSession $session) {
                $pause = $session->shiftEndPause();

                return [
                    'id'                       => $session->id,
                    'worker'                   => $session->user->contact_name ?: $session->user->username,
                    'task_name'                => $session->stepName() ?? $session->activityLabel(),
                    'job_order_reference'      => $session->jobOrder?->reference ?? $session->jobOrderItemTask?->jobOrder?->reference,
                    'started_at'               => $session->started_at,
                    'left_open_after_shift_at' => $session->left_open_after_shift_at,
                    'paused_at'                => $pause?->started_at,
                    'ended_at'                 => $session->ended_at,
                    'acknowledge_route'        => $this->canEdit || $this->canChangeLockedWeek ? [
                        'name'       => 'grp.models.manufacture-task-session.acknowledge_shift_end',
                        'parameters' => ['manufactureTaskSession' => $session->id],
                    ] : null,
                    'status'                   => match (true) {
                        $session->state == ManufactureTaskSessionStateEnum::CLOSED => 'closed',
                        $pause && !$pause->ended_at => 'paused',
                        default => 'running',
                    },
                ];
            })
            ->all();
    }

    /**
     * @return array{count: int, route: array{name: string, parameters: array<string, mixed>}}
     */
    private function dailyHoursWarnings(Production $production, Carbon $from, Carbon $to): array
    {
        HydrateManufactureArtisanDays::run($production, $from, $to);

        return [
            'count' => ManufactureArtisanDay::where('production_id', $production->id)
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->where('is_warning_open', true)
                ->count(),
            'route' => [
                'name'       => 'grp.org.productions.show.artisans.daily_hours',
                'parameters' => [
                    'organisation' => $production->organisation->slug,
                    'production'   => $production->slug,
                    'from'         => $from->toDateString(),
                    'to'           => $to->toDateString(),
                    'open_only'    => 1,
                ],
            ],
        ];
    }

    public function getBreadcrumbs(array $routeParameters, $suffix = null): array
    {
        $routeParameters = Arr::only($routeParameters, ['organisation', 'production']);

        return array_merge(
            (new ShowArtisansDashboard())->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.productions.show.artisans.index',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Performance'),
                    ],
                    'suffix' => $suffix,
                ],
            ]
        );
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, array<int, array{changed_at: string, by: string|null, from: string|null, to: string|null, effective_from: string}>>
     */
    private function payTypeHistory(Collection $employees): Collection
    {
        $labels = ArtisanPayTypeEnum::labels();

        return $employees->isEmpty() ? collect() : Employee::query()->whereIn('id', $employees->pluck('id'))
            ->with(['audits' => fn ($query) => $query->where('event', 'updated')->whereNotNull('new_values->artisan_pay_type')->with('user')->latest('id')])
            ->get()
            ->mapWithKeys(fn (Employee $employee) => [
                $employee->id => $employee->audits->map(fn ($audit) => [
                    'changed_at'     => $audit->created_at->toIso8601String(),
                    'by'             => $audit->user?->contact_name ?: $audit->user?->username,
                    'from'           => $labels[$audit->old_values['artisan_pay_type'] ?? ''] ?? null,
                    'to'             => $labels[$audit->new_values['artisan_pay_type']] ?? null,
                    'effective_from' => SetArtisanPayType::effectiveFrom($audit->created_at)->toDateString(),
                ])->values()->all(),
            ]);
    }
}
