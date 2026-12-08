<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 20:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artefact;

use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\Production\ArtefactManufactureTask;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * HELP-5140: recipe steps never worked in Aiku (no session that was not voided) and with no target, on products and steps
 * not already paid as development. Imported products came in active with no history, so their first runs are flagged for
 * the production manager to switch to development. Sessions only start in Sep 2026, so a step with a target is work known
 * from before Aiku and is not flagged (awa, Dec 2026: 78 products on open jobs never worked in Aiku, 3 of them with no
 * target). Steps paid by the hour are left out: they cannot be put in development.
 */
class GetFirstTimeRecipeSteps
{
    use AsObject;

    /**
     * @param  array<int, int>|Collection<int, int>  $artefactIds
     *
     * @return Collection<int, Collection<int, ArtefactManufactureTask>> keyed by artefact id
     */
    public function handle(array|Collection $artefactIds): Collection
    {
        $artefactIds = collect($artefactIds)->filter()->unique()->values();
        if ($artefactIds->isEmpty()) {
            return collect();
        }

        return ArtefactManufactureTask::query()
            ->with('manufactureTask')
            ->whereIn('artefacts_manufacture_tasks.artefact_id', $artefactIds)
            ->where('artefacts_manufacture_tasks.is_in_development', false)
            ->whereNull('artefacts_manufacture_tasks.standard_rate')
            ->whereHas('manufactureTask', fn ($query) => $query->where('is_piece_rate', true))
            ->whereHas('artefact', fn ($query) => $query->where('is_in_development', false)->whereNotIn('state', array_map(fn (ArtefactStateEnum $state) => $state->value, ArtefactStateEnum::beforeLaunch())))
            ->whereRaw(self::neverWorkedSql('artefacts_manufacture_tasks.id'))
            ->orderBy('artefacts_manufacture_tasks.position')
            ->get()
            ->groupBy('artefact_id');
    }

    public static function neverWorkedSql(string $stepIdColumn): string
    {
        return "not exists(select 1 from job_order_item_tasks join manufacture_task_sessions on manufacture_task_sessions.job_order_item_task_id = job_order_item_tasks.id where job_order_item_tasks.artefact_manufacture_task_id = $stepIdColumn and manufacture_task_sessions.state != '".ManufactureTaskSessionStateEnum::VOIDED->value."')";
    }

    /**
     * True when the product has a step that handle() would return, for a board that lists many lines in one query.
     */
    public static function artefactHasOneSql(string $artefactIdColumn): string
    {
        $beforeLaunch = collect(ArtefactStateEnum::beforeLaunch())->map(fn (ArtefactStateEnum $state) => "'$state->value'")->implode(', ');

        return "exists(select 1 from artefacts_manufacture_tasks as first_steps"
            ." join manufacture_tasks as first_tasks on first_tasks.id = first_steps.manufacture_task_id"
            ." join artefacts as first_artefacts on first_artefacts.id = first_steps.artefact_id"
            ." where first_steps.artefact_id = $artefactIdColumn and not first_steps.is_in_development and first_steps.standard_rate is null and first_tasks.is_piece_rate"
            ." and not first_artefacts.is_in_development and first_artefacts.state not in ($beforeLaunch)"
            ." and ".self::neverWorkedSql('first_steps.id').")";
    }
}
