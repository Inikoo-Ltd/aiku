<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-03
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Goods\UI;

use App\Actions\OrgAction;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionQuantityQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Goods\Stock;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The new quantities agents asked on purchase order lines of a group stock, still waiting for the buying
 * organisation's answer, so the buyer can accept or reject them from Goods without opening each order.
 */
class ShowGoodsStockQuantityRequests extends OrgAction
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo('goods.view');
    }

    public function asController(Stock $stock, ActionRequest $request): array
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($stock, $request->user());
    }

    /**
     * Lines still waiting for an answer that the organisation can still answer: the same conditions
     * AnswerPurchaseOrderTransactionQuantityChange checks before saving.
     */
    public static function pendingQuery(): Builder
    {
        return PurchaseOrderTransaction::query()
            ->where('purchase_order_transactions.quantity_query_state', PurchaseOrderTransactionQuantityQueryStateEnum::PENDING->value)
            ->whereIn('purchase_order_transactions.state', [PurchaseOrderTransactionStateEnum::SUBMITTED->value, PurchaseOrderTransactionStateEnum::CONFIRMED->value])
            ->whereHas('purchaseOrder', fn (Builder $query) => $query->whereIn('state', PurchaseOrderStateEnum::openValues()));
    }

    /**
     * @return array{code: string, name: ?string, image: ?array, requests: array}
     */
    public function handle(Stock $stock, User $user): array
    {
        $transactions = self::pendingQuery()
            ->whereHas('orgStock', fn (Builder $query) => $query->where('stock_id', $stock->id))
            ->with(['purchaseOrder.organisation', 'purchaseOrder.agent', 'supplierProduct.supplier', 'quantityQueriedBy', 'orgStock'])
            ->orderBy('quantity_queried_at')
            ->get();

        return [
            'code'     => $stock->code,
            'name'     => $stock->name,
            'image'    => ($stock->image_id ? $stock : $stock->tradeUnits()->first())?->imageSources(160, 160),
            'requests' => $transactions->map(fn (PurchaseOrderTransaction $transaction) => $this->requestLine($transaction, $user))->values()->all(),
        ];
    }

    /**
     * @return array{id: int, organisation: string, purchase_order: array{reference: string, url: string}, code: ?string, supplier: ?string, agent: ?string, quantity_ordered: float, asked_quantity: float, units_per_carton: ?float, units_per_pack: ?float, note: ?string, asked_by: ?string, asked_at: mixed, answer_route: ?array}
     */
    private function requestLine(PurchaseOrderTransaction $transaction, User $user): array
    {
        $purchaseOrder   = $transaction->purchaseOrder;
        $supplierProduct = $transaction->supplierProduct;
        $orgStock        = $transaction->orgStock;
        $unitsPerCarton  = $supplierProduct ? $supplierProduct->units_per_carton : $orgStock?->packed_in;
        $unitsPerPack    = $orgStock?->packed_in ?: $supplierProduct?->units_per_pack;

        return [
            'id'               => $transaction->id,
            'organisation'     => $purchaseOrder->organisation->code,
            'purchase_order'   => [
                'reference' => $purchaseOrder->reference,
                'url'       => route('grp.org.procurement.purchase_orders.show', [$purchaseOrder->organisation->slug, $purchaseOrder->slug]),
            ],
            'code'             => $supplierProduct?->code ?? $orgStock?->code,
            'supplier'         => $supplierProduct?->supplier?->full_name,
            'agent'            => $purchaseOrder->agent?->name,
            'quantity_ordered' => (float) $transaction->quantity_ordered,
            'asked_quantity'   => (float) $transaction->quantity_query_quantity,
            'units_per_carton' => $unitsPerCarton ? (float) $unitsPerCarton : null,
            'units_per_pack'   => $unitsPerPack ? (float) $unitsPerPack : null,
            'note'             => $transaction->quantity_query_note,
            'asked_by'         => $transaction->quantityQueriedBy?->contact_name ?: $transaction->quantityQueriedBy?->username,
            'asked_at'         => $transaction->quantity_queried_at,
            'answer_route'     => $user->authTo("procurement.$transaction->organisation_id.edit") ? [
                'name'       => 'grp.models.purchase-order.transaction.quantity_change.answer',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'patch',
            ] : null,
        ];
    }
}
