<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 19 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentInvoice;

use App\Actions\SupplyChain\Agent\UI\GetAgentCleanHandoverScore;
use App\Enums\Procurement\SupplierAgreedTerm\SupplierAgreedTermTypeEnum;
use App\Enums\SupplyChain\StockDeliveryInvoice\StockDeliveryInvoiceSourceEnum;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Procurement\OrgAgent;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\AgentInvoice;
use App\Models\SupplyChain\AgentPayment;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A container's invoice charges are the money the agent paid out for it, as recorded in its ledger: loading,
 * inland charges, packaging (of one SKO or of the whole container), inspections, samples, moulds, the agent fee
 * and other expenses. They follow the ledger until the costing takes them; a change sends them back for approval.
 */
class SyncAgentInvoiceChargesFromLedger
{
    use AsAction;

    public const float DEFAULT_AGENT_FEE_PERCENTAGE = 2;

    public function handle(StockDelivery $stockDelivery): ?AgentInvoice
    {
        /** @var AgentInvoice|null $agentInvoice */
        $agentInvoice = $stockDelivery->agentInvoice()->first();

        if (!$agentInvoice || !self::followsLedger($agentInvoice) || !self::chargesOpen($stockDelivery)) {
            return null;
        }

        self::dropAutomaticFeeWhenRecordedByHand($stockDelivery);

        $charges = self::ledgerLines($stockDelivery)
            ->map(fn (AgentPayment $line) => [
                'description'  => implode(' · ', array_filter([AgentPaymentTypeEnum::labels()[$line->type->value], $line->orgStock?->code, $line->notes])),
                'type'         => self::chargeType($line->type),
                'amount'       => round((float) $line->amount, 2),
                'ledger_id'    => $line->id,
                'org_stock_id' => $line->org_stock_id,
            ])
            ->values()
            ->all();

        if ($charges === ($agentInvoice->charges ?? [])) {
            return $agentInvoice;
        }

        ApproveAgentInvoiceCharges::clearApproval($agentInvoice);

        $chargesAmount = round(array_sum(array_column($charges, 'amount')), 2);
        $agentInvoice->update([
            'data'           => $agentInvoice->data,
            'charges'        => $charges,
            'charges_amount' => $chargesAmount,
            'total_amount'   => round((float) $agentInvoice->goods_amount + $chargesAmount, 2),
        ]);

        return $agentInvoice;
    }

    /**
     * A fee the agent recorded for the container (by hand or from its balance sheet) replaces the one worked out
     * when the invoice was issued, so the container is not charged twice.
     */
    private static function dropAutomaticFeeWhenRecordedByHand(StockDelivery $stockDelivery): void
    {
        $fees = AgentPayment::where('stock_delivery_id', $stockDelivery->id)->where('type', AgentPaymentTypeEnum::AGENT_FEE)->get();
        if ($fees->contains(fn (AgentPayment $fee) => !Arr::get($fee->data, 'agent_fee_of_invoice'))) {
            $fees->filter(fn (AgentPayment $fee) => Arr::get($fee->data, 'agent_fee_of_invoice'))->each(fn (AgentPayment $fee) => $fee->delete());
        }
    }

    /**
     * A container takes charges from the ledger until its costing takes them, also after it was dispatched.
     */
    public static function chargesOpen(StockDelivery $stockDelivery): bool
    {
        return !$stockDelivery->is_costed && !Arr::get($stockDelivery->data ?? [], ApplyAgentInvoiceCosting::APPLIED_AT);
    }

    /**
     * Only an invoice the agent issued in Aiku, in the agent's own currency, takes its charges from the ledger; one
     * our staff typed from the agent's paper invoice keeps the charges they typed.
     */
    public static function followsLedger(AgentInvoice $agentInvoice): bool
    {
        return $agentInvoice->source === StockDeliveryInvoiceSourceEnum::AGENT
            && $agentInvoice->currency_id === $agentInvoice->agent->organisation->currency_id;
    }

    /**
     * The agent fee of a container, each supplier's own fee percentage of its goods, else the client's (2 unless set),
     * less the client's CHO penalty on the goods of an order that missed clean hand over, written to the ledger
     * when the invoice is issued and kept in step when it is issued again. A fee the agent recorded by hand for
     * this container stands instead. An agent billed monthly charges its commission on its monthly invoice instead, so
     * its containers get no automatic fee; one already recorded before it was billed monthly is left as it is.
     */
    public static function recordAgentFee(AgentInvoice $agentInvoice): void
    {
        $stockDelivery = $agentInvoice->stockDelivery;
        $agent         = $agentInvoice->agent;

        if (!self::followsLedger($agentInvoice) || $agent->chargesAgentFeeMonthly()) {
            return;
        }

        $fees    = AgentPayment::where('stock_delivery_id', $stockDelivery->id)->where('type', AgentPaymentTypeEnum::AGENT_FEE)->get();
        $autoFee = $fees->first(fn (AgentPayment $fee) => Arr::get($fee->data, 'agent_fee_of_invoice'));
        if ($fees->contains(fn (AgentPayment $fee) => !Arr::get($fee->data, 'agent_fee_of_invoice'))) {
            self::dropAutomaticFeeWhenRecordedByHand($stockDelivery);

            return;
        }

        $goodsByPercentage = self::goodsByFeePercentage($agentInvoice);
        $amount            = round(array_sum(array_map(fn (array $goods) => $goods['amount'] * $goods['percentage'] / 100, $goodsByPercentage)), 2);

        if ($autoFee) {
            $autoFee->update(['amount' => $amount, 'notes' => self::feeNote($goodsByPercentage, $agentInvoice)]);

            return;
        }

        if ($amount <= 0) {
            return;
        }

        AgentPayment::create([
            'group_id'          => $agent->group_id,
            'agent_id'          => $agent->id,
            'organisation_id'   => $stockDelivery->organisation_id,
            'stock_delivery_id' => $stockDelivery->id,
            'type'              => AgentPaymentTypeEnum::AGENT_FEE,
            'date'              => $agentInvoice->date->toDateString(),
            'amount'            => $amount,
            'currency_id'       => $agentInvoice->currency_id,
            'reference'         => $agentInvoice->reference,
            'notes'             => self::feeNote($goodsByPercentage, $agentInvoice),
            'data'              => ['agent_fee_of_invoice' => $agentInvoice->id],
        ]);
    }

    /**
     * An invoice already issued follows the clean hand over of the orders whose goods it carries: when one passes or
     * misses CHO, its agent fee is worked out again, until the container's costing takes the charges.
     *
     * @param  iterable<int|null>  $purchaseOrderIds
     */
    public static function refreshAgentFeeOfPurchaseOrders(iterable $purchaseOrderIds): void
    {
        $ids = collect($purchaseOrderIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $stockDeliveryIds = DB::table('stock_delivery_items')
            ->whereNull('deleted_at')
            ->whereIn(DB::raw("(data->>'purchase_order_transaction_id')::bigint"), PurchaseOrderTransaction::whereIn('purchase_order_id', $ids)->select('id'))
            ->distinct()
            ->pluck('stock_delivery_id');

        AgentInvoice::with(['stockDelivery', 'agent.organisation'])
            ->whereIn('stock_delivery_id', $stockDeliveryIds)
            ->get()
            ->filter(fn (AgentInvoice $agentInvoice) => $agentInvoice->stockDelivery && self::followsLedger($agentInvoice) && self::chargesOpen($agentInvoice->stockDelivery))
            ->each(function (AgentInvoice $agentInvoice) {
                self::recordAgentFee($agentInvoice);
                self::run($agentInvoice->stockDelivery->refresh());
            });
    }

    /**
     * @return list<string>
     */
    public static function feeCalculationExplained(): array
    {
        return [
            __('Charged on the goods of a container when its invoice is issued.'),
            __("Uses the supplier's agent fee. If it is empty, the client's agent fee is used, or :percentage% if that is empty too.", ['percentage' => self::DEFAULT_AGENT_FEE_PERCENTAGE]),
            __("The goods of an order that missed clean hand over (CHO) are charged the fee less the client's CHO penalty, never below 0%."),
            __('A change applies to invoices issued after it. Reissue an existing invoice before dispatch to apply it.'),
            __('When an order passes or misses CHO after its invoice was issued, the fee is worked out again until the container is costed.'),
            __('A fee recorded by hand replaces it.'),
            __('An agent that invoices its commission monthly charges no fee on its containers; the commission still goes into each container costing.'),
        ];
    }

    /**
     * The commission an agent billed monthly earns on a container's goods, by the rule of its monthly invoice (supplier
     * fee, else the client's, else 2, no CHO penalty): never charged on the container, only taken into its costing.
     */
    public static function monthlyCommissionOfInvoice(AgentInvoice $agentInvoice): float
    {
        return round(array_sum(array_map(fn (array $goods) => $goods['amount'] * $goods['percentage'] / 100, self::goodsByFeePercentage($agentInvoice, false))), 2);
    }

    public static function clientFeePercentage(int $agentId, int $organisationId): float
    {
        $percentage = OrgAgent::where('agent_id', $agentId)->where('organisation_id', $organisationId)->value('agent_fee_percentage');

        return $percentage !== null ? (float) $percentage : self::DEFAULT_AGENT_FEE_PERCENTAGE;
    }

    public static function choPenaltyPercentage(int $agentId, int $organisationId): float
    {
        $percentage = OrgAgent::where('agent_id', $agentId)->where('organisation_id', $organisationId)->value('cho_penalty_percentage');

        return (float) $percentage;
    }

    /**
     * The invoice's goods grouped by the fee charged on them: a supplier's own agent fee, else the client's, less the
     * CHO penalty on the goods of an order that missed clean hand over.
     *
     * @return list<array{percentage: float, amount: float, missed_cho: list<string>}>
     */
    private static function goodsByFeePercentage(AgentInvoice $agentInvoice, bool $withChoPenalty = true): array
    {
        $clientPercentage = self::clientFeePercentage($agentInvoice->agent_id, $agentInvoice->organisation_id);
        $penalty          = $withChoPenalty ? self::choPenaltyPercentage($agentInvoice->agent_id, $agentInvoice->organisation_id) : 0.0;
        $lines            = collect($agentInvoice->lines ?? []);

        $items = DB::table('stock_delivery_items')
            ->leftJoin('supplier_products', 'supplier_products.id', '=', 'stock_delivery_items.supplier_product_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'supplier_products.supplier_id')
            ->leftJoin('purchase_order_transactions', fn ($join) => $join->on(DB::raw("(stock_delivery_items.data->>'purchase_order_transaction_id')::bigint"), '=', 'purchase_order_transactions.id'))
            ->whereIn('stock_delivery_items.id', $lines->pluck('stock_delivery_item_id')->filter()->all())
            ->get(['stock_delivery_items.id', 'suppliers.agent_fee_percentage', 'purchase_order_transactions.purchase_order_id'])
            ->keyBy('id');

        $missedChoReferences = $penalty > 0 ? self::ordersMissingCleanHandover($items->pluck('purchase_order_id')->filter()->unique()->all()) : collect();

        return $lines
            ->map(function (array $line) use ($items, $clientPercentage, $penalty, $missedChoReferences) {
                $item       = $items->get(Arr::get($line, 'stock_delivery_item_id'));
                $percentage = (float) ($item?->agent_fee_percentage ?? $clientPercentage);
                $missedCho  = $item?->purchase_order_id ? $missedChoReferences->get($item->purchase_order_id) : null;

                return [
                    'percentage' => $missedCho !== null ? max(0.0, $percentage - $penalty) : $percentage,
                    'amount'     => (float) Arr::get($line, 'amount', 0),
                    'missed_cho' => $missedCho,
                ];
            })
            ->groupBy(fn (array $line) => $line['percentage'].($line['missed_cho'] !== null ? ':missed_cho' : ''))
            ->map(fn ($group) => [
                'percentage' => $group->first()['percentage'],
                'amount'     => (float) $group->sum('amount'),
                'missed_cho' => $group->pluck('missed_cho')->filter()->unique()->sort()->values()->all(),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $purchaseOrderIds
     * @return \Illuminate\Support\Collection<int, string>
     */
    private static function ordersMissingCleanHandover(array $purchaseOrderIds): \Illuminate\Support\Collection
    {
        $cleanHandoverScore = GetAgentCleanHandoverScore::make();

        return PurchaseOrder::with('agent')
            ->whereIn('id', $purchaseOrderIds)
            ->get()
            ->filter(fn (PurchaseOrder $purchaseOrder) => (bool) $cleanHandoverScore->cleanHandoverMisses($purchaseOrder))
            ->pluck('reference', 'id');
    }

    /**
     * @param  list<array{percentage: float, amount: float, missed_cho: list<string>}>  $goodsByPercentage
     */
    private static function feeNote(array $goodsByPercentage, AgentInvoice $agentInvoice): string
    {
        $formatPercentage = fn (float $percentage) => rtrim(rtrim(number_format($percentage, 2), '0'), '.');
        $missedCho        = fn (array $goods) => $goods['missed_cho'] ? ' '.__('(:references missed CHO)', ['references' => implode(', ', $goods['missed_cho'])]) : '';

        if (count($goodsByPercentage) <= 1) {
            return __(':percentage% of the goods of :reference', [
                'percentage' => $formatPercentage($goodsByPercentage[0]['percentage'] ?? self::clientFeePercentage($agentInvoice->agent_id, $agentInvoice->organisation_id)),
                'reference'  => $agentInvoice->reference,
            ]).(isset($goodsByPercentage[0]) ? $missedCho($goodsByPercentage[0]) : '');
        }

        return __(':parts of the goods of :reference', [
            'parts'     => implode(', ', array_map(
                fn (array $goods) => __(':percentage% of :amount', ['percentage' => $formatPercentage($goods['percentage']), 'amount' => number_format($goods['amount'], 2)]).$missedCho($goods),
                $goodsByPercentage
            )),
            'reference' => $agentInvoice->reference,
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, AgentPayment>
     */
    public static function ledgerLines(StockDelivery $stockDelivery): \Illuminate\Support\Collection
    {
        $notCharges = array_merge(AgentPaymentTypeEnum::moneyInValues(), AgentPaymentTypeEnum::supplierPaymentValues());

        return AgentPayment::where('stock_delivery_id', $stockDelivery->id)
            ->whereNotIn('type', $notCharges)
            ->with('orgStock:id,code')
            ->orderBy('date')
            ->orderBy('id')
            ->get();
    }

    public static function chargeType(AgentPaymentTypeEnum $type): string
    {
        return match ($type) {
            AgentPaymentTypeEnum::PACKAGING, AgentPaymentTypeEnum::CONTAINER_SUPPLIES => SupplierAgreedTermTypeEnum::PACKING_CHARGE->value,
            AgentPaymentTypeEnum::MOULD_OR_LOGO => SupplierAgreedTermTypeEnum::MOULD_OR_TOOLING_CHARGE->value,
            AgentPaymentTypeEnum::SAMPLES       => SupplierAgreedTermTypeEnum::SAMPLE_CHARGE->value,
            AgentPaymentTypeEnum::INLAND_CHARGE => SupplierAgreedTermTypeEnum::LOCAL_DELIVERY_TO_PORT_CHARGE->value,
            default                             => UpdateAgentInvoiceCharges::CHARGE_OTHER,
        };
    }
}
