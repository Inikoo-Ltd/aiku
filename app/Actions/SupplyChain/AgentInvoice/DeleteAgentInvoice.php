<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-01 16:47
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\AgentInvoice;

use App\Actions\GoodsIn\StockDelivery\RemoveStockDeliveryAttachment;
use App\Actions\OrgAction;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Enums\SupplyChain\StockDeliveryInvoice\StockDeliveryInvoiceSourceEnum;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\AgentInvoice;
use App\Models\SupplyChain\AgentPayment;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Deletes the invoice an agent made for a container still in process, with the agent fee worked out from it. Charges
 * the agent recorded itself stay in its ledger. The reason is kept in the container's history and the number is never
 * given to another invoice.
 */
class DeleteAgentInvoice extends OrgAction
{
    public const string LAST_NUMBER = 'last_agent_invoice_number';

    /**
     * Why the invoice can not be deleted, or null when it can.
     */
    public static function refusal(AgentInvoice $agentInvoice): ?string
    {
        $stockDelivery = $agentInvoice->stockDelivery;

        return match (true) {
            $agentInvoice->source !== StockDeliveryInvoiceSourceEnum::AGENT      => __('Only an invoice the agent made in Aiku can be deleted'),
            $stockDelivery->state !== StockDeliveryStateEnum::IN_PROCESS         => __('The invoice can be deleted only while the container is in process'),
            !SyncAgentInvoiceChargesFromLedger::chargesOpen($stockDelivery)      => __('The invoice is already in the costing of the container'),
            $stockDelivery->agentPayments()->exists()                            => __('The container has payments, remove them first'),
            !empty($agentInvoice->charges) && ApproveAgentInvoiceCharges::isApproved($agentInvoice) => __('The charges of this invoice are already approved by the organisation paying them'),
            AgentPayment::idsAskedForInMoneyRequest(self::automaticFees($agentInvoice)) !== [] => __('The agent fee of this invoice is in a money request, cancel the money request first'),
            default                                                              => null,
        };
    }

    /**
     * @return Collection<int, AgentPayment>
     */
    private static function automaticFees(AgentInvoice $agentInvoice): Collection
    {
        return AgentPayment::where('stock_delivery_id', $agentInvoice->stock_delivery_id)
            ->where('type', AgentPaymentTypeEnum::AGENT_FEE)
            ->where('data->agent_fee_of_invoice', $agentInvoice->id)
            ->get();
    }

    /**
     * @throws ValidationException
     */
    public function handle(AgentInvoice $agentInvoice, string $reason): void
    {
        DB::transaction(function () use ($agentInvoice, $reason) {
            $agent         = Agent::whereKey($agentInvoice->agent_id)->lockForUpdate()->firstOrFail();
            $stockDelivery = $agentInvoice->stockDelivery()->lockForUpdate()->firstOrFail();
            $agentInvoice  = AgentInvoice::whereKey($agentInvoice->id)->lockForUpdate()->firstOrFail();
            $agentInvoice->setRelation('stockDelivery', $stockDelivery);

            if ($refusal = self::refusal($agentInvoice)) {
                throw ValidationException::withMessages(['invoice' => $refusal]);
            }

            $agent->updateQuietly(['data' => [
                ...($agent->data ?? []),
                self::LAST_NUMBER => max((int) Arr::get($agent->data, self::LAST_NUMBER), (int) $agentInvoice->number),
            ]]);

            self::automaticFees($agentInvoice)->each(fn (AgentPayment $fee) => $fee->delete());

            if (Arr::get($stockDelivery->data, 'invoice_number') === $agentInvoice->reference) {
                $stockDelivery->update(['data' => Arr::except($stockDelivery->data, ['invoice_number', 'invoice_date'])]);
            }

            RemoveStockDeliveryAttachment::audit($stockDelivery, 'agent_invoice_deleted', [
                'invoice'  => $agentInvoice->reference,
                'date'     => $agentInvoice->date->toDateString(),
                'currency' => $agentInvoice->currency->code,
                'goods'    => (float) $agentInvoice->goods_amount,
                'charges'  => (float) $agentInvoice->charges_amount,
                'total'    => (float) $agentInvoice->total_amount,
            ], ['reason' => $reason]);

            $agentInvoice->delete();
        });
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo("procurement.{$this->organisation->id}.edit");
    }

    /**
     * @throws ValidationException
     */
    public function asController(Organisation $organisation, AgentInvoice $agentInvoice, ActionRequest $request): void
    {
        abort_unless($organisation->agent?->id === $agentInvoice->agent_id, 404);
        $this->initialisation($organisation, $request);

        $this->handle($agentInvoice, $this->validatedData['reason']);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
