<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 09 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentInvoice;

use App\Actions\OrgAction;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Enums\SupplyChain\StockDeliveryInvoice\StockDeliveryInvoiceSourceEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\AgentInvoice;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Makes, or makes again, the invoice an agent issues for a container, from the container's lines as they stand.
 * It can be made again while the container is still at the agent, and keeps its number; once the container is
 * dispatched the invoice is what was invoiced and does not change.
 */
class StoreAgentInvoice extends OrgAction
{
    use WithAgentOrganisation;

    public const array OPEN_STATES = [
        StockDeliveryStateEnum::IN_PROCESS,
        StockDeliveryStateEnum::CONFIRMED,
        StockDeliveryStateEnum::READY_TO_SHIP,
    ];

    /**
     * @throws ValidationException
     */
    public function handle(Agent $agent, StockDelivery $stockDelivery): AgentInvoice
    {
        if ($stockDelivery->agent_id !== $agent->id) {
            throw ValidationException::withMessages(['invoice' => __('This container is not one of this agent.')]);
        }

        if (!in_array($stockDelivery->state, self::OPEN_STATES, true)) {
            throw ValidationException::withMessages(['invoice' => __('The container has left the agent, its invoice can no longer change.')]);
        }

        $lines = self::invoiceLines($stockDelivery);

        if ($lines === []) {
            throw ValidationException::withMessages(['invoice' => __('The container has no lines to invoice.')]);
        }

        $agentInvoice = DB::transaction(function () use ($agent, $stockDelivery, $lines) {
            $lockedAgent = Agent::whereKey($agent->id)->lockForUpdate()->firstOrFail();

            $agentInvoice = $stockDelivery->agentInvoice()->first();

            $number = $agentInvoice?->number
                ?? (max((int) AgentInvoice::where('agent_id', $agent->id)->max('number'), (int) Arr::get($lockedAgent->data, DeleteAgentInvoice::LAST_NUMBER)) + 1);

            $agentInvoice = AgentInvoice::updateOrCreate(
                ['stock_delivery_id' => $stockDelivery->id],
                [
                    'group_id'        => $agent->group_id,
                    'agent_id'        => $agent->id,
                    'organisation_id' => $stockDelivery->organisation_id,
                    'number'          => $number,
                    'source'          => StockDeliveryInvoiceSourceEnum::AGENT,
                    'reference'       => strtoupper($agent->organisation->code).'-INV-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT),
                    'date'            => now()->toDateString(),
                    'currency_id'     => $stockDelivery->currency_id,
                    'number_lines'    => count($lines),
                    'goods_amount'    => $goodsAmount = round(array_sum(array_column($lines, 'amount')), 2),
                    'total_amount'    => round($goodsAmount + (float) ($agentInvoice?->charges_amount ?? 0), 2),
                    'lines'           => $lines,
                ]
            );

            $data = $stockDelivery->data ?? [];
            data_set($data, 'invoice_number', $agentInvoice->reference);
            data_set($data, 'invoice_date', $agentInvoice->date->toDateString());
            $stockDelivery->update(['data' => $data]);

            SyncAgentInvoiceChargesFromLedger::recordAgentFee($agentInvoice);
            SyncAgentInvoiceChargesFromLedger::run($stockDelivery->refresh());

            return $agentInvoice;
        });

        return $agentInvoice->refresh();
    }

    /**
     * @return array<int, array{stock_delivery_item_id: int, org_stock_id: int|null, code: string|null, name: string|null, quantity: float, unit_price: float, amount: float}>
     */
    public static function matchesContainer(AgentInvoice $agentInvoice, StockDelivery $stockDelivery): bool
    {
        $key = fn (array $line) => $line['stock_delivery_item_id'].':'.round((float) $line['quantity'], 4).':'.round((float) $line['amount'], 2);

        return collect($agentInvoice->lines)->map($key)->sort()->values()->all()
            === collect(self::invoiceLines($stockDelivery))->map($key)->sort()->values()->all();
    }

    public static function invoiceLines(StockDelivery $stockDelivery): array
    {
        $items = $stockDelivery->items()
            ->where('state', '!=', StockDeliveryItemStateEnum::CANCELLED)
            ->with('orgStock:id,code,name')
            ->orderBy('id')
            ->get();

        $replacementLines = PurchaseOrderTransaction::query()
            ->whereIn('id', $items->map(fn (StockDeliveryItem $item) => Arr::get($item->data, 'purchase_order_transaction_id'))->filter()->unique()->values())
            ->where('is_replacement', true)
            ->get(['id', 'is_free_replacement'])
            ->keyBy('id');

        return $items
            ->map(function (StockDeliveryItem $item) use ($replacementLines) {
                $replacementLine = $replacementLines->get((int) Arr::get($item->data, 'purchase_order_transaction_id'));

                return [
                    'stock_delivery_item_id' => $item->id,
                    'org_stock_id' => $item->org_stock_id,
                    'code'         => $item->orgStock?->code,
                    'name'         => $item->orgStock?->name,
                    'quantity'     => (float) $item->unit_quantity,
                    'unit_price'   => (float) $item->unit_quantity > 0 ? round((float) $item->net_amount / (float) $item->unit_quantity, 4) : 0.0,
                    'amount'       => (float) $item->net_amount,
                    'is_replacement' => $replacementLine !== null,
                    'is_free'        => (bool) $replacementLine?->is_free_replacement,
                ];
            })
            ->values()
            ->all();
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo("procurement.{$this->organisation->id}.edit");
    }

    /**
     * @throws ValidationException
     */
    public function asController(Organisation $organisation, StockDelivery $stockDelivery, ActionRequest $request): AgentInvoice
    {
        $this->initialisation($organisation, $request);
        $agent = $this->getOrganisationAgent($organisation);
        abort_unless($agent, 404);

        return $this->handle($agent, $stockDelivery);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
