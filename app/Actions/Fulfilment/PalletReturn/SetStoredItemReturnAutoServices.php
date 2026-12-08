<?php

/*
 * author Arya Permana - Kirin
 * created on 15-05-2025-13h-09m
 * GitHub: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Fulfilment\WithSetAutoServices;
use App\Actions\OrgAction;
use App\Enums\Fulfilment\StoredItemAuditDelta\StoredItemAuditDeltaStateEnum;
use App\Enums\Fulfilment\StoredItemMovement\StoredItemMovementTypeEnum;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SetStoredItemReturnAutoServices extends OrgAction
{
    use WithSetAutoServices;

    /**
     * @throws \Throwable
     */
    public function handle(PalletReturn $palletReturn, $isPicking = false, $debug = false): PalletReturn
    {
        $quantityColumn = $isPicking ? 'quantity_picked' : 'quantity_ordered';

        $autoServices = $palletReturn->fulfilment->shop->services()
            ->where('auto_assign_trigger', 'PalletReturn')
            ->whereIn('auto_assign_subject', ['Pallet', 'StoredItem'])
            ->where('is_auto_assign', true)->get();

        $palletServices = $autoServices->where('auto_assign_subject', 'Pallet');
        $wholePallets   = $this->getWholePallets($palletReturn, $quantityColumn, $palletServices->pluck('auto_assign_subject_type')->filter()->all());

        $this->processAutoServices(
            $palletReturn,
            $palletServices,
            $wholePallets->countBy('type')->all(),
            $debug
        );

        $storedItemServices = $autoServices->where('auto_assign_subject', 'StoredItem');
        $quantities         = $this->getQuantities($palletReturn, $quantityColumn, $wholePallets->pluck('id')->all());

        if (!$storedItemServices->contains('auto_assign_subject_type', 'carton')) {
            $quantities['piece'] = $quantities['total'];
        }

        return $this->processAutoServices($palletReturn, $storedItemServices, $quantities, $debug);
    }

    /**
     * Pallets the return empties are charged as whole pallets, not as picks. What was on the pallet before this
     * return started picking is its current quantity with every movement since then added back, other returns'
     * picks included. A pallet whose stock was never audited is not trusted, as picking it resets its quantity, and a
     * pallet type the shop has no pallet charge for stays charged as picks, as does a pallet in a fulfilment picking
     * location, which is a pick face emptied unit by unit rather than a pallet leaving
     *
     * @param  array<string>  $chargedPalletTypes
     * @return Collection<int, object{id: int, type: string}>
     */
    public function getWholePallets(PalletReturn $palletReturn, string $quantityColumn, array $chargedPalletTypes): Collection
    {
        if (!$chargedPalletTypes) {
            return collect();
        }

        $takenByThisReturn = DB::table('pallet_return_items')
            ->where('pallet_return_id', $palletReturn->id)
            ->where('type', 'StoredItem')
            ->groupBy('pallet_stored_item_id')
            ->selectRaw("pallet_stored_item_id, sum(coalesce($quantityColumn, 0)) as taken");

        $movedSinceThisReturnStartedPicking = '(select coalesce(sum(movements.quantity), 0) from stored_item_movements movements
            where movements.pallet_id = pallet_stored_items.pallet_id and movements.stored_item_id = pallet_stored_items.stored_item_id
            and movements.type not in (?, ?)
            and movements.moved_at >= (select min(own.moved_at) from stored_item_movements own where own.pallet_return_id = ?
                and own.pallet_id = pallet_stored_items.pallet_id and own.stored_item_id = pallet_stored_items.stored_item_id))';

        $isAudited = 'exists (select 1 from stored_item_audit_deltas deltas where deltas.pallet_id = pallet_stored_items.pallet_id
            and deltas.stored_item_id = pallet_stored_items.stored_item_id and deltas.state = ?)';

        return DB::table('pallets')
            ->join('pallet_stored_items', 'pallet_stored_items.pallet_id', '=', 'pallets.id')
            ->leftJoinSub($takenByThisReturn, 'taken_by_this_return', 'taken_by_this_return.pallet_stored_item_id', '=', 'pallet_stored_items.id')
            ->whereIn('pallets.id', DB::table('pallet_return_items')
                ->where('pallet_return_id', $palletReturn->id)
                ->where('type', 'StoredItem')
                ->select('pallet_id'))
            ->whereIn('pallets.type', $chargedPalletTypes)
            ->where(fn ($query) => $query->whereNull('pallets.location_id')->orWhereNotIn('pallets.location_id', DB::table('locations')->where('is_fulfilment_picking', true)->select('id')))
            ->groupBy('pallets.id', 'pallets.type')
            ->havingRaw(
                "bool_and(coalesce(pallet_stored_items.quantity, 0) - $movedSinceThisReturnStartedPicking - coalesce(taken_by_this_return.taken, 0) <= 0)",
                [StoredItemMovementTypeEnum::AUDIT_ADDITION->value, StoredItemMovementTypeEnum::AUDIT_SUBTRACTION->value, $palletReturn->id]
            )
            ->havingRaw("bool_and($isAudited)", [StoredItemAuditDeltaStateEnum::COMPLETED->value])
            ->havingRaw('sum(coalesce(taken_by_this_return.taken, 0)) > 0')
            ->select('pallets.id', 'pallets.type')
            ->get();
    }

    /**
     * Full cartons are counted per stored item, so a carton split across two pallets still counts as one
     *
     * @param  array<int>  $excludedPalletIds
     * @return array{piece: int, carton: int, total: int}
     */
    public function getQuantities(PalletReturn $palletReturn, string $quantityColumn, array $excludedPalletIds = []): array
    {
        $rows = DB::table('pallet_return_items')
            ->join('stored_items', 'stored_items.id', '=', 'pallet_return_items.stored_item_id')
            ->where('pallet_return_items.pallet_return_id', $palletReturn->id)
            ->where('pallet_return_items.type', 'StoredItem')
            ->whereNotIn('pallet_return_items.pallet_id', $excludedPalletIds)
            ->groupBy('stored_items.id', 'stored_items.units_per_carton')
            ->selectRaw("stored_items.units_per_carton, sum(pallet_return_items.$quantityColumn) as quantity")
            ->get();

        $quantities = ['piece' => 0, 'carton' => 0, 'total' => 0];
        foreach ($rows as $row) {
            $quantity = (int) $row->quantity;
            $cartons  = $row->units_per_carton ? intdiv($quantity, $row->units_per_carton) : 0;

            $quantities['carton'] += $cartons;
            $quantities['piece']  += $quantity - $cartons * (int) $row->units_per_carton;
            $quantities['total']  += $quantity;
        }

        return $quantities;
    }
}
