<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 08 Oct 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Production\Artefact\GetArtefactRecipeDoubts;
use App\Actions\Production\Artefact\SetArtefactStepTarget;
use App\Actions\Production\Artefact\SetArtefactsRecipe;
use App\Actions\SysAdmin\McpChange\GetMcpChangeSnapshot;
use App\Enums\SysAdmin\Authorisation\ProductionPermissionsEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Models\Production\Artefact;
use App\Models\Production\ArtefactFamily;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\ManufactureTask;
use App\Models\Production\Production;
use App\Models\Production\RawMaterial;
use App\Models\Production\RecipeStepRawMaterial;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * Writes through SetArtefactsRecipe, the "change many artefacts at once" action of the artefacts
 * page, so open job orders pick up the new steps exactly as they do from the UI.
 */
#[Description('Shows or replaces the recipe of artefacts: the production steps (manufacture tasks) in order, how many units of each step one artefact counts as, the target per hour of the step, the weight of one mix (mix_batch_kg) on steps recorded in kg, and the raw materials each step uses per artefact, with their cost. Pick the artefacts by code (artefacts), by whole families (families, by code or slug; discontinued artefacts are left out) or both, and leave some out with except; up to 200 per call. Without steps it shows the recipes and the materials cost of each artefact. With steps every listed artefact gets exactly those steps: steps it has that are not in the list are removed with their raw materials, so pass the whole recipe, not only additions. units_per_artefact is how much of the step one artefact counts as (e.g. 0.1667 when packing is counted in boxes of six tins). An artefact is one unit (one bottle, one tin), never its SKO: the SKO already says how many units it packs, so a recipe is per unit and a pack of ten is not 10 per artefact. When similar artefacts share the steps but differ in an ingredient (e.g. each flavour has its own oil), give the shared raw materials in raw_materials and, for the artefacts that differ, their complete list for that step in artefact_raw_materials. Open job orders that are not received yet pick up the new steps. A target applies from today, unless target_from gives an earlier day of a pay week not yet locked for payroll: the sessions worked on that step since then are paid again against it, so that is refused with the sessions and artisans to show the user until they accept recalculate_sessions. Locked pay weeks are settled and refused: if someone was underpaid in one, the accountant corrects it. Create missing tasks or raw materials first with production-records-tool. Risky changes (dropping raw materials, whole families, unusually large numbers, quantities that look per pack or in the wrong unit) are refused with warnings until called again with accept naming them, which only the user may agree to. check_quantities on an artefact says why its raw material quantities look wrong: always tell the user. Show the user the steps per artefact and write only after they confirmed in their own words, passing their request text. Only for users enrolled to set up production through their assistant.')]
class ProductionRecipeTool extends Tool
{
    use WithMcpPermissions;
    use WithMcpChangeLog;
    use WithMcpProduction;

    public function handle(Request $request): Response
    {
        $request->validate([
            'production'                            => ['required', 'string'],
            'artefacts'                             => ['required_without:families', 'array', 'max:200'],
            'artefacts.*'                           => ['string'],
            'families'                              => ['required_without:artefacts', 'array', 'max:50'],
            'families.*'                            => ['string'],
            'except'                                => ['sometimes', 'array'],
            'except.*'                              => ['string'],
            'steps'                                 => ['sometimes', 'array', 'min:1', 'max:30'],
            'steps.*.task'                          => ['required', 'string'],
            'steps.*.position'                      => ['sometimes', 'integer', 'min:1'],
            'steps.*.label'                         => ['sometimes', 'nullable', 'string', 'max:64'],
            'steps.*.waits_for'                     => ['sometimes', 'nullable', 'array'],
            'steps.*.waits_for.*'                   => ['integer', 'min:1'],
            'steps.*.units_per_artefact'            => ['required', 'numeric', 'gt:0'],
            'steps.*.target_per_hour'               => ['present', 'nullable', 'numeric', 'gt:0'],
            'steps.*.target_from'                   => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'steps.*.mix_batch_kg'                  => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'steps.*.raw_materials'                 => ['sometimes', 'array'],
            'steps.*.raw_materials.*.code'          => ['required', 'string'],
            'steps.*.raw_materials.*.quantity'      => ['required', 'numeric', 'gt:0'],
            'steps.*.artefact_raw_materials'                          => ['sometimes', 'array'],
            'steps.*.artefact_raw_materials.*.artefact'               => ['required', 'string'],
            'steps.*.artefact_raw_materials.*.raw_materials'          => ['present', 'array'],
            'steps.*.artefact_raw_materials.*.raw_materials.*.code'   => ['required', 'string'],
            'steps.*.artefact_raw_materials.*.raw_materials.*.quantity' => ['required', 'numeric', 'gt:0'],
            'request_text'                          => ['required_with:steps', 'string', 'max:4000'],
            'accept'                                => ['sometimes', 'array'],
            'accept.*'                              => ['string'],
        ]);

        $production = $this->resolveProduction($request);
        if ($production instanceof Response) {
            return $production;
        }

        $codes     = collect($request->get('artefacts', []))->map(fn ($code) => strtolower(trim($code)))->unique();
        $artefacts = Artefact::where('production_id', $production->id)
            ->whereIn(DB::raw('lower(code)'), $codes->all())
            ->get();

        $missing = $codes->diff($artefacts->map(fn (Artefact $artefact) => strtolower($artefact->code)));
        if ($missing->isNotEmpty()) {
            return Response::error("Unknown artefacts in {$production->code}: ".$missing->implode(', ').'. Nothing was changed.');
        }

        if ($request->has('families')) {
            $families = $this->families($production, $request->get('families'));
            if ($families instanceof Response) {
                return $families;
            }
            $artefacts = $artefacts->merge(Artefact::whereIn('artefact_family_id', $families->pluck('id'))->where('state', '!=', ArtefactStateEnum::DISCONTINUED)->get());
        }

        $except    = collect($request->get('except', []))->map(fn ($code) => strtolower(trim($code)));
        $artefacts = $artefacts->unique('id')
            ->reject(fn (Artefact $artefact) => $except->contains(strtolower($artefact->code)))
            ->sortBy('code')
            ->values();

        if ($artefacts->isEmpty()) {
            return Response::error('No artefacts left to work on. Nothing was changed.');
        }
        if ($artefacts->count() > 200) {
            return Response::error("That is {$artefacts->count()} artefacts; do at most 200 per call, e.g. one family at a time. Nothing was changed.");
        }

        if (!$request->has('steps')) {
            return Response::json($this->summary($production, $artefacts));
        }

        if (!$this->canInProduction($request, $production, ProductionPermissionsEnum::PRODUCTION_RD_EDIT)) {
            return $this->cannotEditError($production);
        }

        try {
            $steps = $this->steps($production, collect($request->get('steps')), $artefacts);

            if ($refusal = $this->unacceptedWarnings($request, $this->warnings($request, $artefacts, $steps))) {
                return $refusal;
            }

            $this->recordChange(
                $request,
                McpChangeTypeEnum::PRODUCTION_RECIPE,
                "Recipe of {$artefacts->pluck('code')->implode(', ')} in {$production->code}",
                ['production_id' => $production->id, 'artefact_ids' => $artefacts->pluck('id')->all()],
                fn () => SetArtefactsRecipe::make()->action($production, [
                    'artefacts' => $artefacts->pluck('id')->all(),
                    'steps'     => $steps,
                ]),
                ['production' => $production->code]
            );
        } catch (ValidationException $exception) {
            return $this->validationError($exception);
        }

        return Response::json([
            'changed'       => (bool) $this->mcpChange,
            'change_log_id' => $this->mcpChange?->id,
            ...$this->summary($production, $artefacts),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function warnings(Request $request, Collection $artefacts, array $steps): array
    {
        $warnings = [];

        if ($request->has('families')) {
            $warnings['change_'.$artefacts->count().'_artefacts'] = 'This changes the recipe of '.$artefacts->count().' artefacts: '.$artefacts->pluck('code')->implode(', ').'.';
        }

        $unusual = collect($steps)->flatMap(fn (array $step) => array_filter([
            $step['units_per_artefact'] > 20 ? "units per artefact {$step['units_per_artefact']}" : null,
            $step['standard_rate'] > 2000 ? "target {$step['standard_rate']} an hour" : null,
            ...collect($step['raw_materials'])->merge(collect($step['artefact_raw_materials'])->pluck('raw_materials')->flatten(1))
                ->filter(fn (array $rawMaterial) => $rawMaterial['quantity_per_unit'] > 50)
                ->map(fn (array $rawMaterial) => "raw material quantity {$rawMaterial['quantity_per_unit']} per artefact")
                ->all(),
        ]))->unique();
        if ($unusual->isNotEmpty()) {
            $warnings['unusual_numbers'] = 'Some numbers are unusually large, check they are not a typo: '.$unusual->implode(', ').'.';
        }

        $kgTaskIds   = ManufactureTask::whereIn('id', collect($steps)->pluck('manufacture_task_id'))->where('is_recorded_in_kg', true)->pluck('id');
        $packCounted = $artefacts->load('orgStock')->filter(fn (Artefact $artefact) => collect($steps)->contains(
            fn (array $step) => ArtefactManufactureTask::countsSkoPackAgain($artefact, $kgTaskIds->contains($step['manufacture_task_id']), $step['units_per_artefact'])
        ));
        if ($packCounted->isNotEmpty()) {
            $warnings['pack_counted_twice'] = 'An artefact is one unit of its SKO and the SKO already packs several: '
                .$packCounted->map(fn (Artefact $artefact) => "{$artefact->code} ({$artefact->packedIn()} per SKO)")->implode(', ')
                .'. A step counting that many per artefact counts the pack twice, so job quantities, the SKOs received and the raw materials used are all off by that factor. Give the step and its raw materials per unit (usually 1).';
        }

        $wrongQuantities = $artefacts->mapWithKeys(fn (Artefact $artefact) => [$artefact->code => $this->doubts($artefact, $this->quantities($artefact, $steps))])->filter();
        if ($wrongQuantities->isNotEmpty()) {
            $warnings['wrong_quantities'] = $wrongQuantities->map(fn (array $doubts, string $code) => "{$code}: ".implode(' ', $doubts))->implode(' ');
        }

        $current = GetMcpChangeSnapshot::make()->handle(McpChangeTypeEnum::PRODUCTION_RECIPE, ['artefact_ids' => $artefacts->pluck('id')->all()])['artefacts'];
        $dropped = $artefacts->mapWithKeys(function (Artefact $artefact) use ($current, $steps) {
            $kept = collect($steps)->flatMap(function (array $step) use ($artefact) {
                $override = collect($step['artefact_raw_materials'])->firstWhere('artefact_id', $artefact->id);

                return collect($override ? $override['raw_materials'] : $step['raw_materials'])
                    ->map(fn (array $rawMaterial) => ArtefactManufactureTask::key($step['manufacture_task_id'], $step['label']).'-'.$rawMaterial['raw_material_id']);
            });

            $lost = collect($current[$artefact->id] ?? [])
                ->flatMap(fn (array $step) => collect($step['raw_materials'])->map(fn (array $rawMaterial) => [
                    'key'             => ArtefactManufactureTask::key($step['manufacture_task_id'], $step['label'] ?? null).'-'.$rawMaterial['raw_material_id'],
                    'raw_material_id' => $rawMaterial['raw_material_id'],
                ]))
                ->reject(fn (array $line) => $kept->contains($line['key']))
                ->pluck('raw_material_id');

            return [$artefact->code => $lost];
        })->filter(fn (Collection $lost) => $lost->isNotEmpty());

        if ($dropped->isNotEmpty()) {
            $codes = RawMaterial::whereIn('id', $dropped->flatten()->unique())->pluck('code', 'id');
            $warnings['drop_raw_materials'] = 'These artefacts lose raw materials from their recipe, so receiving their job orders will no longer use that stock: '
                .$dropped->map(fn (Collection $lost, string $code) => $code.' ('.$lost->map(fn ($id) => $codes[$id] ?? '#'.$id)->implode(', ').')')->implode('; ')
                .'. To keep them, put them on the new steps in the same request.';
        }

        $recalculations = collect($steps)->filter(fn (array $step) => $step['effective_from'])
            ->flatMap(fn (array $step) => $artefacts
                ->filter(fn (Artefact $artefact) => $artefact->recipeStepOf($step['manufacture_task_id'], $step['label']) !== null)
                ->map(fn (Artefact $artefact) => ($message = SetArtefactStepTarget::make()->confirmationMessage($artefact, $artefact->recipeStepOf($step['manufacture_task_id'], $step['label']), $step['standard_rate'], $step['effective_from']))
                    ? "{$artefact->code}: {$message}"
                    : null))
            ->filter();
        if ($recalculations->isNotEmpty()) {
            $warnings['recalculate_sessions'] = $recalculations->implode(' ');
        }

        return $warnings;
    }

    /**
     * A family is matched by slug or code. Codes are not unique (awa has two ACLB families, one of
     * them the testers), so an ambiguous code is refused with the slugs to choose from.
     */
    private function families(Production $production, array $identifiers): Collection|Response
    {
        $families = collect();
        foreach ($identifiers as $identifier) {
            $matches = ArtefactFamily::where('production_id', $production->id)
                ->where(fn ($query) => $query->whereRaw('lower(slug) = ?', [strtolower($identifier)])->orWhereRaw('lower(code) = ?', [strtolower($identifier)]))
                ->withCount(['artefacts' => fn ($query) => $query->where('state', '!=', ArtefactStateEnum::DISCONTINUED)])
                ->get();

            if ($matches->isEmpty()) {
                return Response::error("There is no artefact family {$identifier} in {$production->code}. Families: ".ArtefactFamily::where('production_id', $production->id)->orderBy('code')->pluck('code')->unique()->implode(', ').'. Nothing was changed.');
            }

            if ($matches->count() > 1) {
                return Response::error("More than one family is coded {$identifier} in {$production->code}; pass the slug of the one you mean: ".$matches->map(fn (ArtefactFamily $family) => $family->slug.' ('.$family->name.', '.$family->artefacts_count.' artefacts starting '.$family->artefacts()->orderBy('code')->value('code').')')->implode('; ').'. Nothing was changed.');
            }

            $families->push($matches->first());
        }

        return $families;
    }

    private function steps(Production $production, Collection $steps, Collection $artefacts): array
    {
        $tasks = ManufactureTask::where('production_id', $production->id)
            ->whereIn(DB::raw('lower(code)'), $steps->map(fn (array $step) => strtolower($step['task']))->all())
            ->get()
            ->keyBy(fn (ManufactureTask $task) => strtolower($task->code));

        $perArtefact      = $steps->pluck('artefact_raw_materials')->flatten(1)->filter();
        $rawMaterialCodes = $steps->pluck('raw_materials')->flatten(1)->filter()
            ->merge($perArtefact->pluck('raw_materials')->flatten(1))
            ->map(fn (array $rawMaterial) => strtolower($rawMaterial['code']));
        $artefactIds      = $artefacts->keyBy(fn (Artefact $artefact) => strtolower($artefact->code))->map->id;
        $rawMaterials     = RawMaterial::where('organisation_id', $production->organisation_id)
            ->whereIn(DB::raw('lower(code)'), $rawMaterialCodes->all())
            ->get()
            ->keyBy(fn (RawMaterial $rawMaterial) => strtolower($rawMaterial->code));

        $unknown = [
            ...$steps->pluck('task')->reject(fn ($code) => $tasks->has(strtolower($code)))->map(fn ($code) => "task {$code}"),
            ...$rawMaterialCodes->unique()->reject(fn ($code) => $rawMaterials->has($code))->map(fn ($code) => "raw material {$code}"),
        ];
        $notSelected = $perArtefact->pluck('artefact')->reject(fn ($code) => $artefactIds->has(strtolower($code)));
        if ($notSelected->isNotEmpty()) {
            throw ValidationException::withMessages(['steps' => 'artefact_raw_materials name artefacts that are not being changed: '.$notSelected->unique()->implode(', ').'.']);
        }

        $hasRepeat = fn ($rawMaterials) => collect($rawMaterials)->countBy(fn (array $rawMaterial) => strtolower($rawMaterial['code']))->max() > 1;
        $repeated  = $steps->filter(fn (array $step) => $hasRepeat($step['raw_materials'] ?? [])
            || collect($step['artefact_raw_materials'] ?? [])->contains(fn (array $override) => $hasRepeat($override['raw_materials'])))->pluck('task');
        if ($repeated->isNotEmpty()) {
            throw ValidationException::withMessages(['steps' => 'A raw material is listed twice in step '.$repeated->implode(', ').'; give it once with the quantities added up.']);
        }

        if ($unknown) {
            throw ValidationException::withMessages(['steps' => 'Not found in '.$production->code.': '.implode(', ', $unknown).'. Create them with production-records-tool first.']);
        }

        $withMixBatch = $steps->filter(fn (array $step) => isset($step['mix_batch_kg']));
        $notKg        = $withMixBatch->reject(fn (array $step) => $tasks[strtolower($step['task'])]->is_recorded_in_kg)->pluck('task');
        if ($notKg->isNotEmpty()) {
            throw ValidationException::withMessages(['steps' => 'A mix batch weight only goes on a step recorded in kg (a mix); '.$notKg->unique()->implode(', ').' is counted in pieces.']);
        }
        $sizes      = $production->mixBatchSizesKg();
        $otherSizes = $withMixBatch->pluck('mix_batch_kg')->map(fn ($kg) => (float) $kg)->reject(fn (float $kg) => in_array($kg, $sizes))->unique();
        if ($otherSizes->isNotEmpty()) {
            throw ValidationException::withMessages(['steps' => $otherSizes->implode(', ').' kg is not one of the mix batch sizes of '.$production->code.' ('.implode(', ', $sizes).' kg). Add it to the list on the products page (select products, Mix batch size, edit the sizes) and try again.']);
        }

        $lines = fn (array $list) => collect($list)->map(fn (array $rawMaterial) => [
            'raw_material_id'   => $rawMaterials[strtolower($rawMaterial['code'])]->id,
            'quantity_per_unit' => $rawMaterial['quantity'],
        ])->all();

        return $steps->values()->map(fn (array $step, int $index) => [
            'manufacture_task_id'    => $tasks[strtolower($step['task'])]->id,
            'label'                  => $step['label'] ?? null,
            'waits_for'              => isset($step['waits_for']) ? collect($step['waits_for'])->map(fn (int $number) => $number - 1)->all() : null,
            'position'               => $step['position'] ?? $index + 1,
            'units_per_artefact'     => $step['units_per_artefact'],
            'standard_rate'          => $step['target_per_hour'],
            'effective_from'         => $step['target_from'] ?? null,
            ...(array_key_exists('mix_batch_kg', $step) ? ['mix_batch_kg' => $step['mix_batch_kg'] === null ? null : (float) $step['mix_batch_kg']] : []),
            'raw_materials'          => $lines($step['raw_materials'] ?? []),
            'artefact_raw_materials' => collect($step['artefact_raw_materials'] ?? [])->map(fn (array $override) => [
                'artefact_id'   => $artefactIds[strtolower($override['artefact'])],
                'raw_materials' => $lines($override['raw_materials']),
            ])->all(),
        ])->all();
    }

    private function summary(Production $production, Collection $artefacts): array
    {
        $artefacts->load(['manufactureTasks', 'artefactFamily:id,code']);
        $rawMaterialsByStep = RecipeStepRawMaterial::whereIn('artefact_manufacture_task_id', $artefacts->pluck('manufactureTasks')->flatten()->pluck('pivot.id'))
            ->with('rawMaterial')
            ->get()
            ->groupBy('artefact_manufacture_task_id');

        return [
            'production' => $production->code,
            'currency'   => $production->organisation->currency->code,
            'artefacts'  => $artefacts->map(function (Artefact $artefact) use ($rawMaterialsByStep) {
                $steps = $artefact->manufactureTasks->map(function (ManufactureTask $task) use ($artefact, $rawMaterialsByStep) {
                    $rawMaterials = $rawMaterialsByStep->get($task->pivot->id, collect())->map(fn (RecipeStepRawMaterial $line) => [
                        'code'        => $line->rawMaterial->code,
                        'description' => $line->rawMaterial->description,
                        'unit'        => $line->rawMaterial->unit,
                        'quantity'    => (float) $line->quantity_per_unit,
                        'unit_cost'   => (float) $line->rawMaterial->unit_cost,
                        'cost'        => round($line->quantity_per_unit * $line->rawMaterial->unit_cost, 4),
                    ]);

                    return [
                        'position'           => $task->pivot->position,
                        'task'               => $task->code,
                        'task_name'          => $task->name,
                        'label'              => $task->pivot->label,
                        'waits_for'          => $task->pivot->waits_for === null ? null : $artefact->manufactureTasks->filter(fn (ManufactureTask $awaited) => in_array($awaited->pivot->id, $task->pivot->waits_for))->map(fn (ManufactureTask $awaited) => $awaited->pivot->position)->values()->all(),
                        'units_per_artefact' => (float) $task->pivot->units_per_artefact,
                        'target_per_hour'    => $task->pivot->standard_rate === null ? null : (float) $task->pivot->standard_rate,
                        ...($task->is_recorded_in_kg ? ['mix_batch_kg' => $task->pivot->mix_batch_kg === null ? null : (float) $task->pivot->mix_batch_kg] : []),
                        'raw_materials'      => $rawMaterials->all(),
                    ];
                });

                return [
                    'code'           => $artefact->code,
                    'name'           => $artefact->name,
                    'state'          => $artefact->state->value,
                    'family'         => $artefact->artefactFamily?->code,
                    'steps'          => $steps->all(),
                    'materials_cost' => round($steps->pluck('raw_materials')->flatten(1)->sum('cost'), 4),
                    ...(($doubts = $this->doubts($artefact)) ? ['check_quantities' => $doubts] : []),
                ];
            })->all(),
        ];
    }

    /**
     * @return Collection<int, float>
     */
    private function quantities(Artefact $artefact, array $steps): Collection
    {
        return collect($steps)
            ->flatMap(fn (array $step) => collect($step['artefact_raw_materials'])->firstWhere('artefact_id', $artefact->id)['raw_materials'] ?? $step['raw_materials'])
            ->groupBy('raw_material_id')
            ->map(fn (Collection $lines) => (float) $lines->sum('quantity_per_unit'));
    }

    /**
     * @return array<int, string>
     */
    private function doubts(Artefact $artefact, ?Collection $quantities = null): array
    {
        ['per_pack' => $perPack, 'high_cost' => $highCost] = GetArtefactRecipeDoubts::run($artefact, $quantities);

        return array_values(array_filter([
            $perPack ? "Most raw material quantities are {$perPack['packed_in']} times those of {$perPack['sibling']}, and the SKO packs {$perPack['packed_in']}: they look per SKO, a recipe is per unit." : null,
            $highCost ? "The raw materials of one unit cost {$highCost['materials']} but one unit is valued at {$highCost['stock']} in stock: check each quantity is per unit and in the unit the raw material is kept in (e.g. drums, not kilos), and if they are right, that the SKO is valued right." : null,
        ]));
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'production'   => $schema->string()->description('Production slug or code, e.g. awa')->required(),
            'artefacts'    => $schema->array()->items($schema->string())->description('Artefact codes; with steps they all get the same recipe'),
            'families'     => $schema->array()->items($schema->string())->description('Artefact family codes or slugs: every artefact in them that is not discontinued'),
            'except'       => $schema->array()->items($schema->string())->description('Artefact codes to leave out of the selection'),
            'steps'        => $schema->array()->items($schema->object([
                'task'               => $schema->string()->description('Manufacture task code, e.g. POUR')->required(),
                'position'           => $schema->integer()->description('Order of the step, defaults to its place in the list'),
                'label'              => $schema->string()->description('Tells apart the same task used more than once in the recipe, e.g. Red (shown as Mixing – Red); each use of a task needs a different label'),
                'waits_for'          => $schema->array()->items($schema->integer())->description('Places in this steps list (1 = first) of the earlier steps this one waits for, e.g. Making Red waits for Mixing Red; [] = waits for nothing; omit = the earlier steps that hold up later ones'),
                'units_per_artefact' => $schema->number()->description('How much of this step one artefact counts as (1 for one tin, 0.1667 when counted in boxes of six). Always send it, copy the current value when not changing it')->required(),
                'target_per_hour'    => $schema->number()->description('Units of this step one person should do per hour; null when there is no target. Always send it, copy the current value when not changing it')->required(),
                'target_from'        => $schema->string()->description('Day (Y-m-d, today or earlier, not in a pay week locked for payroll) the target applies from, from the start of that day: sessions already worked on the step since then are paid again against it. Omit for from today (a step that had no target: from the start of this pay week). Sending it with an unchanged target dates that target back'),
                'mix_batch_kg'       => $schema->number()->description('Only for a step recorded in kg (a mix): the weight of one mix in kg; the step is then recorded in whole mixes and what one mix makes beyond the order becomes extra pieces. Must be one of the production\'s mix batch sizes. null clears it; omit to keep the current weight'),
                'raw_materials'      => $schema->array()->items($schema->object([
                    'code'     => $schema->string()->description('Raw material code')->required(),
                    'quantity' => $schema->number()->description('Quantity used per artefact, in the raw material unit')->required(),
                ]))->description('Raw materials this step uses, per artefact'),
                'artefact_raw_materials' => $schema->array()->items($schema->object([
                    'artefact'      => $schema->string()->description('Artefact code; must be one of the artefacts being changed')->required(),
                    'raw_materials' => $schema->array()->items($schema->object([
                        'code'     => $schema->string()->required(),
                        'quantity' => $schema->number()->required(),
                    ]))->description('The complete raw material list of this step for this artefact, replacing raw_materials for it')->required(),
                ]))->description('Only for artefacts whose raw materials in this step differ from raw_materials'),
            ]))->description('The whole new recipe. Omit to only show the current recipes'),
            'request_text' => $schema->string()->description('The user\'s request, verbatim; required when writing'),
            'accept'       => $schema->array()->items($schema->string())->description('Warning codes the user has read and agreed to, exactly as a previous refusal listed them. Never send one the user has not seen'),
        ];
    }
}
