<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 02 Dec 2024 20:55:09 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock;

use App\Actions\Goods\TradeUnit\Hydrators\TradeUnitsHydrateOrgStocks;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Goods\TradeUnit\SetTradeUnitStatus;
use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateCurrentSupplierSkuCost;
use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydratePackedIn;
use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateSkuValue;
use App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement;
use App\Actions\Traits\ModelHydrateSingleTradeUnits;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Actions\Tasks\StoreStaffTask;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\OrgStock;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class SyncOrgStockTradeUnits
{
    use AsAction;

    /**
     * The pivot quantity is the meaning of every stored stock count: comparing before
     * writing lets callers guard locations whose numbers are about to be re-meant.
     */
    public static function pivotChanges(OrgStock $orgStock, array $tradeUnitsData): bool
    {
        $currentPivot = $orgStock->tradeUnits()
            ->pluck('model_has_trade_units.quantity', 'trade_units.id')
            ->map(fn ($quantity) => (float) $quantity)
            ->sortKeys();

        $newPivot = collect($tradeUnitsData)
            ->map(fn ($pivotData) => (float) $pivotData['quantity'])
            ->sortKeys();

        return $currentPivot->toArray() != $newPivot->toArray();
    }

    /**
     * Delivery lines store units and show SKOs through the packing, so changing the packing while a delivery
     * is still to be put away silently re-means it (HELP-4506: 360 glasses of a twin set shown as 360 SKOs).
     * Those lines have to be put away before the packing changes.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function ensureNoDeliveryStillToPlace(OrgStock $orgStock, array $tradeUnitsData): void
    {
        if (!self::pivotChanges($orgStock, $tradeUnitsData)) {
            return;
        }

        $references = StockDelivery::whereNotIn('state', [
            StockDeliveryStateEnum::PLACED,
            StockDeliveryStateEnum::CANCELLED,
            StockDeliveryStateEnum::NOT_RECEIVED,
        ])->whereHas(
            'items',
            fn ($query) => $query->where('org_stock_id', $orgStock->id)->whereNotIn('state', [
                StockDeliveryItemStateEnum::PLACED,
                StockDeliveryItemStateEnum::CANCELLED,
                StockDeliveryItemStateEnum::NOT_RECEIVED,
            ])
        )->pluck('reference');

        if ($references->isNotEmpty()) {
            throw ValidationException::withMessages([
                'trade_units' => __(
                    'The packing of :code cannot change while it is on deliveries not yet put away (:deliveries): their quantities would be counted in the new packing. Put those deliveries away, or cancel their lines for this SKO, first.',
                    ['code' => $orgStock->code, 'deliveries' => $references->implode(', ')]
                ),
            ]);
        }
    }

    /**
     * Physical pieces on the shelf don't move when the packing is redeclared, so the count
     * converts by old/new pack size. Only defined where both sides are a real packing under
     * the same rule the packed_in hydrators use: a single trade unit with a clean integer
     * quantity between 1 and 50000 — anything else is "packing unknown" and must be counted.
     */
    public static function conversionRatio(OrgStock $orgStock, array $tradeUnitsData): ?float
    {
        $currentPivot = $orgStock->tradeUnits()->pluck('model_has_trade_units.quantity', 'trade_units.id');
        $newPivot     = collect($tradeUnitsData)->map(fn ($pivotData) => (float) $pivotData['quantity']);

        if ($currentPivot->count() !== 1 || $newPivot->count() !== 1
            || (int) $currentPivot->keys()->first() !== (int) $newPivot->keys()->first()
        ) {
            return null;
        }

        $oldPackSize = (float) $currentPivot->first();
        $newPackSize = (float) $newPivot->first();

        foreach ([$oldPackSize, $newPackSize] as $packSize) {
            if (floor($packSize) != $packSize || $packSize <= 0 || $packSize > 50000) {
                return null;
            }
        }

        return $oldPackSize !== $newPackSize ? $oldPackSize / $newPackSize : null;
    }

    /**
     * Converting keeps the money and divides the counts, so the value per unit stays where it was.
     * When that value already prices the new pack while the packing said 1 (the shelf was counted
     * in boxes), converting makes each SKO worth N boxes: BLDB-04 in SK went from €8.33 to €916.66
     * a box on 27 Nov 2026 (HELP-5221). The other organisations holding the same trade unit tell
     * which reading is right: refuse the conversion when it leaves the unit cost over 3× away from
     * theirs while keeping the counts would bring it in line.
     */
    public static function conversionMisvalues(OrgStock $orgStock, array $tradeUnitsData): bool
    {
        if (!self::conversionRatio($orgStock, $tradeUnitsData)) {
            return false;
        }

        $tradeUnitId = (int) array_key_first($tradeUnitsData);
        $oldPackSize = (float) $orgStock->tradeUnits()->first()->pivot->quantity;
        $newPackSize = (float) $tradeUnitsData[$tradeUnitId]['quantity'];
        $skuCost     = self::skuCostInGroupCurrency($orgStock);

        $otherUnitCosts = OrgStock::where('id', '!=', $orgStock->id)
            ->whereHas('tradeUnits', fn ($query) => $query->where('trade_units.id', $tradeUnitId))
            ->with(['tradeUnits', 'organisation.currency', 'organisation.group.currency'])
            ->get()
            ->filter(fn (OrgStock $other) => $other->tradeUnits->count() === 1)
            ->map(fn (OrgStock $other) => ($cost = self::skuCostInGroupCurrency($other)) ? $cost / (float) $other->tradeUnits->first()->pivot->quantity : null)
            ->filter();

        if (!$skuCost || $otherUnitCosts->isEmpty()) {
            return false;
        }

        $reference      = (float) $otherUnitCosts->median();
        $isOff          = fn (float $unitCost) => $unitCost > $reference * 3 || $unitCost < $reference / 3;
        $convertedUnit  = $skuCost / $oldPackSize;
        $keptUnit       = $skuCost / $newPackSize;

        return $isOff($convertedUnit) && !$isOff($keptUnit);
    }

    private static function skuCostInGroupCurrency(OrgStock $orgStock): ?float
    {
        $cost = collect([$orgStock->sku_value, $orgStock->lpp_per_sku, $orgStock->current_supplier_sku_cost])
            ->map(fn ($value) => (float) $value)
            ->first(fn (float $value) => $value > 0);

        $rate = $cost ? GetCurrencyExchange::make()->cachedOrStored($orgStock->organisation->currency, $orgStock->organisation->group->currency) : null;

        return $rate ? $cost * $rate : null;
    }

    /**
     * A pivot change re-means every stored location count. Unless a person chose 'keep', a
     * packing that converts arithmetically has its counts rescaled as zero-valued UOM audit
     * movements (the shelf and its value do not move, only the counting unit), keeping them as
     * trustworthy as they were. System callers (supplier product upload, repairs) pass no
     * strategy: keeping their counts left the stock valued at the old pack price once someone
     * recounted it in the new unit (HELP-4868). Otherwise the numbers stay and stocked locations lose their
     * audited status until someone counts the shelf again. A conversion that would leave the SKO valued far
     * from the other organisations (conversionMisvalues) is refused when a person asked for it, and kept
     * instead of converted for system callers, so no caller can multiply the value per SKO (HELP-5221).
     */
    public function handle(OrgStock $orgStock, array $tradeUnitsData, ?string $stockStrategy = null, ?int $userId = null): OrgStock
    {
        $stockedLocations = $orgStock->locationOrgStocks()->where('quantity', '!=', 0)->with('location')->get();

        $packingChanges          = self::pivotChanges($orgStock, $tradeUnitsData);
        $reMeansStockedLocations = $stockedLocations->isNotEmpty() && $packingChanges;

        $conversionRatio = $reMeansStockedLocations && $stockStrategy !== 'keep'
            ? self::conversionRatio($orgStock, $tradeUnitsData)
            : null;

        if ($conversionRatio && self::conversionMisvalues($orgStock, $tradeUnitsData)) {
            if ($stockStrategy === 'convert') {
                throw ValidationException::withMessages([
                    'stock_strategy' => __(
                        'Converting would value each :code SKO at :times times its current value, far from what the other organisations pay for the same item: the counts already look like they are in the new packing. Keep the counts instead.',
                        ['code' => $orgStock->code, 'times' => round(1 / $conversionRatio, 2)]
                    ),
                ]);
            }
            $conversionRatio = null;
        }

        DB::transaction(function () use ($orgStock, $tradeUnitsData, $reMeansStockedLocations, $stockedLocations, $conversionRatio, $userId) {
            $orgStock->tradeUnits()->sync($tradeUnitsData);

            if (!$reMeansStockedLocations) {
                return;
            }

            if (!$conversionRatio) {
                $orgStock->locationOrgStocks()
                    ->where('quantity', '!=', 0)
                    ->update(['audited_at' => null, 'is_low_stock_checked' => false]);

                return;
            }

            foreach ($stockedLocations as $locationOrgStock) {
                $convertedQuantity = round($locationOrgStock->quantity * $conversionRatio, 3);
                StoreOrgStockMovement::make()->action($orgStock, $locationOrgStock->location, [
                    'quantity'         => $convertedQuantity - $locationOrgStock->quantity,
                    'audited_quantity' => $convertedQuantity,
                    'type'             => OrgStockMovementTypeEnum::AUDIT,
                    'reason'           => OrgStockMovementReasonEnum::UOM,
                    'note'             => __('Count converted after packing change'),
                    'org_amount'       => 0,
                    'user_id'          => $userId,
                    'date'             => now()->format('Y-m-d H:i:s.u'),
                ]);
            }
        });

        $requester = $userId ? User::find($userId) : null;
        if ($reMeansStockedLocations && !$conversionRatio && $requester) {
            $this->askWarehousesToRecount($orgStock, $stockedLocations, $requester);
        }

        $orgStock->unsetRelation('tradeUnits');
        foreach ($orgStock->tradeUnits as $tradeUnit) {
            SetTradeUnitStatus::dispatch($tradeUnit);
            TradeUnitsHydrateOrgStocks::dispatch($tradeUnit);
        }
        $orgStock = ModelHydrateSingleTradeUnits::run($orgStock);
        OrgStockHydratePackedIn::run($orgStock);

        if ($packingChanges) {
            OrgStockHydrateCurrentSupplierSkuCost::dispatch($orgStock);
            OrgStockHydrateSkuValue::dispatch($orgStock);
        }

        if (blank($orgStock->unit_barcode)) {
            FillOrgStockWithTradeUnitsBarcodes::run($orgStock);
        }

        return $orgStock;
    }

    /**
     * Kept counts stay in the old packing until someone counts the shelf, so each warehouse
     * holding the SKO gets a task in its queue, raised by whoever changed the packing.
     * Converted counts stay trusted and need nothing; changes with no person behind them
     * (fetches, repairs) only flag the locations, one task each would flood the queue.
     */
    private function askWarehousesToRecount(OrgStock $orgStock, Collection $stockedLocations, User $requester): void
    {
        foreach ($stockedLocations->groupBy('warehouse_id') as $warehouseLocations) {
            StoreStaffTask::make()->action($requester, [
                'subject'     => __('Recount :code in :warehouse, its packing changed', [
                    'code'      => $orgStock->code,
                    'warehouse' => $warehouseLocations->first()->location->warehouse->name,
                ]),
                'description' => __('The packing of :code changed, so the stock of these locations is still counted in the old packing. Please count them again:', ['code' => $orgStock->code])
                    ."\n".$warehouseLocations->map(fn ($locationOrgStock) => $locationOrgStock->location->code.': '.(float) $locationOrgStock->quantity)->implode("\n"),
                'department'  => 'warehouse',
                'model_type'  => 'OrgStock',
                'model_id'    => $orgStock->id,
                'data'        => ['organisation_id' => $warehouseLocations->first()->location->warehouse->organisation_id],
            ]);
        }
    }
}
