<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes;
use App\Actions\Goods\TradeUnit\UpdateTradeUnit;
use App\Actions\OrgAction;
use App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentChecklistItemStateEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentTargetFieldEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Production\RawMaterial\RawMaterialUnitEnum;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\Goods\ProductDevelopmentSample;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\RecipeStepRawMaterial;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * The size an in-house SKU is sold at, in ml, in g or both, set where its formulation is (HELP-5382). It is the net
 * volume and net weight of the trade unit, the same ones the brief and the label use. The recipe is per piece, so its
 * ingredients can follow the new size in the same proportion while the recipe is still being developed.
 */
class UpdateProductDevelopmentItemSize extends OrgAction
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
            && $this->productDevelopmentAccess()->canManageSamples($request->user(), $productDevelopment);
    }

    public function handle(ProductDevelopmentItem $item, User $user, array $modelData): ProductDevelopmentItem
    {
        $new = ['volume' => ($modelData['net_volume'] ?? null) ?: null, 'weight' => ($modelData['net_weight'] ?? null) ?: null];

        DB::transaction(function () use ($item, $user, $new, $modelData) {
            ProductDevelopmentItem::lockForUpdate()->findOrFail($item->id);
            $tradeUnit = $item->tradeUnit->refresh();
            $old       = ['volume' => $tradeUnit->net_volume, 'weight' => $tradeUnit->net_weight];
            $factor    = empty($modelData['scale_raw_material_ids']) ? null : self::ingredientsFactor($old, $new);

            foreach (['volume' => ProductDevelopmentTargetFieldEnum::TRADE_UNIT_NET_VOLUME, 'weight' => ProductDevelopmentTargetFieldEnum::TRADE_UNIT_NET_WEIGHT] as $measure => $targetField) {
                if ((int) $old[$measure] !== (int) $new[$measure]) {
                    $this->write($item, $user, $targetField, $new[$measure]);
                }
            }

            $lines = $factor ? self::ingredientLines($item)->whereIn('raw_material_id', $modelData['scale_raw_material_ids']) : collect();
            foreach ($lines as $line) {
                AttachRawMaterialToRecipeStep::make()->action($line->recipeStep, [
                    'raw_material_id'   => $line->raw_material_id,
                    'quantity_per_unit' => round((float) $line->quantity_per_unit * $factor, 8),
                ]);
            }

            if ($old != $new) {
                RecordProductDevelopmentActivity::record($item->productDevelopment, RecordProductDevelopmentActivity::SKU_SIZE_CHANGED, $old, [
                    'sku' => $item->tradeUnit->code,
                    ...$new,
                    ...$lines->isNotEmpty() ? ['ingredients_factor' => round($factor, 4), 'ingredients' => $lines->pluck('rawMaterial.code')->unique()->values()->all()] : [],
                ]);
            }
        });

        UpdateProductDevelopmentChecklistItem::make()->syncDevelopment($item->productDevelopment, $user);

        return $item->refresh();
    }

    private function write(ProductDevelopmentItem $item, User $user, ProductDevelopmentTargetFieldEnum $targetField, ?int $value): void
    {
        $checklistItem = $item->checklistItems()->where('target_field', $targetField->value)->first();
        if ($checklistItem && $value !== null) {
            UpdateProductDevelopmentChecklistItem::make()->write($checklistItem, $user, ['operation' => UpdateProductDevelopmentChecklistItem::SAVE, 'value' => $value]);

            return;
        }

        UpdateTradeUnit::make()->action($item->tradeUnit, [$targetField->column() => $value]);
        if ($checklistItem?->state === ProductDevelopmentChecklistItemStateEnum::COMPLETE) {
            UpdateProductDevelopmentChecklistItem::make()->write($checklistItem, $user, ['operation' => UpdateProductDevelopmentChecklistItem::REOPEN]);
        }
    }

    /**
     * How much bigger the new size is, by volume, or by weight for a SKU with no volume; null when they do not compare.
     *
     * @param array{volume: int|null, weight: int|null} $old
     * @param array{volume: int|null, weight: int|null} $new
     */
    public static function ingredientsFactor(array $old, array $new): ?float
    {
        $measure = $old['volume'] ? 'volume' : 'weight';

        return $old[$measure] && $new[$measure] && (int) $old[$measure] !== (int) $new[$measure] ? $new[$measure] / $old[$measure] : null;
    }

    /**
     * The ingredients follow the size only while the recipe is a new experiment with no trial run being made: the
     * artisan is working from those quantities.
     */
    public static function canScaleIngredients(ProductDevelopmentItem $item): bool
    {
        return $item->artefact?->state === ArtefactStateEnum::IN_PROCESS
            && !$item->samples->contains(fn (ProductDevelopmentSample $sample) => $sample->status->isOpen())
            && self::ingredientLines($item)->isNotEmpty();
    }

    /**
     * The ingredients that can follow the size, for the person changing it to tick. Only they can tell a tag, one per
     * piece at any size, from an oil that happens to take one whole unit, so whole amounts are only left unticked.
     *
     * @return array<int, array{id: int, code: string, description: string|null, unit: string, quantity: float, is_whole: bool}>
     */
    public static function scalableIngredients(ProductDevelopmentItem $item): array
    {
        if (!self::canScaleIngredients($item)) {
            return [];
        }

        return self::ingredientLines($item)->groupBy('raw_material_id')->map(function (Collection $lines) {
            $rawMaterial = $lines->first()->rawMaterial;

            return [
                'id'          => $rawMaterial->id,
                'code'        => $rawMaterial->code,
                'description' => $rawMaterial->description,
                'unit'        => $rawMaterial->unit->value,
                'quantity'    => round((float) $lines->sum('quantity_per_unit'), 6),
                'is_whole'    => !in_array($rawMaterial->unit, [RawMaterialUnitEnum::KILOGRAM, RawMaterialUnitEnum::LITER], true)
                    && $lines->every(fn (RecipeStepRawMaterial $line) => fmod((float) $line->quantity_per_unit, 1.0) === 0.0),
            ];
        })->values()->all();
    }

    /**
     * @return Collection<int, RecipeStepRawMaterial>
     */
    private static function ingredientLines(ProductDevelopmentItem $item): Collection
    {
        $steps = $item->artefact->recipeSteps()->with('manufactureTask')->get()->reject(fn (ArtefactManufactureTask $step) => ProductDevelopmentRecipes::isPackingStep($step));

        return RecipeStepRawMaterial::whereIn('artefact_manufacture_task_id', $steps->pluck('id'))
            ->whereNotIn('raw_material_id', ProductDevelopmentRecipes::packagingIdsOf($item->artefact_id))
            ->with(['recipeStep.artefact', 'rawMaterial'])
            ->orderBy('id')
            ->get();
    }

    public function rules(): array
    {
        return [
            'net_volume'        => ['nullable', 'required_without:net_weight', 'integer', 'min:1', 'max:1000000'],
            'net_weight'        => ['nullable', 'required_without:net_volume', 'integer', 'min:1', 'max:1000000'],
            'scale_raw_material_ids'   => ['sometimes', 'array'],
            'scale_raw_material_ids.*' => ['integer'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'net_volume.required_without' => __('Enter the volume or the weight of one unit'),
            'net_weight.required_without' => __('Enter the volume or the weight of one unit'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if ($this->item->productDevelopment->kind !== ProductDevelopmentKindEnum::RECIPE) {
            $validator->errors()->add('net_volume', __('Only an in-house SKU has its size set here'));
        } elseif ($this->get('scale_raw_material_ids') && !self::canScaleIngredients($this->item)) {
            $validator->errors()->add('scale_raw_material_ids', __('The ingredient quantities cannot be changed while a trial run is being made or once the recipe is in use'));
        }
    }

    public function asController(ProductDevelopmentItem $productDevelopmentItem, ActionRequest $request): ProductDevelopmentItem
    {
        $this->item = $productDevelopmentItem;
        $this->initialisationFromGroup($productDevelopmentItem->productDevelopment->group, $request);

        return $this->handle($productDevelopmentItem, $request->user(), $this->validatedData);
    }

    public function action(ProductDevelopmentItem $item, User $user, array $modelData): ProductDevelopmentItem
    {
        $this->asAction = true;
        $this->item     = $item;
        $this->initialisationFromGroup($item->productDevelopment->group, $modelData);

        return $this->handle($item, $user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    /**
     * @return array{id: int}
     */
    public function jsonResponse(ProductDevelopmentItem $item): array
    {
        return ['id' => $item->id];
    }
}
