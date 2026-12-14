<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureTaskSession\Json;

use App\Actions\OrgAction;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItem;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\Production;
use Lorisleiva\Actions\ActionRequest;

class GetMissedManufactureTaskSessionSteps extends OrgAction
{
    /**
     * The steps a missed session can be added on (INI-738): every step with something left to make, of the
     * production's lines on the floor, not on hold and not yet being received, the artisan's own jobs first. Steps
     * combined with other lines are left out; a shared mix is refused on saving, as finding it here would cost a query per step.
     *
     * @return array<int, array<string, mixed>>
     */
    public function handle(Production $production, ?int $employeeId): array
    {
        return JobOrderItem::query()
            ->whereHas('jobOrder', fn ($query) => $query->where('production_id', $production->id)->where('state', JobOrderStateEnum::CONFIRMED)->whereRaw(JobOrder::NOT_ON_HOLD_SQL))
            ->where('quantity_received', '<=', 0)
            ->with(['jobOrder', 'artefact', 'tasks.manufactureTask', 'tasks.combinedMembers'])
            ->get()
            ->sortBy(fn (JobOrderItem $line) => [
                $employeeId && in_array($employeeId, [$line->employee_id, $line->jobOrder->employee_id]) ? 0 : 1,
                $line->jobOrder->reference,
                $line->id,
            ])
            ->map(fn (JobOrderItem $line) => [
                'label' => $line->jobOrder->reference.' · '.$line->artefact->code,
                'items' => $line->tasks
                    ->reject(fn (JobOrderItemTask $step) => $step->combined_task_id !== null || $step->combinedMembers->isNotEmpty() || (float) $step->quantity_made >= (float) $step->quantity_required)
                    ->map(fn (JobOrderItemTask $step) => [
                        'id'            => $step->id,
                        'label'         => $line->jobOrder->reference.' · '.$line->artefact->code.' · '.$step->manufactureTask->name,
                        'unit'          => $step->unit(),
                        'pack_size'     => $step->packSize(),
                        'quantity_left' => max(0, round((float) $step->quantity_required - (float) $step->quantity_made, 3)),
                    ])->values()->all(),
            ])
            ->filter(fn (array $group) => $group['items'])
            ->values()
            ->all();
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
            "accounting.{$this->organisation->id}.edit",
        ]);
    }

    public function asController(Production $production, ActionRequest $request): array
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($production, $this->validatedData['employee_id'] ?? null);
    }
}
