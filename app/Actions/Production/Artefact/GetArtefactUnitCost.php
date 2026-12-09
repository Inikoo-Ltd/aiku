<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artefact;

use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Production\Artefact;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\ManufacturePayBand;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * HELP-5159: what one unit of an artefact costs to make. Materials are the recipe lines at today's cost. Labour is,
 * step by step, what was really paid per unit over the last PAID_LOOK_BACK_DAYS (closed job sessions, a combined
 * session through its shares), or the step's target per hour at band 0 where nothing was paid yet. A production that
 * pays nothing through aiku has no labour here: its recipes carry it as a material. Any gap (no materials, a step made
 * in kg without ingredients, a material without a cost, a timed step with neither pay nor target) leaves the cost
 * null, because a missing cost must never read as a high margin.
 */
class GetArtefactUnitCost
{
    use AsObject;

    public const int PAID_LOOK_BACK_DAYS = 90;

    /**
     * @return array{
     *     materials: float, number_materials: int,
     *     steps: array<int, array{name: string, paid: float|null, paid_quantity: float, target: float|null}>,
     *     as_paid: array{labour: float, cost: float|null, gaps: array<int, string>},
     *     at_target: array{labour: float, cost: float|null, gaps: array<int, string>}
     * }
     */
    public function handle(Artefact $artefact): array
    {
        $recipeSteps = $artefact->recipeSteps()->with(['manufactureTask', 'rawMaterials.rawMaterial'])->get();
        $lines       = $recipeSteps->flatMap(fn (ArtefactManufactureTask $step) => $step->rawMaterials);
        $priced      = $lines->filter(fn ($line) => $line->rawMaterial && !$line->rawMaterial->trashed());
        $unpriced    = $lines->count() - $priced->filter(fn ($line) => (float) $line->rawMaterial->unit_cost > 0)->count();
        $materials   = (float) $priced->sum(fn ($line) => (float) $line->quantity_per_unit * (float) $line->rawMaterial->unit_cost);
        $emptyMixes  = $recipeSteps->filter(fn (ArtefactManufactureTask $step) => $step->manufactureTask?->is_recorded_in_kg && $step->rawMaterials->isEmpty());

        $materialGaps = array_values(array_filter([
            $lines->isEmpty() ? __('The recipe has no materials') : null,
            $lines->isNotEmpty() && $emptyMixes->isNotEmpty() ? __('No ingredients on: :steps', ['steps' => $this->names($emptyMixes)]) : null,
            $unpriced > 0 ? trans_choice(':count material has no cost|:count materials have no cost', $unpriced, ['count' => $unpriced]) : null,
        ]));

        $steps = $artefact->production->paysBySpeed() ? $this->labourSteps($artefact, $recipeSteps) : collect();

        return [
            'materials'        => round($materials, 6),
            'number_materials' => $lines->count(),
            'steps'            => $steps->map(fn (array $step) => collect($step)->except('step')->all())->values()->all(),
            'as_paid'          => $this->total($materials, $materialGaps, $steps, true),
            'at_target'        => $this->total($materials, $materialGaps, $steps, false),
        ];
    }

    /**
     * What one outer of a product costs to make: its trade units at their artefact's cost in the product's
     * organisation. An artefact is the trade unit's own, or one linked only to a stock item of the product that holds
     * exactly one of that trade unit (a pack of several is not costed this way). Null when no recipe is linked.
     *
     * @return array{cost: float|null, gaps: array<int, string>, materials: float, labour: float, steps: array<int, array{name: string, cost: float|null}>}|null
     */
    public function forProduct(Product $product, bool $asPaid = true): ?array
    {
        $cost      = 0.0;
        $materials = 0.0;
        $labour    = 0.0;
        $steps     = [];
        $gaps      = [];

        foreach ($product->tradeUnits as $tradeUnit) {
            $artefact = Artefact::where('organisation_id', $product->organisation_id)
                ->where(fn (EloquentBuilder $query) => $query
                    ->where('trade_unit_id', $tradeUnit->id)
                    ->orWhere(fn (EloquentBuilder $query) => $query
                        ->whereNull('trade_unit_id')
                        ->whereIn('org_stock_id', DB::table('model_has_trade_units')
                            ->where('model_type', 'OrgStock')
                            ->where('trade_unit_id', $tradeUnit->id)
                            ->where('quantity', 1)
                            ->whereIn('model_id', DB::table('product_has_org_stocks')->where('product_id', $product->id)->select('org_stock_id'))
                            ->select('model_id'))))
                ->orderByRaw("state = 'active' desc")
                ->orderBy('id')
                ->first();
            if (!$artefact) {
                return null;
            }

            $made     = $this->handle($artefact);
            $unit     = $made[$asPaid ? 'as_paid' : 'at_target'];
            $quantity = (float) $tradeUnit->pivot->quantity;
            $gaps     = [...$gaps, ...$unit['gaps']];
            $cost      += (float) $unit['cost'] * $quantity;
            $materials += $made['materials'] * $quantity;
            $labour    += $unit['labour'] * $quantity;
            foreach ($made['steps'] as $step) {
                $stepCost = $asPaid ? ($step['paid'] ?? $step['target']) : $step['target'];
                $steps[]  = ['name' => $step['name'], 'cost' => $stepCost === null ? null : round($stepCost * $quantity, 6)];
            }
        }

        if ($product->tradeUnits->isEmpty()) {
            return null;
        }

        return [
            'cost'      => $gaps ? null : round($cost, 6),
            'gaps'      => array_values(array_unique($gaps)),
            'materials' => round($materials, 6),
            'labour'    => round($labour, 6),
            'steps'     => $steps,
        ];
    }

    /**
     * @param  Collection<int, ArtefactManufactureTask>  $recipeSteps
     *
     * @return Collection<int, array{step: ArtefactManufactureTask, name: string, paid: float|null, paid_quantity: float, target: float|null}>
     */
    private function labourSteps(Artefact $artefact, Collection $recipeSteps): Collection
    {
        $paid     = $this->paid($artefact);
        $bandZero = (float) ManufacturePayBand::query()->effectiveAt($artefact->production_id, now())->where('code', '0')->value('hourly_rate');

        return $recipeSteps->map(function (ArtefactManufactureTask $step) use ($paid, $bandZero) {
            $units    = (float) ($step->units_per_artefact ?? 1);
            $perHour  = (float) ($step->standard_rate ?? $step->manufactureTask?->standard_rate);
            $work     = $paid->get(ArtefactManufactureTask::key($step->manufacture_task_id, $step->label));
            $quantity = (float) ($work['quantity'] ?? 0);
            $pay      = (float) ($work['pay'] ?? 0);

            return [
                'step'          => $step,
                'name'          => ArtefactManufactureTask::stepName((string) $step->manufactureTask?->name, $step->label),
                'paid'          => $quantity > 0 && $pay > 0 ? round($pay / $quantity * $units, 6) : null,
                'paid_quantity' => $quantity,
                'target'        => $perHour > 0 && $bandZero > 0 ? round($units / $perHour * $bandZero, 6) : null,
            ];
        });
    }

    /**
     * Pay and quantity of the artefact's job work per recipe step, keyed by ArtefactManufactureTask::key. A session
     * with shares counts through them, any rest on its own line; an unresolved left-open session is not paid.
     *
     * @return Collection<string, array{pay: float, quantity: float}>
     */
    private function paid(Artefact $artefact): Collection
    {
        $ofArtefact = fn (Builder $work, string $taskColumn): Builder => $work
            ->join('job_order_item_tasks', 'job_order_item_tasks.id', '=', $taskColumn)
            ->join('job_order_items', 'job_order_items.id', '=', 'job_order_item_tasks.job_order_item_id')
            ->where('job_order_items.artefact_id', $artefact->id)
            ->where('manufacture_task_sessions.state', ManufactureTaskSessionStateEnum::CLOSED)
            ->whereIn('manufacture_task_sessions.activity_type', [ManufactureTaskSessionActivityTypeEnum::PRODUCTION, ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT])
            ->where('manufacture_task_sessions.ended_at', '>=', now()->subDays(self::PAID_LOOK_BACK_DAYS))
            ->where(fn (Builder $query) => $query->whereNull('manufacture_task_sessions.left_open_after_shift_at')->orWhereNotNull('manufacture_task_sessions.shift_end_resolved_at'));

        $shared = DB::table('manufacture_task_session_shares')
            ->groupBy('manufacture_task_session_id')
            ->selectRaw('manufacture_task_session_id, sum(share) as share, sum(quantity_made) as quantity');

        $own = $ofArtefact(DB::table('manufacture_task_sessions'), 'manufacture_task_sessions.job_order_item_task_id')
            ->leftJoinSub($shared, 'shared', 'shared.manufacture_task_session_id', '=', 'manufacture_task_sessions.id')
            ->selectRaw('job_order_item_tasks.manufacture_task_id, job_order_item_tasks.label')
            ->selectRaw('coalesce(manufacture_task_sessions.pay, 0) * greatest(1 - coalesce(shared.share, 0), 0) as pay')
            ->selectRaw('greatest(coalesce(manufacture_task_sessions.quantity_made, 0) - coalesce(shared.quantity, 0), 0) as quantity');

        $shares = $ofArtefact(
            DB::table('manufacture_task_sessions')->join('manufacture_task_session_shares', 'manufacture_task_session_shares.manufacture_task_session_id', '=', 'manufacture_task_sessions.id'),
            'manufacture_task_session_shares.job_order_item_task_id'
        )
            ->selectRaw('job_order_item_tasks.manufacture_task_id, job_order_item_tasks.label')
            ->selectRaw('coalesce(manufacture_task_sessions.pay, 0) * manufacture_task_session_shares.share as pay')
            ->selectRaw('manufacture_task_session_shares.quantity_made as quantity');

        return $own->unionAll($shares)->get()
            ->groupBy(fn (object $work) => ArtefactManufactureTask::key($work->manufacture_task_id, $work->label))
            ->map(fn (Collection $work) => ['pay' => (float) $work->sum('pay'), 'quantity' => (float) $work->sum('quantity')]);
    }

    /**
     * Labour as paid takes each step's pay, or its target where nothing was paid; at target takes targets only.
     *
     * @param  array<int, string>  $materialGaps
     * @param  Collection<int, array{step: ArtefactManufactureTask, name: string, paid: float|null, paid_quantity: float, target: float|null}>  $steps
     *
     * @return array{labour: float, cost: float|null, gaps: array<int, string>}
     */
    private function total(float $materials, array $materialGaps, Collection $steps, bool $asPaid): array
    {
        $labour  = (float) $steps->sum(fn (array $step) => $asPaid ? ($step['paid'] ?? $step['target']) : $step['target']);
        $missing = $steps->filter(fn (array $step) => ($asPaid ? ($step['paid'] ?? $step['target']) : $step['target']) === null && !$step['step']->manufactureTask?->is_quantity_only);
        $gaps    = $materialGaps;

        if ($missing->isNotEmpty()) {
            $gaps[] = $asPaid
                ? __('No pay recorded and no target on: :steps', ['steps' => $this->names($missing->pluck('step'))])
                : __('No target on: :steps', ['steps' => $this->names($missing->pluck('step'))]);
        }

        return ['labour' => round($labour, 6), 'cost' => $gaps ? null : round($materials + $labour, 6), 'gaps' => $gaps];
    }

    /**
     * @param  Collection<int, ArtefactManufactureTask>  $steps
     */
    private function names(Collection $steps): string
    {
        return $steps->map(fn (ArtefactManufactureTask $step) => ArtefactManufactureTask::stepName((string) $step->manufactureTask?->name, $step->label))->implode(', ');
    }
}
