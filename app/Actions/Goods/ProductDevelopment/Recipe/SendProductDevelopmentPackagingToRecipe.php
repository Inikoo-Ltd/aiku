<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment\Recipe;

use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Actions\OrgAction;
use App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep;
use App\Actions\Production\Artefact\DetachRawMaterialFromRecipeStep;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Models\Goods\ProductDevelopmentComponent;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\Production\Artefact;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\ManufactureTask;
use App\Models\Production\RawMaterial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * The last step of an in-house development's formulation (HELP-5248): once its trial runs are approved, the SKU's
 * recipe gets what Packaging & Components lists on its Packing step, so the artefact holds everything that goes into
 * the product. The trial formulations never carry packaging. Sent again after the packaging changes, the Packing
 * step follows the list: new components go on at their quantity per piece, those taken off the list come off the step, and the
 * quantities of the others stay as Production set them. A component Production moved to the step where it is used
 * (a bottle filled on Making) stays there (HELP-5253). Only for a new experiment, never a branch of a launched
 * product.
 */
class SendProductDevelopmentPackagingToRecipe extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    private ProductDevelopmentItem $item;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $productDevelopment = $this->item->productDevelopment;

        return $this->canViewProductDevelopment($request->user(), $productDevelopment)
            && $this->productDevelopmentAccess()->canEdit($request->user(), $productDevelopment);
    }

    public function handle(ProductDevelopmentItem $item): Artefact
    {
        $artefact = $item->artefact;

        DB::transaction(function () use ($item, $artefact) {
            $packingStep  = self::packingStep($artefact);
            $rawMaterials = self::rawMaterialsOf($item, $artefact);
            $onStep       = $packingStep ? $packingStep->rawMaterials()->pluck('raw_material_id') : collect();
            $toAdd        = self::toAdd($item, $artefact);

            foreach ($onStep->diff($rawMaterials->pluck('id')) as $removedId) {
                DetachRawMaterialFromRecipeStep::make()->action($packingStep, RawMaterial::withTrashed()->findOrFail($removedId));
            }
            if ($toAdd->isNotEmpty()) {
                $packingStep ??= self::addPackingStep($artefact);
            }
            $quantities = $item->components()->pluck('quantity_per_unit', 'trade_unit_id');
            foreach ($toAdd as $tradeUnitId => $rawMaterial) {
                AttachRawMaterialToRecipeStep::make()->action($packingStep, ['raw_material_id' => $rawMaterial->id, 'quantity_per_unit' => (float) $quantities[$tradeUnitId]]);
            }

            RecordProductDevelopmentActivity::record($item->productDevelopment, RecordProductDevelopmentActivity::PACKAGING_SENT_TO_RECIPE, [], [
                'sku'       => $item->tradeUnit->code,
                'artefact'  => $artefact->code,
                'packaging' => $rawMaterials->pluck('code')->implode(', '),
            ]);
        });

        return $artefact;
    }

    /**
     * The components not yet anywhere in the recipe: they go on the Packing step. One Production already uses on
     * another step, e.g. a spray bottle filled on Making, stays there and is never doubled on Packing (HELP-5253).
     *
     * @return Collection<int, RawMaterial>
     */
    public static function toAdd(ProductDevelopmentItem $item, Artefact $artefact): Collection
    {
        $inRecipe = DB::table('recipe_step_raw_materials')
            ->whereIn('artefact_manufacture_task_id', $artefact->recipeSteps()->select('artefacts_manufacture_tasks.id'))
            ->pluck('raw_material_id')->map(fn ($id) => (int) $id);

        return self::rawMaterialsOf($item, $artefact)->reject(fn (RawMaterial $rawMaterial) => $inRecipe->contains($rawMaterial->id));
    }

    public static function packingStep(Artefact $artefact): ?ArtefactManufactureTask
    {
        return $artefact->recipeSteps()->with('manufactureTask')->get()
            ->filter(fn (ArtefactManufactureTask $step) => ProductDevelopmentRecipes::isPackingStep($step))
            ->sortBy(fn (ArtefactManufactureTask $step) => [$step->label !== null, $step->position])
            ->first();
    }

    private static function packingTask(Artefact $artefact): ?ManufactureTask
    {
        return ProductDevelopmentRecipes::wherePackingTask(ManufactureTask::where('production_id', $artefact->production_id))->orderBy('id')->first();
    }

    /**
     * Only a new experiment: a branch redesigns a launched product, whose packaging stays where the factory has it.
     */
    public static function isFor(?Artefact $artefact): bool
    {
        return $artefact && $artefact->branched_from_id === null;
    }

    /**
     * Added straight to the recipe, never through AttachManufactureTaskToArtefact: the approved trial runs are made,
     * and their open job orders must not get a Packing task to do. The ingredients and steps worked are the same, so
     * the development timings collected since the last real recipe change are kept.
     */
    private static function addPackingStep(Artefact $artefact): ArtefactManufactureTask
    {
        $recipeChangedAt = Artefact::whereKey($artefact->id)->value('recipe_changed_at');
        ArtefactManufactureTask::create([
            'artefact_id'         => $artefact->id,
            'manufacture_task_id' => self::packingTask($artefact)->id,
            'position'            => (int) $artefact->recipeSteps()->max('position') + 1,
            'units_per_artefact'  => 1,
        ]);
        Artefact::whereKey($artefact->id)->update(['recipe_changed_at' => $recipeChangedAt]);

        return self::packingStep($artefact);
    }

    /**
     * The production's raw material of each component, keyed by the component's trade unit; a component with none
     * is left out.
     *
     * @return Collection<int, RawMaterial>
     */
    public static function rawMaterialsOf(ProductDevelopmentItem $item, Artefact $artefact): Collection
    {
        return $item->components()->with('tradeUnit')->get()
            ->mapWithKeys(fn (ProductDevelopmentComponent $component) => [$component->trade_unit_id => RawMaterial::where('production_id', $artefact->production_id)
                ->where(fn ($query) => $query
                    ->where('trade_unit_id', $component->trade_unit_id)
                    ->orWhereIn('org_stock_id', DB::table('model_has_trade_units')->where('model_type', 'OrgStock')->where('trade_unit_id', $component->trade_unit_id)->select('model_id')))
                ->orderBy('id')
                ->first()])
            ->filter();
    }

    public function afterValidator(Validator $validator): void
    {
        $artefact = $this->item->artefact;
        if (!$artefact) {
            $validator->errors()->add('packaging', __('This SKU has no recipe in Production yet'));

            return;
        }

        if (!self::isFor($artefact)) {
            $validator->errors()->add('packaging', __(':code redesigns a launched product: change its packaging in Production', ['code' => $artefact->code]));

            return;
        }

        if ($artefact->state !== ArtefactStateEnum::IN_PROCESS) {
            $validator->errors()->add('packaging', __('The recipe of :code is no longer in development: change its Packing step in Production', ['code' => $artefact->code]));

            return;
        }

        if (!ProductDevelopmentRecipes::finalSample($this->item)) {
            $validator->errors()->add('packaging', __('The packaging goes on the recipe once the trial runs of :sku are approved', ['sku' => $this->item->tradeUnit->code]));

            return;
        }

        if (!self::packingStep($artefact) && !self::packingTask($artefact) && self::toAdd($this->item, $artefact)->isNotEmpty()) {
            $validator->errors()->add('packaging', __(':production has no Packing task to put the packaging on', ['production' => $artefact->production->name]));

            return;
        }

        $components = $this->item->components()->with('tradeUnit')->get();
        if ($components->isEmpty() && !self::packingStep($artefact)?->rawMaterials()->exists()) {
            $validator->errors()->add('packaging', __('Add the packaging in Packaging & Components first'));

            return;
        }

        $rawMaterials = self::rawMaterialsOf($this->item, $artefact);
        $missing      = $components->reject(fn (ProductDevelopmentComponent $component) => $rawMaterials->has($component->trade_unit_id));
        if ($missing->isNotEmpty()) {
            $validator->errors()->add('packaging', __(':codes: not a raw material of :production yet. Add it there first', [
                'codes'      => $missing->map(fn (ProductDevelopmentComponent $component) => $component->tradeUnit->code)->implode(', '),
                'production' => $artefact->production->name,
            ]));
        }
    }

    public function asController(ProductDevelopmentItem $productDevelopmentItem, ActionRequest $request): Artefact
    {
        $this->item = $productDevelopmentItem;
        $this->initialisationFromGroup($productDevelopmentItem->productDevelopment->group, $request);

        return $this->handle($productDevelopmentItem);
    }

    public function action(ProductDevelopmentItem $item): Artefact
    {
        $this->asAction = true;
        $this->item     = $item;
        $this->initialisationFromGroup($item->productDevelopment->group, []);

        return $this->handle($item);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
