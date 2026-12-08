<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 19 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentPayment;

use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\MarkPurchaseOrderStage;
use App\Actions\Procurement\PurchaseOrder\NotifyBuyerOfAgentStageChange;
use App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderPaidFromAgentLedger;
use App\Actions\SupplyChain\AgentInvoice\SyncAgentInvoiceChargesFromLedger;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\AgentPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * The agent corrects a line of a client's ledger (its date, type, order or container) and so takes it off the
 * list of lines to review. A line of goods still to arrive can be corrected with no date: it stays on the list until
 * its arrival date is set. The amount stays as recorded: a wrong amount is removed and recorded again.
 */
class UpdateAgentLedgerEntry extends OrgAction
{
    private AgentPayment $agentPayment;

    /**
     * @param  array{date?: string|null, type: string, purchase_order_id?: int|null, stock_delivery_id?: int|null, reference?: string|null, notes?: string|null}  $modelData
     */
    public function handle(AgentPayment $agentPayment, array $modelData): AgentPayment
    {
        $purchaseOrder   = ($purchaseOrderId = Arr::get($modelData, 'purchase_order_id')) ? PurchaseOrder::findOrFail($purchaseOrderId) : null;
        $formerContainer = $agentPayment->stock_delivery_id;
        $paidDatesBefore = SyncPurchaseOrderPaidFromAgentLedger::ledgerDatesFor([$agentPayment->purchase_order_id, $purchaseOrder?->id]);

        $date = Arr::get($modelData, 'date');

        $agentPayment->update([
            'date'              => $date,
            'type'              => AgentPaymentTypeEnum::from($modelData['type']),
            'purchase_order_id' => $purchaseOrder?->id,
            'supplier_id'       => $purchaseOrder?->supplier_id,
            'stock_delivery_id' => Arr::get($modelData, 'stock_delivery_id'),
            'org_stock_id'      => $modelData['type'] === AgentPaymentTypeEnum::PACKAGING->value && Arr::get($modelData, 'stock_delivery_id') ? Arr::get($modelData, 'org_stock_id') : null,
            'reference'         => Arr::get($modelData, 'reference'),
            'notes'             => Arr::get($modelData, 'notes'),
            'needs_review'      => !$date,
            'review_reason'     => $date ? null : ImportAgentLedgerExcel::DATE_NOT_SET,
        ]);

        StockDelivery::whereIn('id', array_filter(array_unique([$formerContainer, $agentPayment->stock_delivery_id])))
            ->get()
            ->each(fn (StockDelivery $stockDelivery) => SyncAgentInvoiceChargesFromLedger::run($stockDelivery));

        SyncPurchaseOrderPaidFromAgentLedger::runForOrders($paidDatesBefore);

        return $agentPayment;
    }

    public function rules(): array
    {
        $supplierPayments = implode(',', array_map(fn (AgentPaymentTypeEnum $type) => $type->value, array_filter(AgentPaymentTypeEnum::cases(), fn (AgentPaymentTypeEnum $type) => $type->isSupplierPayment())));

        return [
            'date'              => [Rule::requiredIf($this->agentPayment->date !== null), 'nullable', 'date', 'before_or_equal:today'],
            'type'              => ['required', Rule::enum(AgentPaymentTypeEnum::class)],
            'purchase_order_id' => Arr::get($this->agentPayment->data ?? [], 'source') === ImportAgentLedgerExcel::SOURCE
                ? ['nullable', 'integer']
                : ['nullable', 'integer', 'required_if:type,'.$supplierPayments],
            'stock_delivery_id' => ['nullable', 'integer'],
            'org_stock_id'      => ['nullable', 'integer'],
            'reference'         => ['nullable', 'string', 'max:255'],
            'notes'             => ['nullable', 'string', 'max:2000'],
            'reason'            => [Rule::requiredIf(fn () => $this->leavesItsOrder()), 'nullable', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * Moving a supplier payment to another order, or making it another type, takes it off its order as removing it does.
     */
    private function leavesItsOrder(): bool
    {
        return DeleteAgentPayment::needsReason($this->agentPayment)
            && ((int) $this->get('purchase_order_id') !== $this->agentPayment->purchase_order_id
                || !AgentPaymentTypeEnum::tryFrom((string) $this->get('type'))?->isSupplierPayment());
    }

    public function afterValidator(Validator $validator): void
    {
        $type = AgentPaymentTypeEnum::tryFrom((string) $this->get('type'));
        $feeMoves = $this->agentPayment->type !== AgentPaymentTypeEnum::AGENT_FEE || (int) $this->get('stock_delivery_id') !== (int) $this->agentPayment->stock_delivery_id;
        if ($type === AgentPaymentTypeEnum::AGENT_FEE && $feeMoves && $this->agentPayment->agent->chargesAgentFeeMonthly()) {
            $validator->errors()->add('type', __('This agent invoices its commission monthly: commission can not be charged on a container.'));
        }
        if ($type && $type->isMoneyIn() !== $this->agentPayment->type->isMoneyIn()) {
            $validator->errors()->add('type', __('Money in can not become money out, or the other way round: remove the line and record it again.'));
        }

        $movesMoney = $this->get('type') !== $this->agentPayment->type->value
            || (int) $this->get('purchase_order_id') !== (int) $this->agentPayment->purchase_order_id
            || (int) $this->get('stock_delivery_id') !== (int) $this->agentPayment->stock_delivery_id;
        if ($movesMoney && $this->agentPayment->isAskedForInMoneyRequest()) {
            $validator->errors()->add('type', __('A money request asks the client for this line: its type, order and container can not change until that request is cancelled or rejected.'));
        }

        if ($purchaseOrderId = $this->get('purchase_order_id')) {
            $belongs = PurchaseOrder::whereKey($purchaseOrderId)->where('agent_id', $this->agentPayment->agent_id)->where('organisation_id', $this->agentPayment->organisation_id)->exists();
            if (!$belongs) {
                $validator->errors()->add('purchase_order_id', __('Choose an order this client placed through you.'));
            }
        }

        if (!StoreAgentLedgerEntry::orgStockOfContainer($this->get('org_stock_id') ? (int) $this->get('org_stock_id') : null, $this->get('stock_delivery_id') ? (int) $this->get('stock_delivery_id') : null)) {
            $validator->errors()->add('org_stock_id', __('Choose a SKO on the container.'));
        }

        if ($stockDeliveryId = $this->get('stock_delivery_id')) {
            $belongs = StockDelivery::whereKey($stockDeliveryId)->where('agent_id', $this->agentPayment->agent_id)->where('organisation_id', $this->agentPayment->organisation_id)->exists();
            if (!$belongs) {
                $validator->errors()->add('stock_delivery_id', __('Choose a container of this client that comes through you.'));
            }
        }
    }

    public function authorize(ActionRequest $request): bool
    {
        $agentOrganisationId = $this->agentPayment->agent?->organisation_id;

        return $agentOrganisationId !== null
            && !$this->agentPayment->isRecordedByClient()
            && $request->user()->authTo("procurement.$agentOrganisationId.edit");
    }

    public function asController(AgentPayment $agentPayment, ActionRequest $request): AgentPayment
    {
        $this->agentPayment = $agentPayment;
        $this->initialisation($agentPayment->agent->organisation, $request);

        $formerOrder = DeleteAgentPayment::needsReason($agentPayment) ? PurchaseOrder::find($agentPayment->purchase_order_id) : null;
        $former      = $agentPayment->auditSummary();

        $reason      = Arr::pull($this->validatedData, 'reason');

        [$agentPayment, $order, $leftOrder] = DB::transaction(function () use ($agentPayment, $formerOrder, $former, $reason) {
            $agentPayment = $this->handle($agentPayment, $this->validatedData);
            $order        = DeleteAgentPayment::needsReason($agentPayment) ? PurchaseOrder::find($agentPayment->purchase_order_id) : null;
            $leftOrder    = $formerOrder && $formerOrder->id !== $order?->id;

            if ($leftOrder) {
                MarkPurchaseOrderStage::audit($formerOrder, 'supplier_payment_moved', $former, ['moved_to' => $order?->reference, 'reason' => $reason]);
                if ($order) {
                    MarkPurchaseOrderStage::audit($order, 'supplier_payment_moved', ['moved_from' => $formerOrder->reference], [...$agentPayment->auditSummary(), 'reason' => $reason]);
                }
            }

            return [$agentPayment, $order, $leftOrder];
        });

        if ($leftOrder) {
            NotifyBuyerOfAgentStageChange::run($formerOrder, $request->user(), fn () => $order
                ? __('Supplier payment moved to :order. Reason: :reason', ['order' => $order->reference, 'reason' => $reason])
                : __('Supplier payment taken off this order. Reason: :reason', ['reason' => $reason]));
        }

        return $agentPayment;
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
