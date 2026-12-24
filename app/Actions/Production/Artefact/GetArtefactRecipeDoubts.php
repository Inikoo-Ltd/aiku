<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artefact;

use App\Actions\Production\JobOrder\GetJobOrderItemRecipeCost;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Models\Production\Artefact;
use App\Models\Production\RawMaterial;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * INI-787: signs that a recipe's raw material quantities are per SKO instead of per unit, or in another unit than the
 * one the raw material is kept in (kilos of a material kept in drums). They only warn: the recipe is saved as typed.
 *
 * per_pack: most raw materials shared with an artefact of the same family and pack size are that pack size times its quantity.
 * high_cost: the materials of one unit cost more than MAX_CURRENT_COST_RATIO times what one unit is valued at in stock.
 */
class GetArtefactRecipeDoubts
{
    use AsObject;

    private const float PACK_RATIO_TOLERANCE = 0.1;

    /**
     * @param  Collection<int, float>|null  $quantities  units of each raw material one artefact would use, by raw material id; null checks the saved recipe
     *
     * @return array{per_pack: array{packed_in: int, sibling: string}|null, high_cost: array{materials: float, stock: float}|null}
     */
    public function handle(Artefact $artefact, ?Collection $quantities = null): array
    {
        $quantities ??= $this->rawMaterials()
            ->where('artefacts_manufacture_tasks.artefact_id', $artefact->id)
            ->groupBy('raw_materials.id')
            ->selectRaw('raw_materials.id, sum(recipe_step_raw_materials.quantity_per_unit) as quantity')
            ->pluck('quantity', 'id')
            ->map(fn ($quantity) => (float) $quantity);

        return [
            'per_pack'  => $this->perPack($artefact, $quantities),
            'high_cost' => $this->highCost($artefact, $quantities),
        ];
    }

    /**
     * @param  Collection<int, float>  $quantities
     *
     * @return array{packed_in: int, sibling: string}|null
     */
    private function perPack(Artefact $artefact, Collection $quantities): ?array
    {
        $packedIn = $artefact->packedIn();
        if ($packedIn === 1 || !$artefact->artefact_family_id || $quantities->isEmpty()) {
            return null;
        }

        $sibling = $this->rawMaterials()
            ->join('artefacts', 'artefacts.id', 'artefacts_manufacture_tasks.artefact_id')
            ->join('org_stocks', 'org_stocks.id', 'artefacts.org_stock_id')
            ->where('artefacts.artefact_family_id', $artefact->artefact_family_id)
            ->where('artefacts.id', '!=', $artefact->id)
            ->where('artefacts.state', ArtefactStateEnum::ACTIVE->value)
            ->whereNull('artefacts.deleted_at')
            ->where('org_stocks.packed_in', $packedIn)
            ->whereIn('raw_materials.id', $quantities->keys())
            ->groupBy('artefacts.code', 'raw_materials.id')
            ->orderBy('artefacts.code')
            ->selectRaw('artefacts.code, raw_materials.id, sum(recipe_step_raw_materials.quantity_per_unit) as quantity')
            ->get()
            ->groupBy('code')
            ->search(fn (Collection $shared) => $shared
                ->filter(fn (object $line) => $line->quantity > 0 && abs($quantities[$line->id] / $line->quantity / $packedIn - 1) <= self::PACK_RATIO_TOLERANCE)
                ->count() * 2 > $shared->count());

        return $sibling === false ? null : ['packed_in' => $packedIn, 'sibling' => (string) $sibling];
    }

    /**
     * @param  Collection<int, float>  $quantities
     *
     * @return array{materials: float, stock: float}|null
     */
    private function highCost(Artefact $artefact, Collection $quantities): ?array
    {
        $orgStock = $artefact->orgStock;
        $stock    = $orgStock ? ((float) $orgStock->sku_value ?: (float) $orgStock->lpp_per_sku) / $artefact->packedIn() : 0.0;
        if ($stock <= 0) {
            return null;
        }

        $materials = (float) RawMaterial::whereIn('id', $quantities->keys())
            ->where(fn (EloquentBuilder $query) => $query->whereNull('org_stock_id')->orWhere('org_stock_id', '!=', $orgStock->id))
            ->pluck('unit_cost', 'id')
            ->map(fn ($unitCost, int $id) => (float) $unitCost * $quantities[$id])
            ->sum();

        return $materials > $stock * GetJobOrderItemRecipeCost::MAX_CURRENT_COST_RATIO
            ? ['materials' => round($materials, 4), 'stock' => round($stock, 4)]
            : null;
    }

    private function rawMaterials(): Builder
    {
        return DB::table('artefacts_manufacture_tasks')
            ->join('recipe_step_raw_materials', 'recipe_step_raw_materials.artefact_manufacture_task_id', 'artefacts_manufacture_tasks.id')
            ->join('raw_materials', 'raw_materials.id', 'recipe_step_raw_materials.raw_material_id')
            ->whereNull('raw_materials.deleted_at');
    }
}
