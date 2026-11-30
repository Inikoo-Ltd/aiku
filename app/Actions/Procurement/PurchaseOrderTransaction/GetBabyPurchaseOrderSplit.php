<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-12 10:25
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithPurchaseOrderAgentOnlyAuthorisation;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Goods\TradeUnit;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\SupplierProduct;
use Lorisleiva\Actions\ActionRequest;

/**
 * What the Move dialog needs to split an order: its lines with the units that can still move, and the suppliers of the
 * agent with the reference a new baby order of each gets.
 */
class GetBabyPurchaseOrderSplit extends OrgAction
{
    use WithPurchaseOrderAgentOnlyAuthorisation;

    /**
     * @return array{items: array<int, array<string, mixed>>, suppliers: array<int, array<string, mixed>>}
     */
    public function handle(PurchaseOrder $purchaseOrder): array
    {
        $transactions = $purchaseOrder->purchaseOrderTransactions()
            ->whereIn('state', [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])
            ->whereNotNull('org_stock_id')
            ->with(['supplierProduct.image', 'orgStock.tradeUnits.image', 'currency'])
            ->get()
            ->each(fn (PurchaseOrderTransaction $transaction) => $transaction->setRelation('purchaseOrder', $purchaseOrder));

        $movableQuantities = MovePurchaseOrderTransactionToSupplier::movableQuantities($transactions);
        $transactions      = $transactions
            ->filter(fn (PurchaseOrderTransaction $transaction) => $movableQuantities->get($transaction->id) > 0)
            ->sortBy(fn (PurchaseOrderTransaction $transaction) => $transaction->supplierProduct?->code ?? $transaction->orgStock?->code)
            ->values();

        return [
            'items'     => $transactions->map(fn (PurchaseOrderTransaction $transaction) => [
                'id'               => $transaction->id,
                'code'             => $transaction->supplierProduct?->code ?? $transaction->orgStock?->code,
                'name'             => $transaction->supplierProduct?->name ?? $transaction->orgStock?->name,
                'image_thumbnail'  => $this->imageOwner($transaction)?->imageSources(160, 160),
                'image_preview'    => $this->imageOwner($transaction)?->imageSources(480, 480),
                'quantity_ordered' => (float) $transaction->quantity_ordered,
                'unit_cost'        => $transaction->unit_cost ?? $transaction->supplierProduct?->cost,
                'net_currency'     => $transaction->currencyCodeIn($purchaseOrder),
                'units_per_carton' => $transaction->supplierProduct ? $transaction->supplierProduct->units_per_carton : $transaction->orgStock?->packed_in,
                'moveRoute'        => [
                    'name'       => 'grp.models.purchase-order.transaction.split',
                    'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    'method'     => 'post',
                    'quantity'   => $movableQuantities->get($transaction->id),
                ],
            ])->all(),
            'suppliers' => GetPurchaseOrderTransactionMoveSuppliers::make()->handle($purchaseOrder, $transactions),
        ];
    }

    private function imageOwner(PurchaseOrderTransaction $transaction): TradeUnit|SupplierProduct|null
    {
        return $transaction->orgStock?->tradeUnits->first(fn (TradeUnit $tradeUnit) => $tradeUnit->image_id !== null)
            ?? ($transaction->supplierProduct?->image_id ? $transaction->supplierProduct : null);
    }

    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): array
    {
        $this->initialisation($purchaseOrder->organisation, $request);

        return $this->handle($purchaseOrder);
    }
}
