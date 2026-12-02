<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\PalletMovement;

use App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement;
use Illuminate\Validation\ValidationException;
use App\Models\Inventory\OrgStockMovement;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\PalletMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class StorePalletMovement
{
    use AsAction;

    /**
     * @param array{floating: int, in_use: int, broken: int, off_property: int}|null $deltas
     * @param array{amount?: float|null, note?: string|null, user_id?: int|null, from?: string|null, date?: mixed, location_id?: int|null} $extra
     */
    public function handle(OrgStock $pallet, PalletMovementTypeEnum $type, int $quantity, ?Model $parent = null, array $extra = [], ?array $deltas = null): PalletMovement
    {
        $deltas ??= $type->deltas($quantity, Arr::get($extra, 'from'));

        return DB::transaction(function () use ($pallet, $type, $quantity, $parent, $extra, $deltas) {
            $orgStockMovementId = null;
            if ($deltas['floating'] !== 0) {
                $orgStockMovementId = $this->moveSkoStock($pallet, $type, $deltas['floating'], $parent, Arr::get($extra, 'user_id'), Arr::get($extra, 'location_id'), $extra)?->id;
            }

            return PalletMovement::create([
                'group_id'              => $pallet->group_id,
                'organisation_id'       => $pallet->organisation_id,
                'org_stock_id'          => $pallet->id,
                'type'                  => $type,
                'date'                  => Arr::get($extra, 'date') ?? now(),
                'quantity'              => $quantity,
                'floating_delta'        => $deltas['floating'],
                'in_use_delta'          => $deltas['in_use'],
                'broken_delta'          => $deltas['broken'],
                'off_property'          => $deltas['off_property'],
                'amount'                => Arr::get($extra, 'amount'),
                'note'                  => Arr::get($extra, 'note'),
                'user_id'               => Arr::get($extra, 'user_id'),
                'parent_type'           => $parent ? class_basename($parent) : null,
                'parent_id'             => $parent?->getKey(),
                'org_stock_movement_id' => $orgStockMovementId,
            ]);
        });
    }

    /**
     * A pallet type with no location keeps the ledger row without moving stock, so it never blocks a dispatch or a receive;
     * the next count of that type puts the empty pallets right.
     */
    private function moveSkoStock(OrgStock $pallet, PalletMovementTypeEnum $type, int $floatingDelta, ?Model $parent, ?int $userId, ?int $locationId, array $extra = []): ?OrgStockMovement
    {
        $locationOrgStock = LocationOrgStock::where('org_stock_id', $pallet->id)
            ->when($locationId, fn ($query) => $query->orderByRaw('location_id = ? desc', [$locationId]))
            ->orderByDesc('quantity')->orderBy('id')
            ->first();
        if (!$locationOrgStock) {
            if (Arr::get($extra, 'strict')) {
                throw ValidationException::withMessages([
                    'org_stock_id' => __('The pallet :code has no location: add it to a location first.', ['code' => $pallet->code]),
                ]);
            }

            return null;
        }

        $movementType = match (true) {
            $type === PalletMovementTypeEnum::COUNT => $floatingDelta > 0 ? OrgStockMovementTypeEnum::FOUND : OrgStockMovementTypeEnum::WRITE_OFF,
            $floatingDelta > 0                      => OrgStockMovementTypeEnum::RETURN_CONSUMPTION,
            default                                 => OrgStockMovementTypeEnum::CONSUMPTION,
        };

        $reason = $type === PalletMovementTypeEnum::COUNT
            ? ($floatingDelta > 0 ? OrgStockMovementReasonEnum::COUNT_GAIN : OrgStockMovementReasonEnum::COUNT_SHORT)
            : OrgStockMovementReasonEnum::INTERNAL_USE;

        return StoreOrgStockMovement::make()->action($pallet, $locationOrgStock->location, [
            'type'     => $movementType,
            'quantity' => $floatingDelta,
            'reason'   => $reason,
            'user_id'  => $userId,
            'note'     => trim(__('Pallet ledger').': '.$type->label().($parent ? ' '.class_basename($parent).' '.($parent->reference ?? $parent->getKey()) : '')),
        ]);
    }
}
