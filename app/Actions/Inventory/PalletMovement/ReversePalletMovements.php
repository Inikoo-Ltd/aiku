<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\PalletMovement;

use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Models\Inventory\OrgStockMovement;
use App\Models\Inventory\PalletMovement;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsAction;

class ReversePalletMovements
{
    use AsAction;

    public function handle(Model $parent, ?int $userId = null): int
    {
        $movements = PalletMovement::where('parent_type', class_basename($parent))
            ->where('parent_id', $parent->getKey())
            ->whereNull('reversed_by_id')
            ->where('type', '!=', PalletMovementTypeEnum::REVERSAL)
            ->with('orgStock')
            ->get();

        foreach ($movements as $movement) {
            $reversal = StorePalletMovement::run(
                $movement->orgStock,
                PalletMovementTypeEnum::REVERSAL,
                -$movement->quantity,
                $parent,
                [
                    'user_id'     => $userId,
                    'note'        => $movement->type->label(),
                    'location_id' => $movement->org_stock_movement_id ? OrgStockMovement::whereKey($movement->org_stock_movement_id)->value('location_id') : null,
                ],
                [
                    'floating'     => -$movement->floating_delta,
                    'in_use'       => -$movement->in_use_delta,
                    'broken'       => -$movement->broken_delta,
                    'off_property' => -$movement->off_property,
                ]
            );
            $movement->update(['reversed_by_id' => $reversal->id]);
            $reversal->update(['reversed_by_id' => $reversal->id]);
        }

        return $movements->count();
    }
}
