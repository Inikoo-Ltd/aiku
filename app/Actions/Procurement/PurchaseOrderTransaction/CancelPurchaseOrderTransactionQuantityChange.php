<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-03 10:36
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionQuantityQueryStateEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The agent takes back a new quantity it asked for and the organisation has not answered yet: the line is left as if
 * nothing was asked.
 */
class CancelPurchaseOrderTransactionQuantityChange extends OrgAction
{
    private PurchaseOrderTransaction $purchaseOrderTransaction;

    public static function isAgentEditor(?PurchaseOrder $purchaseOrder, ?User $user): bool
    {
        $agentOrganisationId = $purchaseOrder?->isAgentOrder() ? $purchaseOrder->agent?->organisation_id : null;

        return $agentOrganisationId !== null && $user !== null && $user->authTo("procurement.$agentOrganisationId.edit");
    }

    public function handle(PurchaseOrderTransaction $purchaseOrderTransaction): PurchaseOrderTransaction
    {
        return DB::transaction(function () use ($purchaseOrderTransaction) {
            PurchaseOrder::whereKey($purchaseOrderTransaction->purchase_order_id)->lockForUpdate()->first();
            $purchaseOrderTransaction = $purchaseOrderTransaction->refresh();

            if ($purchaseOrderTransaction->quantity_query_state !== PurchaseOrderTransactionQuantityQueryStateEnum::PENDING) {
                throw ValidationException::withMessages(['quantity_query' => __('There is no new quantity waiting for an answer on this line')]);
            }

            $purchaseOrderTransaction->update([
                'quantity_query_state'             => null,
                'quantity_query_quantity'          => null,
                'quantity_query_previous_quantity' => null,
                'quantity_query_note'              => null,
                'quantity_queried_by_id'           => null,
                'quantity_queried_at'              => null,
                'quantity_query_answered_at'       => null,
            ]);

            return $purchaseOrderTransaction;
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return self::isAgentEditor($this->purchaseOrderTransaction->purchaseOrder, $request->user());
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
