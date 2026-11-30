<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionPriceQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;

/**
 * Every line of the order with a new price waiting for the buyer, whatever page of the items table it is on.
 */
class GetPurchaseOrderPriceRequests extends OrgAction
{
    use WithProcurementEditAuthorisation;

    public static function waitingQuery(PurchaseOrder $purchaseOrder): HasMany
    {
        return $purchaseOrder->purchaseOrderTransactions()
            ->where('price_query_state', PurchaseOrderTransactionPriceQueryStateEnum::PENDING)
            ->whereIn('state', [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED]);
    }

    /**
     * @return Collection<int, PurchaseOrderTransaction>
     */
    public static function waiting(PurchaseOrder $purchaseOrder): Collection
    {
        if (!in_array($purchaseOrder->state, PurchaseOrderStateEnum::open(), true)) {
            return collect();
        }

        return self::waitingQuery($purchaseOrder)
            ->with(['supplierProduct.currency', 'orgStock.tradeUnits', 'priceQueriedBy', 'currency', 'purchaseOrder.currency'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function handle(PurchaseOrder $purchaseOrder, bool $canUpdateSupplierCost): array
    {
        return self::waiting($purchaseOrder)->map(function (PurchaseOrderTransaction $transaction) use ($purchaseOrder, $canUpdateSupplierCost) {
            $supplierProduct = $transaction->supplierProduct;
            $imageOwner      = $transaction->orgStock?->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null)
                ?? ($supplierProduct?->image_id ? $supplierProduct : null);

            return [
                'id'                       => $transaction->id,
                'code'                     => $supplierProduct?->code ?? $transaction->orgStock?->code,
                'name'                     => $supplierProduct?->name ?? $transaction->orgStock?->name,
                'image_thumbnail'          => $imageOwner?->imageSources(160, 160),
                'currency'                 => $transaction->currencyCodeIn($purchaseOrder),
                'unit_cost'                => (float) ($transaction->unit_cost ?? $supplierProduct?->cost),
                'new_unit_cost'            => (float) $transaction->price_query_unit_cost,
                'note'                     => $transaction->price_query_note,
                'asked_by'                 => $transaction->priceQueriedBy?->contact_name ?: $transaction->priceQueriedBy?->username,
                'can_accept'               => AskPurchaseOrderTransactionPriceChange::isAskable($transaction),
                'can_update_supplier_cost' => $canUpdateSupplierCost && AnswerPurchaseOrderTransactionPriceChange::canRepriceOpenOrders($transaction),
            ];
        })->all();
    }

    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): array
    {
        $this->initialisation($purchaseOrder->organisation, $request);

        return $this->handle($purchaseOrder, $request->user()->authTo('supply-chain.edit'));
    }
}
