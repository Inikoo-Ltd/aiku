<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artisan;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\StoreJobOrdersGroupedByArtisan;
use App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\Artefact;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\ArtisanExclusion;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItem;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * The artisans who would make a whole job fastest. Only the steps the job's artisan takes on count (not those
 * limited to named artisans or given to somebody), and only artisans with a speed on every one of them compare.
 */
class GetJobArtisanSuggestions extends OrgAction
{
    /**
     * @param  Collection<int, array{artefact: Artefact, step: ArtefactManufactureTask|null, left: float}>  $steps
     *
     * @return array<int, array{id: int, name: string, hours: float, sessions: int, steps: int, clocked_in: bool}>
     */
    public function handle(Production $production, Collection $steps): array
    {
        if ($steps->isEmpty() || $steps->contains(fn (array $step) => !$step['step'] || $step['step']->is_in_development || $step['artefact']->isPaidAsDevelopment())) {
            return [];
        }

        $speeds   = GetStepArtisanSuggestions::make()->speeds($production, $steps);
        $excluded = array_merge(...array_values(ArtisanExclusion::employeeIdsByArtefact($steps->map(fn (array $step) => $step['artefact']->id))));

        return $steps
            ->flatMap(fn (array $step) => $speeds->get(GetStepArtisanSuggestions::stepKey($step), collect())
                ->map(fn (object $speed) => ['speed' => $speed, 'hours' => $step['left'] / (float) $speed->rate]))
            ->groupBy(fn (array $row) => $row['speed']->employee_id)
            ->filter(fn (Collection $rows, int $employeeId) => $rows->count() === $steps->count() && !in_array($employeeId, $excluded))
            ->map(fn (Collection $rows) => [
                'id'         => $rows->first()['speed']->employee_id,
                'name'       => $rows->first()['speed']->contact_name,
                'hours'      => $rows->sum('hours'),
                'sessions'   => (int) $rows->min(fn (array $row) => $row['speed']->sessions),
                'steps'      => $steps->count(),
                'clocked_in' => (bool) $rows->first()['speed']->clocked_in,
            ])
            ->sortBy([['hours', 'asc'], ['name', 'asc']])
            ->take(GetStepArtisanSuggestions::MAX_SUGGESTIONS)
            ->map(fn (array $suggestion) => [...$suggestion, 'hours' => round($suggestion['hours'], 1)])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array{artefact: Artefact, step: ArtefactManufactureTask|null, left: float}>
     */
    public function stepsOfJobOrder(JobOrder $jobOrder): Collection
    {
        return $jobOrder->jobOrderItems()
            ->whereNull('employee_id')
            ->with(['artefact', 'tasks.recipeStep', 'tasks.manufactureTask.artisans'])
            ->get()
            ->toBase()
            ->flatMap(fn (JobOrderItem $item) => $item->tasks->each(fn (JobOrderItemTask $task) => $task->setRelation('jobOrderItem', $item)))
            ->filter(
                fn (JobOrderItemTask $task) => $task->state != JobOrderItemTaskStateEnum::DONE
                && !$task->employee_id
                && !$task->isRestricted()
                && $task->quantity_required > $task->quantity_made
            )
            ->map(fn (JobOrderItemTask $task) => GetStepArtisanSuggestions::stepOfTask($task))
            ->values();
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines  as StoreJobOrdersGroupedByArtisan takes them
     *
     * @return Collection<int, array{artefact: Artefact, step: ArtefactManufactureTask, left: float}>
     */
    public function stepsOfLines(array $lines): Collection
    {
        return collect($lines)->flatMap(function (array $line) {
            $units  = StoreJobOrdersGroupedByArtisan::unitsFor($line);
            $recipe = $line['artefact']->recipeSteps()->with('manufactureTask.artisans')->get();
            $item   = (new JobOrderItem())->setRelation('artefact', $line['artefact'])->forceFill(['data' => Arr::only($line, 'steps')]);

            return $recipe
                ->filter(fn (ArtefactManufactureTask $step) => $item->runsStep($step) && $step->manufactureTask->artisans->isEmpty())
                ->toBase()
                ->map(fn (ArtefactManufactureTask $step) => [
                    'artefact' => $line['artefact'],
                    'step'     => $step,
                    'left'     => ArtefactManufactureTask::stepQuantity($units, $step->units_per_artefact),
                ]);
        })->filter(fn (array $step) => $step['left'] > 0)->values();
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
        ]);
    }

    public function rules(): array
    {
        return [
            'job_order_id'        => ['sometimes', 'integer', Rule::exists('job_orders', 'id')->where('production_id', $this->production->id)],
            'ids'                 => ['sometimes', 'array', 'max:50'],
            'ids.*'               => ['integer', 'min:1', 'max:2147483647'],
            'lines'               => ['sometimes', 'array', 'max:50'],
            'lines.*.artefact_id' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'lines.*.quantity'    => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'lines.*.steps'       => ['sometimes', 'nullable', 'array'],
            'lines.*.steps.*'     => ['integer'],
            'lines.*.repack_from' => ['sometimes', 'nullable', 'integer'],
            'lines.*.repack_sources' => ['sometimes', 'nullable', 'array'],
        ];
    }

    public function asController(Organisation $organisation, Production $production, ActionRequest $request): array
    {
        $this->initialisationFromProduction($production, $request);

        if ($jobOrderId = Arr::get($this->validatedData, 'job_order_id')) {
            $jobOrder = JobOrder::where('production_id', $production->id)->find($jobOrderId);

            return $jobOrder ? $this->handle($production, $this->stepsOfJobOrder($jobOrder)) : [];
        }

        return $this->handle($production, $this->stepsOfLines([
            ...$this->boardLines($production, Arr::get($this->validatedData, 'ids', [])),
            ...$this->typedLines($production, Arr::get($this->validatedData, 'lines', [])),
        ]));
    }

    /**
     * @param  array<int, int>  $ids
     *
     * @return array<int, array<string, mixed>>
     */
    private function boardLines(Production $production, array $ids): array
    {
        $fromBoard = StoreJobOrdersFromToProduceItems::make();

        return $fromBoard->openItems($production, $ids)->toBase()
            ->map(function (PartnerShoppingListItem $item) use ($fromBoard, $production) {
                $artefact = $fromBoard->resolveArtefact($production, $item);

                return $artefact ? [
                    'artefact' => $artefact,
                    'quantity' => $item->quantity_to_produce ?? $item->quantity,
                    'fill'     => $artefact->org_stock_id ? null : true,
                    ...($item->repack ?? []),
                ] : null;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     *
     * @return array<int, array<string, mixed>>
     */
    private function typedLines(Production $production, array $lines): array
    {
        $artefacts = Artefact::where('production_id', $production->id)
            ->whereIn('id', array_column($lines, 'artefact_id'))
            ->whereIn('state', ArtefactStateEnum::launched())
            ->get()
            ->keyBy('id');

        return collect($lines)
            ->filter(fn (array $line) => $artefacts->has($line['artefact_id']))
            ->map(function (array $line) use ($artefacts) {
                $artefact = $artefacts->get($line['artefact_id']);
                $stepIds  = Arr::get($line, 'steps') ?: [];

                return [
                    'artefact'    => $artefact,
                    'quantity'    => $line['quantity'],
                    'steps'       => $stepIds ? $artefact->recipeSteps()->whereIn('id', $stepIds)->get()->map(fn (ArtefactManufactureTask $step) => $step->stepKey())->all() : null,
                    'repack_from' => Arr::get($line, 'repack_from'),
                    'repack_sources' => Arr::get($line, 'repack_sources'),
                ];
            })
            ->values()
            ->all();
    }
}
