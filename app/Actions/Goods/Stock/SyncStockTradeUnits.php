<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 23 Mar 2024 12:24:25 Malaysia Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\Stock;

use App\Actions\Catalogue\Product\SyncProductOrgStocksFromTradeUnits;
use App\Actions\Dispatching\DeliveryNoteItem\SyncDeliveryNoteItemsRequiredPickQuantity;
use App\Actions\Goods\Stock\Hydrators\StockHydrateGbOrigin;
use App\Actions\Goods\Stock\Hydrators\StockHydrateGrossWeightFromTradeUnits;
use App\Actions\Goods\TradeUnit\Hydrators\TradeUnitsHydrateStocks;
use App\Actions\Inventory\OrgStock\SyncOrgStockTradeUnits;
use App\Actions\Masters\MasterAsset\AskMastersToReviewComposition;
use App\Actions\SupplyChain\SupplierProduct\SyncSupplierProductUnitsPerPackFromSko;
use App\Actions\Traits\ModelHydrateSingleTradeUnits;
use App\Models\Goods\Stock;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Bus;
use Lorisleiva\Actions\Concerns\AsAction;

class SyncStockTradeUnits
{
    use AsAction;

    /**
     * $stockStrategy says what the counts stored in each warehouse mean under the new packing:
     * 'keep' leaves them and flags the locations for a recount; anything else (including no strategy,
     * from system callers) rescales them where the packing converts arithmetically.
     */
    public function handle(Stock $stock, array $tradeUnitsData, ?string $stockStrategy = null, ?int $userId = null): Stock
    {
        $currentPacking = $stock->tradeUnits()->pluck('model_has_trade_units.quantity', 'trade_units.id')->map(fn ($quantity) => (float) $quantity)->sortKeys()->all();
        $newPacking     = collect($tradeUnitsData)->map(fn ($pivotData) => (float) $pivotData['quantity'])->sortKeys()->all();
        $previousSkoPackedIn = $stock->supplierProducts->mapWithKeys(fn ($supplierProduct) => [$supplierProduct->id => $supplierProduct->skoPackedIn()]);

        $stock->tradeUnits()->sync($tradeUnitsData);
        $stock->unsetRelation('tradeUnits');
        $stock->unsetRelation('orgStocks');
        $stock = ModelHydrateSingleTradeUnits::run($stock);
        $stock->update(['packed_in' => $this->packedIn($stock)]);

        foreach ($stock->tradeUnits as $tradeUnit) {
            TradeUnitsHydrateStocks::dispatch($tradeUnit);
        }

        StockHydrateGrossWeightFromTradeUnits::dispatch($stock);
        StockHydrateGbOrigin::run($stock);

        $conversionMisvalues = $stock->orgStocks->mapWithKeys(fn ($orgStock) => [$orgStock->id => SyncOrgStockTradeUnits::conversionMisvalues($orgStock, $tradeUnitsData)]);

        foreach ($stock->orgStocks as $orgStock) {
            SyncOrgStockTradeUnits::run($orgStock, $tradeUnitsData, $stockStrategy, $userId, $conversionMisvalues->get($orgStock->id));

            $jobs = $orgStock->products
                ->map(fn ($product) => SyncProductOrgStocksFromTradeUnits::makeJob($product))
                ->push(SyncDeliveryNoteItemsRequiredPickQuantity::makeJob($orgStock))
                ->all();

            Bus::chain($jobs)->dispatch();
        }

        foreach ($stock->supplierProducts as $supplierProduct) {
            SyncSupplierProductUnitsPerPackFromSko::run($supplierProduct, $previousSkoPackedIn->get($supplierProduct->id));
        }

        $requester = $userId ? User::find($userId) : null;
        if ($requester && $currentPacking && $currentPacking != $newPacking) {
            AskMastersToReviewComposition::dispatch($stock, $requester);
        }

        return $stock;
    }

    /**
     * Same rule as OrgStockHydratePackedIn: only a single trade unit with a clean
     * integer quantity defines how the stock is packed, anything else is unknown.
     */
    private function packedIn(Stock $stock): ?int
    {
        if ($stock->tradeUnits->count() != 1) {
            return null;
        }

        $packedIn = $stock->tradeUnits->first()->pivot->quantity;
        if (floor($packedIn) != $packedIn || $packedIn <= 0 || $packedIn > 50000) {
            return null;
        }

        return (int) $packedIn;
    }
}
