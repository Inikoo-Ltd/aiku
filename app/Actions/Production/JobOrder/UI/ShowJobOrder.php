<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 09 Aug 2026 10:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\JobOrder\UI;

use App\Actions\Production\Artefact\GetFirstTimeRecipeSteps;
use App\Models\Production\ArtefactManufactureTask;
use App\Actions\Production\Artisan\GetArtisanDepartments;
use App\Actions\Production\Artisan\GetStepArtisanSuggestions;
use App\Actions\Production\JobOrder\CancelJobOrder;
use App\Actions\Production\JobOrder\HoldJobOrder;
use App\Actions\Production\JobOrderItem\GetOpenJobOrderItemsOffBatch;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Models\HumanResources\Employee;
use App\Actions\OrgAction;
use App\Actions\Production\Production\UI\ShowArtisansDashboard;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Models\Inventory\OrgStock;
use App\Models\Production\Artefact;
use App\Models\Production\JobOrder;
use App\Actions\Production\JobOrderItem\DeleteJobOrderItem;
use App\Actions\Production\JobOrderItem\GetJobOrderItemMissingMixes;
use App\Models\Production\JobOrderItem;
use Illuminate\Support\Arr;
use App\Actions\Production\JobOrder\BatchedUnitsForDemand;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\JobOrderItemTaskAllotment;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\ManufactureTaskSessionShare;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Actions\Production\JobOrderItemTask\ShareMixPool;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use App\Actions\SysAdmin\User\GetUserCurrentEmployee;
use Lorisleiva\Actions\ActionRequest;

class ShowJobOrder extends OrgAction
{
    private bool $canHold = false;
    private bool $canSeePay = false;

    public function authorize(ActionRequest $request): bool
    {
        $jobOrder      = $request->route('jobOrder');
        $isOwnJobOrder = $jobOrder instanceof JobOrder && $jobOrder->employee_id
            && $jobOrder->employee_id == GetUserCurrentEmployee::run($request->user(), $this->organisation->id)?->id;

        $this->canSeePay = ShowArtisansDashboard::canSeeArtisanEarnings($request->user(), $this->production);

        $this->canHold = $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
        ]);

        $isTrialRunOfDevelopmentTeam = $jobOrder instanceof JobOrder && $jobOrder->isTrialRun()
            && $request->user()->authTo("productions_rd.{$this->production->id}.edit");

        $this->canEdit = $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
        ]) || ($isTrialRunOfDevelopmentTeam && !$jobOrder->isAwaitingRelease()) || ($isOwnJobOrder && $request->user()->authTo("productions_operations.{$this->production->id}.prepare"));

        return $isTrialRunOfDevelopmentTeam || $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            'productions-view.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.view",
        ]);
    }

    public function asController(Organisation $organisation, Production $production, JobOrder $jobOrder, ActionRequest $request): JobOrder
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($jobOrder);
    }

    public function handle(JobOrder $jobOrder): JobOrder
    {
        return $jobOrder;
    }

    public function htmlResponse(JobOrder $jobOrder, ActionRequest $request): Response
    {
        $warehouse = $this->organisation->warehouses()->first();

        $isOpen          = in_array($jobOrder->state, JobOrderStateEnum::open());
        $currencySymbol  = $this->organisation->currency->symbol;
        $allItems        = $jobOrder->jobOrderItems()
            ->with(['artefact.orgStock', 'artefact.artefactFamily', 'artefact.manufactureTasks', 'tasks.recipeStep', 'tasks.manufactureTask.artisans', 'tasks.sessions.user', 'tasks.sessionShares.session.user', 'employee', 'tasks.employee', 'tasks.allotments.employee'])
            ->orderBy('id')
            ->get();
        $allItems->each(function (JobOrderItem $item) use ($jobOrder) {
            $item->setRelation('jobOrder', $jobOrder);
            $item->tasks->each(fn (JobOrderItemTask $task) => $task->setRelation('jobOrderItem', $item)->setRelation('jobOrder', $jobOrder));
        });
        $subJobsByLine   = $allItems->groupBy(fn (JobOrderItem $item) => $item->split_from_id ?? $item->id);
        $mixPoolKeys     = $allItems->whereNull('split_from_id')->flatMap(fn (JobOrderItem $item) => $item->tasks)
            ->filter(fn (JobOrderItemTask $task) => $task->mixBatchKg())
            ->mapWithKeys(fn (JobOrderItemTask $task) => [$task->id => ShareMixPool::poolKey($task)])
            ->filter();
        $mixPoolLines    = ShareMixPool::make()->tasksNeedingByPool($this->production->id, $mixPoolKeys->unique()->values()->all());

        $suggestions     = $this->canHold && $isOpen
            ? GetStepArtisanSuggestions::run($this->production, $allItems->flatMap(fn (JobOrderItem $item) => $item->tasks))
            : [];

        $stockPartIds   = $allItems->flatMap(fn (JobOrderItem $item) => array_keys(JobOrderItem::repackSources($item->data)))->unique()->values();
        $stockPartCodes = $stockPartIds->isEmpty() ? collect() : OrgStock::withTrashed()->whereIn('id', $stockPartIds)->pluck('code', 'id');

        $firstTimeSteps       = $isOpen ? GetFirstTimeRecipeSteps::run($allItems->pluck('artefact_id')) : collect();
        $canSwitchProduct     = request()->user()->authTo(['org-supervisor.'.$this->organisation->id, "productions_rd.{$this->production->id}.edit"]);
        $canSwitchSteps       = request()->user()->authTo('org-supervisor.'.$this->organisation->id);

        $items = $allItems->whereNull('split_from_id')
            ->map(function (JobOrderItem $item) use ($jobOrder, $subJobsByLine, $isOpen, $currencySymbol, $mixPoolKeys, $mixPoolLines, $suggestions, $stockPartCodes, $firstTimeSteps, $canSwitchProduct, $canSwitchSteps) {
                $subJobs  = $subJobsByLine->get($item->id);
                $isSplit  = $subJobs->count() > 1 || $item->employee_id;
                $received = $subJobs->sum('quantity_received') > 0;

                return [
                    'id'                 => $item->id,
                    'artefact_id'        => $item->artefact_id,
                    'artefact_code'      => $item->artefact->code,
                    'artefact_name'      => $item->displayName(),
                    'quantity'           => (int)$subJobs->sum('quantity'),
                    'demand_skos'        => data_get($item->data, 'demand_skos'),
                    'packed_in'          => $item->artefact->packedIn(),
                    'carry_over'         => JobOrderItem::carryOver($subJobs),
                    'stock_parts'        => collect(JobOrderItem::repackSources($item->data))
                        ->map(fn (float $quantity, int $orgStockId) => ['code' => $stockPartCodes->get($orgStockId), 'quantity' => $quantity])
                        ->values()->all(),
                    'suggested_quantity' => !$isSplit && !Arr::hasAny($item->data ?? [], ['steps', 'repack_from', 'repack_sources']) && $item->artefact->recommended_batch_size && $item->quantity % $item->artefact->recommended_batch_size
                        ? GetOpenJobOrderItemsOffBatch::make()->getSuggestedQuantity($item)
                        : null,
                    'whole_mixes'        => $this->canEdit && $isOpen && !$isSplit && !$received && !data_get($item->data, 'carried_to')
                        ? $this->wholeMixes($item, $mixPoolKeys, $mixPoolLines)
                        : null,
                    'update_route'       => $this->canEdit && $isOpen && !$isSplit && !$received ? [
                        'name'       => 'grp.models.job-order-item.update',
                        'parameters' => ['jobOrderItem' => $item->id],
                    ] : null,
                    'split_route'        => $this->canEdit && $isOpen && !$received ? [
                        'name'       => 'grp.models.job-order-item.split',
                        'parameters' => ['jobOrderItem' => $item->id],
                    ] : null,
                    'delete_route'       => $this->canHold && !DeleteJobOrderItem::refusal($item, $subJobs) ? [
                        'name'       => 'grp.models.job-order-item.delete',
                        'parameters' => ['jobOrderItem' => $item->id],
                    ] : null,
                    'first_time_made'    => $this->firstTimeMade($item, $firstTimeSteps->get($item->artefact_id, collect()), $canSwitchProduct, $canSwitchSteps),
                    'loose_pieces'       => $subJobs->sum(fn (JobOrderItem $subJob) => $subJob->loosePieces()),
                    'produced_quantity'  => (float)$subJobs->sum(fn (JobOrderItem $subJob) => $subJob->finalTask()?->quantity_made ?? 0),
                    'waiting_for'        => GetJobOrderItemMissingMixes::run($item),
                    'tasks'              => $this->lineTasks($subJobs, $jobOrder, $this->canEdit, $suggestions, $mixPoolKeys, $mixPoolLines),
                    'sub_jobs'           => $isSplit ? $subJobs->values()->map(fn (JobOrderItem $subJob, int $index) => $this->subJob($jobOrder, $subJob, $index, $currencySymbol))->all() : [],
                ];
            })
            ->values();

        $artefactOptions = Artefact::where('production_id', $this->production->id)
            ->whereIn('state', $jobOrder->isTrialRun() ? [ArtefactStateEnum::IN_PROCESS] : ArtefactStateEnum::launched())
            ->withCount('manufactureTasks')
            ->orderBy('code')
            ->get()
            ->map(fn (Artefact $artefact) => [
                'id'         => $artefact->id,
                'code'       => $artefact->code,
                'name'       => $artefact->name,
                'has_recipe' => $artefact->manufacture_tasks_count > 0,
                'recommended_batch_size' => $artefact->recommended_batch_size,
            ])->values();

        return Inertia::render(
            'Org/Production/JobOrder',
            [
                'breadcrumbs' => $this->getBreadcrumbs($jobOrder, $request->route()->originalParameters()),
                'title'       => __('Job order').' '.$jobOrder->reference,
                'pageHead'    => [
                    'model' => __('Job order'),
                    'title' => $jobOrder->reference,
                    'icon'  => [
                        'icon'  => ['fal', 'fa-sort-shapes-down'],
                        'title' => __('Job order'),
                    ],
                ],
                'job_order'   => [
                    'id'          => $jobOrder->id,
                    'reference'   => $jobOrder->reference,
                    'state'       => $jobOrder->state,
                    'state_label' => JobOrderStateEnum::labels()[$jobOrder->state->value] ?? $jobOrder->state->value,
                    'date'        => $jobOrder->date,
                    'created_at'  => $jobOrder->created_at,
                    'public_notes' => $jobOrder->public_notes,
                    'employee_id'  => $jobOrder->employee_id,
                    'artisan'      => $jobOrder->employee?->contact_name,
                    'proposed_artisan' => $this->proposedArtisan($jobOrder),
                    'overproductions' => $jobOrder->data['overproductions'] ?? [],
                    'corrections'     => $jobOrder->data['corrections'] ?? [],
                    'non_productive'  => $this->nonProductive($jobOrder, $currencySymbol),
                    'raw_material_batches' => $this->rawMaterialBatches($jobOrder),
                    'hold'            => $this->holdWithLabel($jobOrder->data['hold'] ?? null),
                    'holds'           => array_map(fn (array $hold) => $this->holdWithLabel($hold), $jobOrder->data['holds'] ?? []),
                    'cancellation'    => $this->cancellationWithLabel($jobOrder->data['cancellation'] ?? null),
                    'line_returns'    => array_map(fn (array $lineReturn) => array_merge($lineReturn, ['kind_label' => DeleteJobOrderItem::kindLabels()[$lineReturn['kind']] ?? null]), $jobOrder->data['line_returns'] ?? []),
                ],
                'can_see_pay'       => $this->canSeePay,
                'hold_route'        => $this->canHold && ($isOpen || isset($jobOrder->data['hold'])) ? [
                    'name'       => 'grp.models.job-order.hold',
                    'parameters' => ['jobOrder' => $jobOrder->id],
                ] : null,
                'cancel_route'      => $this->canHold && $isOpen && !isset($jobOrder->data['cancellation']) ? [
                    'name'       => 'grp.models.job-order.cancel',
                    'parameters' => ['jobOrder' => $jobOrder->id],
                ] : null,
                'cancel_kind_options' => collect(CancelJobOrder::kindLabels())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
                'line_return_kind_options' => collect(DeleteJobOrderItem::kindLabels())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
                'hold_kind_options' => collect(HoldJobOrder::kindLabels())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
                'artisan_options' => $this->canEdit ? GetArtisanDepartments::make()->departmentFirst(
                    $this->production,
                    Employee::where('organisation_id', $this->organisation->id)
                        ->where('state', EmployeeStateEnum::WORKING)
                        ->orderBy('contact_name')
                        ->get(['id', 'contact_name'])
                        ->map(fn (Employee $employee) => ['id' => $employee->id, 'name' => $employee->contact_name])
                        ->all(),
                    $allItems->pluck('artefact.artefact_department_id')->unique()->all()
                ) : [],
                'update_route' => $this->canEdit ? [
                    'name'       => 'grp.models.job-order.update',
                    'parameters' => ['jobOrder' => $jobOrder->id],
                ] : null,
                'items'            => $items,
                'pdf_route'        => [
                    'name'       => 'grp.org.productions.show.operations.job-orders.pdf',
                    'parameters' => $request->route()->originalParameters(),
                ],
                'packing_slips_route' => $allItems->contains(fn (JobOrderItem $item) => Arr::has($item->data, 'fill')) ? [
                    'name'       => 'grp.org.productions.show.operations.job-orders.packing_slips',
                    'parameters' => $request->route()->originalParameters(),
                ] : null,
                'artefact_options' => $this->canEdit ? $artefactOptions : [],
                'add_item_route'   => $this->canEdit ? [
                    'name'       => 'grp.models.job-order.item.store',
                    'parameters' => ['jobOrder' => $jobOrder->id],
                ] : null,
                'confirm_route' => $this->canEdit && $jobOrder->state == JobOrderStateEnum::IN_PROCESS ? [
                    'name'       => 'grp.models.job-order.confirm',
                    'parameters' => ['jobOrder' => $jobOrder->id],
                ] : null,
                'is_trial_run'  => $jobOrder->isTrialRun(),
                'trial_run_brief_route' => $jobOrder->isRequestedByDevelopment() ? ['name' => 'grp.json.production.job_order.trial_run_brief', 'parameters' => ['jobOrder' => $jobOrder->id]] : null,
                'receive_route' => $this->canEdit && $jobOrder->state == JobOrderStateEnum::CONFIRMED && ($warehouse || $jobOrder->isTrialRun()) ? [
                    'name'       => 'grp.models.job-order.receive',
                    'parameters' => ['jobOrder' => $jobOrder->id],
                ] : null,
                'locations_fetch_route' => $warehouse ? [
                    'name'       => 'grp.org.warehouses.show.infrastructure.locations.index',
                    'parameters' => ['organisation' => $this->organisation->slug, 'warehouse' => $warehouse->slug],
                ] : null,
            ]
        );
    }

    /**
     * @return array<int, array{employee_id: int, name: string|null, quantity: float, made: float}>
     */
    private function stepSplit(JobOrderItemTask $task): array
    {
        if ($task->allotments->isEmpty()) {
            return [];
        }

        $made = $task->madeByEmployee();

        return $task->allotments->map(fn (JobOrderItemTaskAllotment $allotment) => [
            'employee_id' => $allotment->employee_id,
            'name'        => $allotment->employee?->contact_name,
            'quantity'    => (float) $allotment->quantity,
            'made'        => (float) $made->get($allotment->employee_id, 0),
        ])->values()->all();
    }

    private function cancellationWithLabel(?array $cancellation): ?array
    {
        return $cancellation ? array_merge($cancellation, ['kind_label' => CancelJobOrder::kindLabels()[$cancellation['kind'] ?? 'other'] ?? null]) : null;
    }

    private function holdWithLabel(?array $hold): ?array
    {
        return $hold ? array_merge($hold, ['kind_label' => HoldJobOrder::kindLabels()[$hold['kind'] ?? 'other'] ?? null]) : null;
    }

    /**
     * The recipe steps of a line, summed over all its sub-jobs.
     *
     * @param  Collection<int, JobOrderItem>  $subJobs
     * @param  array<int, array<int, array<string, mixed>>>  $suggestions  by job step id
     * @param  Collection<int, string>  $mixPoolKeys  pool key by job step id
     * @param  Collection<string, EloquentCollection<int, JobOrderItemTask>>  $mixPoolLines  open lines by pool key
     */
    private function lineTasks(Collection $subJobs, JobOrder $jobOrder, bool $canAssign, array $suggestions, Collection $mixPoolKeys, Collection $mixPoolLines): array
    {
        $subJobReferences = $subJobs->values()->mapWithKeys(fn (JobOrderItem $subJob, int $index) => [$subJob->id => $jobOrder->reference.'-'.chr(65 + $index)]);

        return $subJobs->flatMap(fn (JobOrderItem $subJob) => $subJob->tasks)
            ->groupBy(fn (JobOrderItemTask $task) => $task->stepKey())
            ->map(function (Collection $tasks) use ($subJobReferences, $subJobs, $canAssign, $suggestions, $mixPoolKeys, $mixPoolLines) {
                /** @var JobOrderItemTask $task */
                $task  = $tasks->first();
                $state = JobOrderItemTaskStateEnum::TODO;
                if ($tasks->every(fn (JobOrderItemTask $task) => $task->state == JobOrderItemTaskStateEnum::DONE)) {
                    $state = JobOrderItemTaskStateEnum::DONE;
                } elseif ($tasks->contains(fn (JobOrderItemTask $task) => $task->state != JobOrderItemTaskStateEnum::TODO)) {
                    $state = JobOrderItemTaskStateEnum::IN_PROGRESS;
                }

                return [
                    'id'                => $task->id,
                    'position'          => $task->position,
                    'task_name'         => $task->stepName(),
                    'state'             => $state,
                    'quantity_required' => (float)$tasks->sum('quantity_required'),
                    'quantity_made'     => (float)$tasks->sum('quantity_made'),
                    'quantity_rejected' => (float)$tasks->sum('quantity_rejected'),
                    'unit'              => $task->unit(),
                    'pack_size'         => $task->packSize(),
                    'unit_name'         => $task->unitName(),
                    'piece_name'        => $task->pieceName(),
                    'mix_batch_kg'      => $task->mixBatchKg(),
                    'shared_mix'        => $this->sharedMix($task, $mixPoolLines->get($mixPoolKeys->get($task->id))),
                    'combined_with'     => $this->combinedWith($tasks),
                    'owners'            => $tasks->map(fn (JobOrderItemTask $stepTask) => [
                        'id'          => $stepTask->id,
                        'sub_job'     => $subJobs->count() > 1 ? $subJobReferences[$stepTask->job_order_item_id] : null,
                        'owner_id'    => $stepTask->assigneeId(),
                        'owner'       => $stepTask->assignee()?->contact_name,
                        'only_for'    => $stepTask->manufactureTask->artisans->pluck('id')->all(),
                        'can_assign'  => $canAssign && $stepTask->state != JobOrderItemTaskStateEnum::DONE,
                        'suggestions' => $suggestions[$stepTask->id] ?? [],
                        'quantity_required' => (float) $stepTask->quantity_required,
                        'split'       => $this->stepSplit($stepTask),
                        'split_route' => $canAssign && $subJobs->count() == 1 && $stepTask->state != JobOrderItemTaskStateEnum::DONE && $stepTask->canBeShared() ? [
                            'name'       => 'grp.models.job-order-item-task.split',
                            'parameters' => ['jobOrderItemTask' => $stepTask->id],
                        ] : null,
                    ])->values()->all(),
                ];
            })
            ->sortBy('position')
            ->values()
            ->all();
    }

    /**
     * The pieces the line's whole mixes make (HELP-4936). Raising the line is offered only while no mix is
     * made yet and none is shared with another open line or keeps its extra pieces for the next jobs: there
     * the rest of the mix has somewhere to go, and raising one line could ask the pool for another mix.
     *
     * @param  Collection<int, string>  $mixPoolKeys  pool key by job step id
     * @param  Collection<string, EloquentCollection<int, JobOrderItemTask>>  $mixPoolLines  open lines by pool key
     * @return array{mix_kg: float, pieces_per_mix: int, suggested_quantity: int|null, shared: bool}|null
     */
    private function wholeMixes(JobOrderItem $item, Collection $mixPoolKeys, Collection $mixPoolLines): ?array
    {
        $mixSteps    = $item->tasks->filter(fn (JobOrderItemTask $task) => $task->mixBatchKg());
        $wholeMixes  = BatchedUnitsForDemand::make()->wholeMixes(
            (int) $item->quantity,
            $item->artefact->orgStock?->packed_in,
            $mixSteps->map(fn (JobOrderItemTask $task) => ['kg_per_piece' => (float) $task->recipeStep->units_per_artefact, 'mix_kg' => $task->mixBatchKg()])->all(),
            $item->artefact->recommended_batch_size
        );
        if (!$wholeMixes) {
            return null;
        }

        $shared = $mixSteps->contains(fn (JobOrderItemTask $task) => ShareMixPool::keepsExtraPieces($task)
            || ($mixPoolLines->get($mixPoolKeys->get($task->id)) ?? collect())->contains(fn (JobOrderItemTask $other) => $other->job_order_item_id != $item->id));
        $mixMade = $mixSteps->contains(fn (JobOrderItemTask $task) => (float) $task->quantity_made > 0);

        return [
            ...$wholeMixes,
            'suggested_quantity' => $shared || $mixMade ? null : $wholeMixes['suggested_quantity'],
            'shared'             => $shared,
        ];
    }

    /**
     * Whole mixes still to make for every open line sharing this step's mix (HELP-5201): rounding each
     * line up on its own would count a part mix several times.
     *
     * @param  EloquentCollection<int, JobOrderItemTask>|null  $poolLines
     * @return array{lines: int, mixes: int, kg: float}|null
     */
    private function sharedMix(JobOrderItemTask $task, ?EloquentCollection $poolLines): ?array
    {
        $mixKg = $task->mixBatchKg();
        if (!$mixKg || !$poolLines || $poolLines->count() < 2 || !$poolLines->contains('id', $task->id)) {
            return null;
        }
        $mixes = (int) ceil(round($poolLines->sum(fn (JobOrderItemTask $line) => (float) $line->quantity_required - (float) $line->quantity_made) / $mixKg, 6));

        return ['lines' => $poolLines->count(), 'mixes' => $mixes, 'kg' => round($mixes * $mixKg, 3)];
    }

    /**
     * The other lines this step is made in one batch with, e.g. "SLHCS-48 (JO-0071)".
     *
     * @param Collection<int, JobOrderItemTask> $tasks
     */
    private function combinedWith(Collection $tasks): ?string
    {
        $taskIds = $tasks->pluck('id');
        $others  = $tasks->whereNotNull('combined_task_id')
            ->flatMap(fn (JobOrderItemTask $task) => $task->combinedGroup())
            ->reject(fn (JobOrderItemTask $member) => $taskIds->contains($member->id))
            ->unique('id')
            ->map(fn (JobOrderItemTask $member) => $member->jobOrderItem->artefact->code.' ('.$member->jobOrder->reference.')');

        return $others->isEmpty() ? null : $others->implode(', ');
    }

    /**
     * The raw material batch codes and expiry dates artisans recorded on this job order's steps (HELP-4699).
     *
     * @return array<int, array{artefact_code: string|null, step: string, code: string, name: string, batch_code: string|null, expiry_date: string|null, artisan: string|null, recorded_at: mixed}>
     */
    private function rawMaterialBatches(JobOrder $jobOrder): array
    {
        $jobSteps   = JobOrderItemTask::where('job_order_id', $jobOrder->id)->pluck('id');
        $sessionIds = ManufactureTaskSession::whereIn('job_order_item_task_id', $jobSteps)->pluck('id')
            ->merge(ManufactureTaskSessionShare::whereIn('job_order_item_task_id', $jobSteps)->pluck('manufacture_task_session_id'))
            ->unique();

        return ManufactureTaskSession::whereIn('id', $sessionIds)
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->whereNotNull('raw_material_batches')
            ->with(['user', 'jobOrderItemTask.recipeStep', 'jobOrderItemTask.manufactureTask', 'jobOrderItemTask.jobOrderItem.artefact'])
            ->orderBy('ended_at')
            ->get()
            ->flatMap(fn (ManufactureTaskSession $session) => array_map(fn (array $batch) => [
                'artefact_code' => $session->jobOrderItemTask?->jobOrderItem?->artefact?->code,
                'step'          => $session->stepName(),
                'code'          => $batch['code'],
                'name'          => $batch['name'],
                'batch_code'    => $batch['batch_code'],
                'expiry_date'   => $batch['expiry_date'],
                'artisan'       => $session->user?->contact_name,
                'recorded_at'   => $session->ended_at,
            ], $session->raw_material_batches))
            ->values()
            ->all();
    }

    /**
     * Preparation and clean-down booked to this job order, so the batch shows its full labour cost.
     *
     * @return array<int, array{activity: string, hours: float, pay: string|null}>
     */
    private function nonProductive(JobOrder $jobOrder, string $currencySymbol): array
    {
        return ManufactureTaskSession::where('job_order_id', $jobOrder->id)
            ->whereNull('job_order_item_task_id')
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->get()
            ->groupBy(fn (ManufactureTaskSession $session) => $session->activity_type->value)
            ->map(fn (Collection $sessions) => [
                'activity' => $sessions->first()->activityLabel(),
                'hours'    => round($sessions->sum(fn (ManufactureTaskSession $session) => $session->paidHours()), 2),
                'pay'      => !$this->canSeePay || $sessions->whereNotNull('pay')->isEmpty() ? null : $currencySymbol.number_format((float) $sessions->sum('pay'), 2),
            ])
            ->values()
            ->all();
    }

    private function subJob(JobOrder $jobOrder, JobOrderItem $subJob, int $index, string $currencySymbol): array
    {
        $lastTask       = $subJob->finalTask();
        $closedWork = $subJob->tasks->flatMap(fn (JobOrderItemTask $task) => $task->closedWork());

        $state = 'assigned';
        if ($lastTask && $lastTask->state == JobOrderItemTaskStateEnum::DONE) {
            $state = 'complete';
        } elseif ($subJob->tasks->contains(fn (JobOrderItemTask $task) => $task->state != JobOrderItemTaskStateEnum::TODO)) {
            $state = 'in_progress';
        }

        return [
            'id'              => $subJob->id,
            'reference'       => $jobOrder->reference.'-'.chr(65 + $index),
            'employee_id'     => $subJob->employee_id,
            'artisan'         => $subJob->employee?->contact_name,
            'quantity'        => (int)$subJob->quantity,
            'quantity_made'   => (float)($lastTask->quantity_made ?? 0),
            'quantity_target' => (float)($lastTask->quantity_required ?? $subJob->quantity),
            'state'           => $state,
            'seconds'         => (int)round($closedWork->sum('hours') * 3600),
            'reward'          => $this->canSeePay ? $currencySymbol.number_format((float)$closedWork->sum('pay'), 2) : null,
            'can_remove'      => $subJob->tasks->every(fn (JobOrderItemTask $task) => $task->sessions->isEmpty() && $task->sessionShares->isEmpty()),
        ];
    }

    public function getBreadcrumbs(JobOrder $jobOrder, array $routeParameters, $suffix = null): array
    {
        return array_merge(
            (new IndexJobOrders())->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.productions.show.operations.job-orders.show',
                            'parameters' => $routeParameters,
                        ],
                        'label' => $jobOrder->reference,
                    ],
                    'suffix' => $suffix,
                ],
            ]
        );
    }

    /**
     * The artisan the product development proposes for its trial run, while the job waits for release.
     *
     * @return array{id: int, name: string}|null
     */
    private function proposedArtisan(JobOrder $jobOrder): ?array
    {
        $employeeId = $jobOrder->data['proposed_employee_id'] ?? null;
        if (!$employeeId || !$jobOrder->isAwaitingRelease()) {
            return null;
        }

        $employee = Employee::find($employeeId);

        return $employee ? ['id' => $employee->id, 'name' => $employee->contact_name] : null;
    }

    /**
     * Steps of the line never worked in Aiku (HELP-5140): the production manager is asked to switch them, or the whole product
     * when none of its steps was ever worked, to development before the first run is paid by speed.
     *
     * @param  Collection<int, ArtefactManufactureTask>  $steps
     */
    private function firstTimeMade(JobOrderItem $item, Collection $steps, bool $canSwitchProduct, bool $canSwitchSteps): ?array
    {
        $steps = $steps->filter(fn (ArtefactManufactureTask $step) => $item->runsStep($step))->values();
        if ($steps->isEmpty()) {
            return null;
        }

        $wholeProduct = !Arr::has($item->data ?? [], 'steps')
            && $steps->count() == $item->artefact->recipeSteps()->whereHas('manufactureTask', fn ($query) => $query->where('is_piece_rate', true))->count();

        return [
            'steps'             => $steps->map(fn (ArtefactManufactureTask $step) => ArtefactManufactureTask::stepName($step->manufactureTask->name, $step->label))->all(),
            'whole_product'     => $wholeProduct,
            'development_route' => $wholeProduct && $canSwitchProduct ? [
                'name'       => 'grp.models.production.artefacts.update',
                'parameters' => [$item->artefact->production_id, $item->artefact_id],
            ] : null,
            'step_route'        => !$wholeProduct && $canSwitchSteps ? [
                'name'       => 'grp.models.production.artefacts.set_step_development',
                'parameters' => [$item->artefact->production_id],
                'payloads'   => $steps->map(fn (ArtefactManufactureTask $step) => [
                    'artefacts'           => [$item->artefact_id],
                    'manufacture_task_id' => $step->manufacture_task_id,
                    'label'               => $step->label,
                    'is_in_development'   => true,
                ])->all(),
            ] : null,
        ];
    }
}
