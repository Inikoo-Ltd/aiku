<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Sep 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\PartnerStaging;

use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\Procurement\OrgPartner;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

class GetPartnerStagingTasks
{
    use AsObject;

    /**
     * What still has to be walked from a picking location to a partner's goods out location.
     *
     * Derived, never stored: pre-picked quantity minus what already sits in the partner's
     * location, so a row disappears the moment the stock is actually moved.
     *
     * Pre-picking is a reservation, not a sale: the line carries pre_picked_at and no order.
     *
     * @return array<int, array<string, mixed>>
     */
    public function handle(Warehouse $warehouse): array
    {
        $partners = OrgPartner::where('organisation_id', $warehouse->organisation_id)
            ->whereNotNull('goods_out_location_id')
            ->with(['partner', 'goodsOutLocation', 'cosmeticGoodsOutLocation', 'gbGoodsOutLocation'])
            ->get()
            ->keyBy('partner_id');

        if ($partners->isEmpty()) {
            return [];
        }

        $prePicked = DB::table('partner_shopping_list_items as items')
            ->join('org_stocks', 'org_stocks.id', 'items.org_stock_id')
            ->join('stocks', 'stocks.id', 'items.stock_id')
            ->whereNotNull('items.pre_picked_at')
            ->where('items.state', ShoppingListItemStateEnum::OPEN)
            ->where('items.partner_organisation_id', $warehouse->organisation_id)
            ->whereNull('items.deleted_at')
            ->whereIn('items.organisation_id', $partners->keys())
            ->groupBy('items.organisation_id', 'items.stock_id', 'stocks.code', 'stocks.name', 'stocks.is_cosmetic')
            ->select([
                'items.organisation_id as buyer_id',
                'items.stock_id',
                'stocks.code as stock_code',
                'stocks.name as stock_name',
                'stocks.is_cosmetic',
                DB::raw('sum(items.quantity) as quantity_pre_picked'),
            ])
            ->get();

        $sellerOrgStocks = DB::table('org_stocks')
            ->where('organisation_id', $warehouse->organisation_id)
            ->whereIn('stock_id', $prePicked->pluck('stock_id')->unique()->all())
            ->whereNull('deleted_at')
            ->orderByRaw("org_stocks.state = '".OrgStockStateEnum::DISCONTINUED->value."'")
            ->orderBy('org_stocks.id')
            ->select(['org_stocks.id', 'org_stocks.stock_id', DB::raw(OrgStock::gbPalletSql('org_stocks').' as is_gb_pallet')])
            ->get()
            ->unique('stock_id')
            ->keyBy('stock_id');

        $sellerOrgStockIds = $sellerOrgStocks->pluck('id')->all();

        $stagedByLocation = DB::table('location_org_stocks')
            ->whereIn('location_id', $partners->flatMap(fn (OrgPartner $partner) => $partner->bayIds())->unique()->all())
            ->whereIn('org_stock_id', $sellerOrgStockIds)
            ->groupBy('org_stock_id', 'location_id')
            ->select(['org_stock_id', 'location_id', DB::raw('sum(quantity) as quantity')])
            ->get()
            ->groupBy('org_stock_id');

        $sourceLocations = DB::table('location_org_stocks')
            ->join('locations', 'locations.id', 'location_org_stocks.location_id')
            ->whereIn('location_org_stocks.org_stock_id', $sellerOrgStockIds)
            ->where('locations.is_goods_out', false)
            ->where('location_org_stocks.quantity', '>', 0)
            ->orderByDesc('location_org_stocks.quantity')
            ->get([
                'location_org_stocks.id as location_org_stock_id',
                'location_org_stocks.org_stock_id',
                'location_org_stocks.location_id',
                'locations.code',
                'location_org_stocks.quantity',
            ])
            ->groupBy('org_stock_id');

        $tasks = [];
        foreach ($prePicked as $row) {
            $partner = $partners->get($row->buyer_id);
            if (!$partner) {
                continue;
            }

            $sellerOrgStock   = $sellerOrgStocks->get($row->stock_id);
            $sellerOrgStockId = $sellerOrgStock?->id;
            $isGbPallet       = (bool)$sellerOrgStock?->is_gb_pallet;
            $bay              = $partner->bayFor((bool) $row->is_cosmetic, $isGbPallet);

            $staged = (float)collect($stagedByLocation->get($sellerOrgStockId, []))
                ->whereIn('location_id', $partner->bayIds())
                ->sum('quantity');

            $toMove = round((float) $row->quantity_pre_picked - $staged, 3);
            if ($toMove <= 0) {
                continue;
            }

            $tasks[] = [
                'org_partner_id'  => $partner->id,
                'org_stock_id'    => $sellerOrgStockId,
                'stock_code'      => $row->stock_code,
                'stock_name'      => $row->stock_name,
                'is_cosmetic'     => (bool) $row->is_cosmetic,
                'is_gb'           => $partner->splitFor((bool) $row->is_cosmetic, $isGbPallet) === 'gb',
                'partner_code'    => $partner->partner->code,
                'to_location'     => $bay->code,
                'quantity_staged' => $staged,
                'quantity_to_move' => $toMove,
                'from_locations'  => collect($sourceLocations->get($sellerOrgStockId, []))
                    ->where('location_id', '!=', $bay->id)
                    ->take(5)
                    ->map(fn ($location) => [
                        'location_org_stock_id' => (int) $location->location_org_stock_id,
                        'code'                  => $location->code,
                        'quantity'              => (float) $location->quantity,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        return $tasks;
    }
}
