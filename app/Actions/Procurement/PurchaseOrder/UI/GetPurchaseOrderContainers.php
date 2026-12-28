<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-05 08:37
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrder\UI;

use App\Actions\GoodsIn\StockDelivery\AddPurchaseOrdersToStockDelivery;
use App\Actions\GoodsIn\StockDelivery\RemovePurchaseOrderFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\Procurement\PurchaseOrderTransaction\UI\IndexPurchaseOrderTransactions;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Http\Resources\Procurement\PurchaseOrderTransactionResource;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The containers holding goods of an agent order, and the lines that can still go in one, so the whole order can be
 * put in a container from its stages. A container still in process can take the order out again, previewing the
 * items that come out: the same ones RemovePurchaseOrderFromStockDelivery deletes.
 */
class GetPurchaseOrderContainers
{
    use AsObject;

    /**
     * @return array{containers: array<int, array<string, mixed>>, items_to_add: array<int, array<string, mixed>>}|null
     */
    public function handle(PurchaseOrder $purchaseOrder, Organisation $viewingOrganisation, Request $request): ?array
    {
        if (!$purchaseOrder->isAgentOrder()) {
            return null;
        }

        return [
            'containers'   => $this->containers($purchaseOrder, $viewingOrganisation, $request),
            'items_to_add' => $this->itemsToAdd($purchaseOrder, $request),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function containers(PurchaseOrder $purchaseOrder, Organisation $viewingOrganisation, Request $request): array
    {
        $isAgentViewing = $viewingOrganisation->id !== $purchaseOrder->organisation_id;
        $stateLabels    = StockDeliveryStateEnum::labels();
        $stateIcons     = StockDeliveryStateEnum::stateIcon();

        $containers = StoreStockDeliveryFromPurchaseOrder::liveDeliveryItemsOfTransaction(DB::query())
            ->join('purchase_order_transactions', 'purchase_order_transactions.purchase_order_id', 'purchase_order_stock_delivery.purchase_order_id')
            ->join('stock_deliveries', 'stock_deliveries.id', 'stock_delivery_items.stock_delivery_id')
            ->where('purchase_order_stock_delivery.purchase_order_id', $purchaseOrder->id)
            ->whereNull('stock_deliveries.deleted_at')
            ->whereNotIn('stock_deliveries.state', [StockDeliveryStateEnum::CANCELLED->value, StockDeliveryStateEnum::NOT_RECEIVED->value])
            ->groupBy('stock_deliveries.id', 'stock_deliveries.reference', 'stock_deliveries.slug', 'stock_deliveries.state')
            ->orderBy('stock_deliveries.id')
            ->select('stock_deliveries.id', 'stock_deliveries.reference', 'stock_deliveries.slug', 'stock_deliveries.state')
            ->selectRaw('count(distinct purchase_order_transactions.id) as number_lines')
            ->selectRaw('coalesce(sum(stock_delivery_items.unit_quantity), 0) as unit_quantity')
            ->selectSub(
                DB::table('model_has_attachments')
                    ->where('model_has_attachments.model_type', 'StockDelivery')
                    ->whereColumn('model_has_attachments.model_id', 'stock_deliveries.id')
                    ->whereNotIn(DB::raw("coalesce(model_has_attachments.scope, '')"), $isAgentViewing ? PurchaseOrderAttachmentScopeEnum::hiddenFromAgent() : [])
                    ->selectRaw('count(*)'),
                'number_attachments'
            )
            ->get();

        $itemsToRemove = $this->itemsToRemoveByContainer($purchaseOrder, $containers->where('state', StockDeliveryStateEnum::IN_PROCESS->value)->pluck('id')->all(), $request);

        return $containers
            ->map(fn (object $container) => [
                'id'            => $container->id,
                'reference'     => $container->reference,
                'state'         => $container->state,
                'state_label'   => $stateLabels[$container->state] ?? $container->state,
                'state_icon'    => isset($stateIcons[$container->state]) ? Arr::only($stateIcons[$container->state], ['icon', 'class']) : null,
                'number_lines'  => (int) $container->number_lines,
                'unit_quantity' => (float) $container->unit_quantity,
                'number_attachments' => (int) $container->number_attachments,
                'attachments_route'  => [
                    'name'       => 'grp.json.stock_delivery.attachments',
                    'parameters' => ['stockDelivery' => $container->id],
                ],
                'show_route'    => [
                    'name'       => $isAgentViewing ? 'grp.org.agent.stock_deliveries.show' : 'grp.org.procurement.stock_deliveries.show',
                    'parameters' => [$viewingOrganisation->slug, $container->slug],
                ],
                'items_to_remove' => $itemsToRemove[$container->id] ?? [],
                'remove_route'  => isset($itemsToRemove[$container->id]) ? [
                    'name'       => 'grp.models.stock-delivery.purchase_orders.remove',
                    'parameters' => ['stockDelivery' => $container->id, 'purchaseOrder' => $purchaseOrder->id],
                    'method'     => 'delete',
                ] : null,
            ])
            ->all();
    }

    /**
     * The items of the order each removable container would lose, keyed by container id.
     *
     * @param int[] $inProcessIds
     *
     * @return array<int, array<int, array{id: int, code: ?string, name: ?string, image_thumbnail: ?array, unit_quantity: float}>>
     */
    private function itemsToRemoveByContainer(PurchaseOrder $purchaseOrder, array $inProcessIds, Request $request): array
    {
        $user = $request->user();
        if (!$user || !$inProcessIds) {
            return [];
        }

        return StockDelivery::whereIn('id', $inProcessIds)->get()
            ->filter(fn (StockDelivery $stockDelivery) => RemovePurchaseOrderFromStockDelivery::acceptsRemovals($stockDelivery)
                && AddPurchaseOrdersToStockDelivery::userCanAdd($stockDelivery, $user))
            ->mapWithKeys(fn (StockDelivery $stockDelivery) => [
                $stockDelivery->id => RemovePurchaseOrderFromStockDelivery::itemsOfPurchaseOrder($stockDelivery, $purchaseOrder)
                    ->with(['supplierProduct:id,code,name,image_id', 'supplierProduct.image', 'orgStock:id,code,name', 'orgStock.tradeUnits.image'])
                    ->orderBy('stock_delivery_items.id')
                    ->get()
                    ->map(function (StockDeliveryItem $item) {
                        $tradeUnit  = $item->orgStock?->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null);
                        $imageOwner = $tradeUnit ?? ($item->supplierProduct?->image_id ? $item->supplierProduct : null);

                        return [
                            'id'              => $item->id,
                            'code'            => $item->supplierProduct?->code ?? $item->orgStock?->code,
                            'name'            => $item->supplierProduct?->name ?? $item->orgStock?->name,
                            'image_thumbnail' => $imageOwner?->imageSources(80, 80),
                            'unit_quantity'   => (float) $item->unit_quantity,
                        ];
                    })
                    ->all(),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function itemsToAdd(PurchaseOrder $purchaseOrder, Request $request): array
    {
        $query = $purchaseOrder->purchaseOrderTransactions()->getQuery()
            ->select('purchase_order_transactions.*')
            ->where('purchase_order_transactions.state', PurchaseOrderTransactionStateEnum::CONFIRMED)
            ->with(['supplierProduct:id,code,name,image_id', 'supplierProduct.image', 'orgStock:id,code,name', 'orgStock.tradeUnits.image', 'organisation:id,code'])
            ->orderBy('purchase_order_transactions.id');

        IndexPurchaseOrderTransactions::selectAgentWarehouseQuantities($query);

        return $query->get()
            ->map(function (PurchaseOrderTransaction $transaction) use ($purchaseOrder, $request) {
                $transaction->setRelation('purchaseOrder', $purchaseOrder);
                $agentWarehouse = PurchaseOrderTransactionResource::make($transaction)->agentWarehouse($transaction, $request);
                $tradeUnit      = $transaction->orgStock?->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null);
                $imageOwner     = $tradeUnit ?? ($transaction->supplierProduct?->image_id ? $transaction->supplierProduct : null);

                return [
                    'id'              => $transaction->id,
                    'code'            => $transaction->supplierProduct?->code ?? $transaction->orgStock?->code,
                    'name'            => $transaction->supplierProduct?->name ?? $transaction->orgStock?->name,
                    'image_thumbnail' => $imageOwner?->imageSources(80, 80),
                    'agent_warehouse' => $agentWarehouse,
                ];
            })
            ->filter(fn (array $item) => $item['agent_warehouse']['containers_route'] ?? null)
            ->values()
            ->all();
    }
}
