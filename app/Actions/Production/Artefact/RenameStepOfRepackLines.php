<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artefact;

use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\Artefact;
use App\Models\Production\JobOrderItem;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Lines that run only some steps hold them by key (JobOrderItem::runsStep), on the open job and on the To Produce
 * line it comes from, so both follow a step given another label (INI-620).
 */
class RenameStepOfRepackLines
{
    use AsObject;

    /**
     * @param  array<string, string>  $newKeys  new step key by the key it had
     */
    public function handle(Artefact $artefact, array $newKeys): void
    {
        if (!$newKeys) {
            return;
        }

        $rename = fn (array $repack) => array_merge($repack, [
            'steps' => array_map(fn (string $key) => $newKeys[$key] ?? $key, $repack['steps']),
        ]);

        DB::transaction(function () use ($artefact, $rename) {
            JobOrderItem::where('artefact_id', $artefact->id)
                ->whereNotNull('data->steps')
                ->whereHas('jobOrder', fn ($query) => $query->whereIn('state', JobOrderStateEnum::open()))
                ->lockForUpdate()
                ->get()
                ->each(fn (JobOrderItem $jobOrderItem) => $jobOrderItem->update(['data' => $rename($jobOrderItem->data)]));

            PartnerShoppingListItem::where('org_stock_id', $artefact->org_stock_id)
                ->whereNotNull('repack->steps')
                ->where('state', ShoppingListItemStateEnum::OPEN)
                ->lockForUpdate()
                ->get()
                ->each(fn (PartnerShoppingListItem $line) => $line->update(['repack' => $rename($line->repack)]));
        });
    }
}
