<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 09 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentPayment;

use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\MarkPurchaseOrderStage;
use App\Actions\Procurement\PurchaseOrder\NotifyBuyerOfAgentStageChange;
use App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderPaidFromAgentLedger;
use App\Enums\SupplyChain\DepositRequest\DepositRequestStateEnum;
use App\Actions\SupplyChain\AgentInvoice\SyncAgentInvoiceChargesFromLedger;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\AgentPayment;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * Removing a supplier payment of a purchase order needs a reason, kept in the order's history, and the buyer is told
 * when the agent's staff do it (HELP-5034). Its receipt stays on the order's Attachments tab.
 */
class DeleteAgentPayment extends OrgAction
{
    private AgentPayment $agentPayment;

    public function handle(AgentPayment $agentPayment): AgentPayment
    {
        $paidDatesBefore = $agentPayment->type->isSupplierPayment() ? SyncPurchaseOrderPaidFromAgentLedger::ledgerDatesFor([$agentPayment->purchase_order_id]) : [];

        DB::transaction(function () use ($agentPayment) {
            $agentPayment->delete();

            $depositRequest = $agentPayment->depositRequest()->lockForUpdate()->first();
            if ($depositRequest?->state === DepositRequestStateEnum::SETTLED
                && (float) $depositRequest->transfers()->sum('amount') < (float) $depositRequest->items()->sum('amount') - 0.005) {
                $depositRequest->update(['state' => DepositRequestStateEnum::REQUESTED, 'settled_at' => null]);
                $depositRequest->items()->update(['paid_at' => null]);
            }
        });

        if ($agentPayment->stockDelivery) {
            SyncAgentInvoiceChargesFromLedger::run($agentPayment->stockDelivery);
        }

        SyncPurchaseOrderPaidFromAgentLedger::runForOrders($paidDatesBefore);

        return $agentPayment;
    }

    public function rules(): array
    {
        return [
            'reason' => [Rule::requiredIf(self::needsReason($this->agentPayment)), 'nullable', 'string', 'min:5', 'max:1000'],
        ];
    }

    public static function needsReason(AgentPayment $agentPayment): bool
    {
        return $agentPayment->purchase_order_id !== null && $agentPayment->type->isSupplierPayment();
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::canDelete($this->agentPayment, $request->user());
    }

    /**
     * Each side removes only its own lines: a payment the client recorded (against a container or a money request)
     * by the client's purchaser or accountant, every other line of the ledger by the agent's staff. A transfer sent
     * against a money request is never removed: the agent was emailed its bank statement and the request is paid by it.
     * Neither is a line a standing money request asks the client for, or the client would never be credited for it.
     */
    public static function canDelete(AgentPayment $agentPayment, User $user, ?bool $isAskedForInMoneyRequest = null): bool
    {
        if ($agentPayment->deposit_request_id !== null) {
            return false;
        }

        if ($isAskedForInMoneyRequest ?? $agentPayment->isAskedForInMoneyRequest()) {
            return false;
        }

        if ($agentPayment->isRecordedByClient()) {
            return $user->authTo(["procurement.$agentPayment->organisation_id.edit", "accounting.$agentPayment->organisation_id.edit"]);
        }

        $agentOrganisationId = $agentPayment->agent?->organisation_id;

        $isOrderOrContainerCost = !$agentPayment->type->isMoneyIn() && ($agentPayment->purchase_order_id || $agentPayment->stock_delivery_id);

        return $agentOrganisationId !== null
            && $user->authTo(["accounting.$agentOrganisationId.edit", ...($isOrderOrContainerCost ? ["procurement.$agentOrganisationId.edit"] : [])]);
    }

    public function asController(AgentPayment $agentPayment, ActionRequest $request): AgentPayment
    {
        $this->agentPayment = $agentPayment;
        $this->initialisation($agentPayment->organisation, $request);

        $purchaseOrder = self::needsReason($agentPayment) ? PurchaseOrder::find($agentPayment->purchase_order_id) : null;
        $agentPayment  = DB::transaction(function () use ($agentPayment, $purchaseOrder) {
            $agentPayment = $this->handle($agentPayment);

            if ($purchaseOrder) {
                MarkPurchaseOrderStage::audit($purchaseOrder, 'supplier_payment_removed', $agentPayment->auditSummary(), ['reason' => $this->validatedData['reason']]);
            }

            return $agentPayment;
        });

        if ($purchaseOrder) {
            NotifyBuyerOfAgentStageChange::run($purchaseOrder, $request->user(), fn () => __('Supplier payment of :amount removed. Reason: :reason', [
                'amount' => $agentPayment->currency->code.' '.number_format((float) $agentPayment->amount, 2),
                'reason' => $this->validatedData['reason'],
            ]));
        }

        return $agentPayment;
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
