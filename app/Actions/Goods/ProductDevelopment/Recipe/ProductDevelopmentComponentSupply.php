<?php

/*
 * Author Louis Perez
 * Created on 17-12-2026-10h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Recipe;

use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Procurement\PurchaseOrder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the organisation making an in-house development already has of each component, in trade units: stock in its
 * SKOs, and the purchase order lines ordering it. A purchase order is found by itself when it belongs to the
 * production's organisation and is still live or was raised after the development started; any other one counts only
 * once purchasing links it on the buyer's list.
 */
class ProductDevelopmentComponentSupply
{
    public static function organisationId(ProductDevelopment $productDevelopment): ?int
    {
        return $productDevelopment->production?->organisation_id;
    }

    /**
     * @param array<int, int> $tradeUnitIds
     *
     * @return array<int, array{in_stock: float, available: float}> by trade unit id
     */
    public static function stock(ProductDevelopment $productDevelopment, array $tradeUnitIds): array
    {
        $organisationId = self::organisationId($productDevelopment);
        if ($organisationId === null || $tradeUnitIds === []) {
            return [];
        }

        return DB::table('org_stocks')
            ->join('model_has_trade_units as component', function ($join) {
                $join->on('component.model_id', '=', 'org_stocks.id')->where('component.model_type', 'OrgStock');
            })
            ->where('org_stocks.organisation_id', $organisationId)
            ->whereIn('component.trade_unit_id', $tradeUnitIds)
            ->whereNull('org_stocks.deleted_at')
            ->groupBy('component.trade_unit_id')
            ->selectRaw('component.trade_unit_id')
            ->selectRaw('sum(greatest(coalesce(org_stocks.quantity_in_locations, 0), 0) * coalesce(component.quantity, 1)) as in_stock')
            ->selectRaw('sum(greatest(coalesce(org_stocks.quantity_available, 0), 0) * coalesce(component.quantity, 1)) as available')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->trade_unit_id => ['in_stock' => (float) $row->in_stock, 'available' => (float) $row->available]])
            ->all();
    }

    /**
     * Ordered and received per purchase order and component. PO lines are in units (SKOs x packed_in), so a line
     * counts quantity / packed_in SKOs, each holding the component's quantity in the SKO composition.
     *
     * @param array<int, int> $tradeUnitIds
     * @param array<int, int> $linkedPurchaseOrderIds
     *
     * @return Collection<int, object{purchase_order_id: int, trade_unit_id: int, ordered: float, received: float}>
     */
    public static function purchaseOrderLines(ProductDevelopment $productDevelopment, array $tradeUnitIds, array $linkedPurchaseOrderIds): Collection
    {
        $organisationId = self::organisationId($productDevelopment);
        if ($tradeUnitIds === [] || ($organisationId === null && $linkedPurchaseOrderIds === [])) {
            return collect();
        }

        $lines = DB::table('purchase_order_transactions')
            ->join('purchase_orders', 'purchase_orders.id', 'purchase_order_transactions.purchase_order_id')
            ->join('org_stocks', 'org_stocks.id', 'purchase_order_transactions.org_stock_id')
            ->join('model_has_trade_units as component', function ($join) {
                $join->on('component.model_id', '=', 'purchase_order_transactions.org_stock_id')->where('component.model_type', 'OrgStock');
            })
            ->whereIn('component.trade_unit_id', $tradeUnitIds)
            ->whereNull('purchase_order_transactions.deleted_at')
            ->whereNull('purchase_orders.deleted_at')
            ->where(function (Builder $query) use ($organisationId, $linkedPurchaseOrderIds, $productDevelopment) {
                $query->whereIn('purchase_orders.id', $linkedPurchaseOrderIds);
                if ($organisationId !== null) {
                    $query->orWhere(fn (Builder $auto) => self::whereFound($auto, $organisationId, $productDevelopment));
                }
            })
            ->select('purchase_orders.id as purchase_order_id', 'component.trade_unit_id')
            ->selectRaw('coalesce(purchase_order_transactions.quantity_ordered, 0) / greatest(coalesce(org_stocks.packed_in, 1), 1) * coalesce(component.quantity, 1) as ordered')
            ->selectRaw('('.self::receivedSql()->toSql().') / greatest(coalesce(org_stocks.packed_in, 1), 1) * coalesce(component.quantity, 1) as received', self::receivedSql()->getBindings());

        return DB::query()
            ->fromSub($lines, 'lines')
            ->groupBy('purchase_order_id', 'trade_unit_id')
            ->selectRaw('purchase_order_id, trade_unit_id, sum(ordered) as ordered, sum(received) as received')
            ->get()
            ->map(fn ($row) => (object) [
                'purchase_order_id' => (int) $row->purchase_order_id,
                'trade_unit_id'     => (int) $row->trade_unit_id,
                'ordered'           => (float) $row->ordered,
                'received'          => (float) $row->received,
            ]);
    }

    /**
     * Still to arrive on a purchase order that is sent and not finished; a draft or a closed order adds nothing.
     */
    public static function onOrder(PurchaseOrderStateEnum $state, float $ordered, float $received): float
    {
        return $state->isOpen() ? max(0, $ordered - $received) : 0;
    }

    /**
     * Whether a purchase order belongs on the buyer's list without being linked: the production organisation's, not
     * cancelled or lost, and still live or raised since the development started.
     */
    public static function isFound(PurchaseOrder $purchaseOrder, ProductDevelopment $productDevelopment): bool
    {
        return $purchaseOrder->organisation_id === self::organisationId($productDevelopment)
            && !in_array($purchaseOrder->state, [PurchaseOrderStateEnum::CANCELLED, PurchaseOrderStateEnum::NOT_RECEIVED], true)
            && (in_array($purchaseOrder->state, PurchaseOrderStateEnum::live(), true) || $purchaseOrder->created_at >= $productDevelopment->created_at);
    }

    private static function whereFound(Builder $query, int $organisationId, ProductDevelopment $productDevelopment): void
    {
        $query->where('purchase_orders.organisation_id', $organisationId)
            ->whereNotIn('purchase_orders.state', [PurchaseOrderStateEnum::CANCELLED->value, PurchaseOrderStateEnum::NOT_RECEIVED->value])
            ->where(function (Builder $recent) use ($productDevelopment) {
                $recent->whereIn('purchase_orders.state', PurchaseOrderStateEnum::liveValues())
                    ->orWhere('purchase_orders.created_at', '>=', $productDevelopment->created_at);
            });
    }

    private static function receivedSql(): Builder
    {
        return StoreStockDeliveryFromPurchaseOrder::liveDeliveryItemsOfTransaction(DB::query())
            ->whereNull('stock_delivery_items.deleted_at')
            ->whereIn('stock_delivery_items.state', [StockDeliveryItemStateEnum::RECEIVED->value, StockDeliveryItemStateEnum::CHECKED->value, StockDeliveryItemStateEnum::PLACED->value])
            ->selectRaw("coalesce(sum(case when stock_delivery_items.state = '".StockDeliveryItemStateEnum::RECEIVED->value."' then stock_delivery_items.unit_quantity else stock_delivery_items.unit_quantity_checked end), 0)");
    }
}
