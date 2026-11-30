<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-30 10:47
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\AgentWarehouseStock;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The goods receipts an imported line of the agent's warehouse may have been entered twice with: the same product code,
 * for the same agent and organisation. The code is compared, not the supplier product, because the same product is
 * often recorded under two suppliers (DMI-01: imported under MM, received under KM with GR-00081). What was received
 * counts, not what is still held, so goods that already left are found too.
 */
class GetGoodsReceiptsOfImportedAgentWarehouseStocks
{
    use AsObject;

    /**
     * @param  list<int>  $stockIds
     * @return Collection<int, list<array{reference: string, slug: string, received_at: string, supplier_code: ?string, purchase_order_reference: ?string, purchase_order_slug: ?string, quantity: float}>> keyed by the id of the imported row
     */
    public function handle(array $stockIds, bool $lock = false): Collection
    {
        if ($stockIds === []) {
            return collect();
        }

        return DB::table('agent_warehouse_stocks as imported')
            ->join('supplier_products as imported_products', 'imported_products.id', 'imported.supplier_product_id')
            ->join('agent_warehouse_stocks as received', fn ($join) => $join
                ->on('received.agent_id', 'imported.agent_id')
                ->on('received.organisation_id', 'imported.organisation_id')
                ->where('received.quantity', '>', 0))
            ->join('supplier_products as received_products', 'received_products.id', 'received.supplier_product_id')
            ->join('agent_goods_receipts', 'agent_goods_receipts.id', 'received.agent_goods_receipt_id')
            ->leftJoin('suppliers', 'suppliers.id', 'received_products.supplier_id')
            ->leftJoin('purchase_orders', 'purchase_orders.id', 'received.purchase_order_id')
            ->whereIn('imported.id', $stockIds)
            ->whereNull('imported.agent_goods_receipt_id')
            ->whereNull('imported.purchase_order_transaction_id')
            ->whereRaw('lower(received_products.code) = lower(imported_products.code)')
            ->orderByDesc('agent_goods_receipts.received_at')
            ->orderByDesc('agent_goods_receipts.id')
            ->when($lock, fn ($query) => $query->lock('for share of received'))
            ->get([
                'imported.id as imported_id',
                'received.quantity',
                'agent_goods_receipts.reference',
                'agent_goods_receipts.slug',
                'agent_goods_receipts.received_at',
                'suppliers.code as supplier_code',
                'purchase_orders.reference as purchase_order_reference',
                'purchase_orders.slug as purchase_order_slug',
            ])
            ->groupBy('imported_id')
            ->map(fn (Collection $rows) => $rows
                ->groupBy(fn (object $row) => "$row->slug|$row->supplier_code|$row->purchase_order_slug")
                ->map(fn (Collection $group) => [
                    'reference'                => $group->first()->reference,
                    'slug'                     => $group->first()->slug,
                    'received_at'              => $group->first()->received_at,
                    'supplier_code'            => $group->first()->supplier_code,
                    'purchase_order_reference' => $group->first()->purchase_order_reference,
                    'purchase_order_slug'      => $group->first()->purchase_order_slug,
                    'quantity'                 => round((float) $group->sum('quantity'), 3),
                ])
                ->values()
                ->all());
    }
}
