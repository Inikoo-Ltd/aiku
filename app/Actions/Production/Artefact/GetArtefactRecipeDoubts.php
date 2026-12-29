<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artefact;

use App\Actions\Production\Artefact\UI\IndexArtefacts;
use App\Actions\Production\JobOrder\GetJobOrderItemRecipeCost;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Production\Artefact;
use App\Models\Production\JobOrderItem;
use App\Models\Production\Production;
use App\Models\Production\RawMaterial;
use App\Models\SysAdmin\User;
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
 *
 * Someone can say the quantities are right (ConfirmArtefactRecipeQuantities): the doubts stay quiet until the quantities or the pack change.
 *
 * @phpstan-type Doubts array{per_pack: array{packed_in: int, sibling: string}|null, high_cost: array{materials: float, stock: float}|null, confirmed: array{by: string|null, at: string}|null}
 */
class GetArtefactRecipeDoubts
{
    use AsObject;

    public const string CONFIRMED_KEY = 'recipe_quantities_confirmed';

    private const float PACK_RATIO_TOLERANCE = 0.1;

    /**
     * @param  Collection<int, float>|null  $quantities  units of each raw material one artefact would use, by raw material id; null checks the saved recipe
     *
     * @return Doubts
     */
    public function handle(Artefact $artefact, ?Collection $quantities = null): array
    {
        $recipe             = $this->recipe($artefact);
        $recipe->quantities = $quantities ?? $recipe->quantities;

        $siblings = $artefact->artefact_family_id
            ? $this->recipes(fn (Builder $query) => $query->where('artefacts.artefact_family_id', $artefact->artefact_family_id))
            : collect();

        return $this->doubts($recipe, $siblings, $this->materials($recipe->quantities->keys()));
    }

    /**
     * The active artefacts of a production, organisation, group, department or family whose recipe has to be checked, by artefact id.
     *
     * @return Collection<int, Doubts>
     */
    public function toCheck(string $column, int $id): Collection
    {
        $recipes = $this->recipes(fn (Builder $query) => $query
            ->where("artefacts.$column", $id)
            ->orWhereIn('artefacts.artefact_family_id', fn (Builder $families) => $families
                ->select('artefact_family_id')->from('artefacts')->where($column, $id)->whereNotNull('artefact_family_id')));

        $materials = $this->materials($recipes->flatMap(fn (object $recipe) => $recipe->quantities->keys())->unique());
        $families  = $recipes->groupBy(fn (object $recipe) => $recipe->artefact_family_id ?? 'none', true);

        return $recipes
            ->where($column, $id)
            ->map(fn (object $recipe) => $this->doubts($recipe, $recipe->artefact_family_id ? $families[$recipe->artefact_family_id] : collect(), $materials))
            ->filter(fn (array $doubts) => $doubts['per_pack'] || $doubts['high_cost']);
    }

    /**
     * What the dashboards show: how many recipes to check, how many of them are on an open job, and where to fix them.
     *
     * @return array{production: string, number: int, number_on_open_jobs: int, route: array{name: string, parameters: array<string, string>}|null}
     */
    public function forProduction(Production $production, User $user): array
    {
        $artefactIds = $this->toCheck('production_id', $production->id)->keys();

        return [
            'production'          => $production->name,
            'number'              => $artefactIds->count(),
            'number_on_open_jobs' => JobOrderItem::whereIn('artefact_id', $artefactIds)
                ->whereHas('jobOrder', fn ($query) => $query->whereIn('state', JobOrderStateEnum::open()))
                ->distinct()
                ->count('artefact_id'),
            'route'               => IndexArtefacts::canSeeProductionArtefacts($user, $production) ? [
                'name'       => 'grp.org.productions.show.crafts.artefacts.index',
                'parameters' => ['organisation' => $production->organisation->slug, 'production' => $production->slug, 'artefacts_elements[recipe]' => 'to_check'],
            ] : null,
        ];
    }

    /**
     * What was confirmed: it no longer matches once a quantity, a raw material or the pack size changes.
     */
    public function signature(Artefact $artefact): string
    {
        return $this->signatureOf($this->recipe($artefact));
    }

    private function signatureOf(object $recipe): string
    {
        return md5(json_encode([
            $recipe->packed_in,
            $recipe->quantities->sortKeys()->map(fn (float $quantity) => number_format($quantity, 6, '.', ''))->all(),
        ]));
    }

    /**
     * @param  Collection<int, object>  $family  recipes of the same family
     * @param  Collection<int, RawMaterial>  $materials
     *
     * @return Doubts
     */
    private function doubts(object $recipe, Collection $family, Collection $materials): array
    {
        $doubts = [
            'per_pack'  => $this->perPack($recipe, $family),
            'high_cost' => $this->highCost($recipe, $materials),
            'confirmed' => null,
        ];

        if (($doubts['per_pack'] || $doubts['high_cost']) && $recipe->confirmed && $recipe->confirmed['signature'] === $this->signatureOf($recipe)) {
            return ['per_pack' => null, 'high_cost' => null, 'confirmed' => ['by' => $recipe->confirmed['by'], 'at' => $recipe->confirmed['at']]];
        }

        return $doubts;
    }

    /**
     * @param  Collection<int, object>  $family
     *
     * @return array{packed_in: int, sibling: string}|null
     */
    private function perPack(object $recipe, Collection $family): ?array
    {
        if ($recipe->packed_in === 1) {
            return null;
        }

        $sibling = $family->first(function (object $sibling) use ($recipe) {
            if ($sibling->id === $recipe->id || $sibling->packed_in !== $recipe->packed_in) {
                return false;
            }
            $shared = $sibling->quantities->intersectByKeys($recipe->quantities);

            return $shared
                ->filter(fn (float $quantity, int $id) => $quantity > 0 && abs($recipe->quantities[$id] / $quantity / $recipe->packed_in - 1) <= self::PACK_RATIO_TOLERANCE)
                ->count() * 2 > $shared->count();
        });

        return $sibling ? ['packed_in' => $recipe->packed_in, 'sibling' => $sibling->code] : null;
    }

    /**
     * @param  Collection<int, RawMaterial>  $materials
     *
     * @return array{materials: float, stock: float}|null
     */
    private function highCost(object $recipe, Collection $materials): ?array
    {
        if ($recipe->stock <= 0) {
            return null;
        }

        $cost = $recipe->quantities
            ->filter(fn (float $quantity, int $id) => isset($materials[$id]) && ($materials[$id]->org_stock_id === null || $materials[$id]->org_stock_id !== $recipe->org_stock_id))
            ->map(fn (float $quantity, int $id) => $quantity * (float) $materials[$id]->unit_cost)
            ->sum();

        return $cost > $recipe->stock * GetJobOrderItemRecipeCost::MAX_CURRENT_COST_RATIO
            ? ['materials' => round($cost, 4), 'stock' => round($recipe->stock, 4)]
            : null;
    }

    /**
     * @param  Collection<int, int>  $ids
     *
     * @return Collection<int, RawMaterial>
     */
    private function materials(Collection $ids): Collection
    {
        return RawMaterial::whereIn('id', $ids)->get(['id', 'unit_cost', 'org_stock_id'])->keyBy('id');
    }

    private function recipe(Artefact $artefact): object
    {
        return $this->load(fn (Builder $query) => $query->where('artefacts.id', $artefact->id))->first();
    }

    /**
     * @return Collection<int, object>
     */
    private function recipes(callable $scope): Collection
    {
        return $this->load(fn (Builder $query) => $query->where('artefacts.state', ArtefactStateEnum::ACTIVE->value)->where($scope))
            ->filter(fn (object $recipe) => $recipe->quantities->isNotEmpty());
    }

    /**
     * @return Collection<int, object>
     */
    private function load(callable $scope): Collection
    {
        return DB::table('artefacts')
            ->leftJoin('org_stocks', 'org_stocks.id', 'artefacts.org_stock_id')
            ->leftJoin('artefacts_manufacture_tasks', 'artefacts_manufacture_tasks.artefact_id', 'artefacts.id')
            ->leftJoin('recipe_step_raw_materials', 'recipe_step_raw_materials.artefact_manufacture_task_id', 'artefacts_manufacture_tasks.id')
            ->leftJoin('raw_materials', fn ($join) => $join->on('raw_materials.id', 'recipe_step_raw_materials.raw_material_id')->whereNull('raw_materials.deleted_at'))
            ->whereNull('artefacts.deleted_at')
            ->tap($scope)
            ->orderBy('artefacts.code')
            ->orderBy('artefacts.id')
            ->select([
                'artefacts.id', 'artefacts.code', 'artefacts.group_id', 'artefacts.organisation_id', 'artefacts.production_id',
                'artefacts.artefact_department_id', 'artefacts.artefact_family_id', 'artefacts.org_stock_id',
                'org_stocks.packed_in', 'org_stocks.sku_value', 'org_stocks.lpp_per_sku',
                'raw_materials.id as raw_material_id', 'recipe_step_raw_materials.quantity_per_unit',
            ])
            ->selectRaw("artefacts.data->'".self::CONFIRMED_KEY."' as confirmed")
            ->get()
            ->groupBy('id')
            ->map(function (Collection $lines) {
                $recipe             = $lines->first();
                $recipe->packed_in  = max(1, (int) $recipe->packed_in);
                $recipe->stock      = ((float) $recipe->sku_value ?: (float) $recipe->lpp_per_sku) / $recipe->packed_in;
                $recipe->confirmed  = $recipe->confirmed ? json_decode($recipe->confirmed, true) : null;
                $recipe->quantities = $lines->whereNotNull('raw_material_id')
                    ->groupBy('raw_material_id')
                    ->map(fn (Collection $used) => (float) $used->sum('quantity_per_unit'));

                return $recipe;
            });
    }
}
