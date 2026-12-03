<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\JobOrder;

use App\Models\Production\JobOrderItem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * INI-633: what one SKO of a job order line costs to make, from its recipe's materials (labour is one of them where
 * it is paid per piece). Null keeps the cost the SKO already has: the line does not run the whole recipe, a material has no cost, or the recipe is so far from the SKO's
 * present cost that the recipe is the one that is wrong (a SKO of 24 whose recipe is per SKO, not per unit).
 */
class GetJobOrderItemRecipeCost
{
    use AsObject;

    public const float MIN_CURRENT_COST_RATIO = 0.5;

    public const float MAX_CURRENT_COST_RATIO = 2;

    public function handle(JobOrderItem $item): ?float
    {
        if (JobOrderItem::repackSources($item->data) || Arr::get($item->data, 'steps')) {
            return null;
        }

        $orgStock = $item->artefact->orgStock;

        $recipe = DB::table('artefacts_manufacture_tasks')
            ->join('recipe_step_raw_materials', 'recipe_step_raw_materials.artefact_manufacture_task_id', 'artefacts_manufacture_tasks.id')
            ->join('raw_materials', 'raw_materials.id', 'recipe_step_raw_materials.raw_material_id')
            ->where('artefacts_manufacture_tasks.artefact_id', $item->artefact_id)
            ->where(fn ($query) => $query->whereNull('raw_materials.org_stock_id')->orWhere('raw_materials.org_stock_id', '!=', $orgStock->id))
            ->selectRaw('sum(recipe_step_raw_materials.quantity_per_unit * raw_materials.unit_cost) as unit_cost')
            ->selectRaw('count(*) filter (where raw_materials.deleted_at is not null or coalesce(raw_materials.unit_cost, 0) <= 0) as number_unpriced')
            ->first();

        $skoCost = round((float) $recipe->unit_cost * $orgStock->packedIn(), 6);
        if ($recipe->number_unpriced > 0 || $skoCost <= 0) {
            return null;
        }

        $currentCost = (float) $orgStock->sku_value ?: (float) $orgStock->lpp_per_sku;
        if ($currentCost > 0 && ($skoCost < $currentCost * self::MIN_CURRENT_COST_RATIO || $skoCost > $currentCost * self::MAX_CURRENT_COST_RATIO)) {
            return null;
        }

        return $skoCost;
    }
}
