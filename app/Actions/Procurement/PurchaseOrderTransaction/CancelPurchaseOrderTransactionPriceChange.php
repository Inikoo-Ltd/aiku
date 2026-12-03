<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-03 10:36
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionPriceQueryStateEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The agent takes back a new price it asked for and the organisation has not answered yet: the line is left as if
 * nothing was asked, so the buyer has nothing waiting and the price digest skips it.
 */
class CancelPurchaseOrderTransactionPriceChange extends OrgAction
{
    private PurchaseOrderTransaction $purchaseOrderTransaction;

    public function handle(PurchaseOrderTransaction $purchaseOrderTransaction): PurchaseOrderTransaction
    {
        return DB::transaction(function () use ($purchaseOrderTransaction) {
            PurchaseOrder::whereKey($purchaseOrderTransaction->purchase_order_id)->lockForUpdate()->first();
            $purchaseOrderTransaction = $purchaseOrderTransaction->refresh();

            if ($purchaseOrderTransaction->price_query_state !== PurchaseOrderTransactionPriceQueryStateEnum::PENDING) {
                throw ValidationException::withMessages(['price_query' => __('There is no new price waiting for an answer on this line')]);
            }

            $purchaseOrderTransaction->update([
                'price_query_state'              => null,
                'price_query_unit_cost'          => null,
                'price_query_previous_unit_cost' => null,
                'price_query_note'               => null,
                'price_queried_by_id'            => null,
                'price_queried_at'               => null,
                'price_query_answered_at'        => null,
            ]);

            return $purchaseOrderTransaction;
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return CancelPurchaseOrderTransactionQuantityChange::isAgentEditor($this->purchaseOrderTransaction->purchaseOrder, $request->user());
    }

    public function action(PurchaseOrderTransaction $purchaseOrderTransaction): PurchaseOrderTransaction
    {
        $this->asAction                 = true;
        $this->purchaseOrderTransaction = $purchaseOrderTransaction;
        $this->initialisation($purchaseOrderTransaction->organisation, []);

        return $this->handle($purchaseOrderTransaction);
    }

    public function asController(PurchaseOrder $purchaseOrder, PurchaseOrderTransaction $purchaseOrderTransaction, ActionRequest $request): RedirectResponse
    {
        abort_unless($purchaseOrderTransaction->purchase_order_id === $purchaseOrder->id, 404);
        $this->purchaseOrderTransaction = $purchaseOrderTransaction;
        $this->initialisation($purchaseOrderTransaction->organisation, $request);

        $this->handle($purchaseOrderTransaction);

        return back();
    }
}
