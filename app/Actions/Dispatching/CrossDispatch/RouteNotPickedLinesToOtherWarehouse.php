<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\CRM\Customer\Hydrators\CustomerHydrateBasket;
use App\Actions\CRM\Customer\PayOrderWithCustomerBalance;
use App\Actions\Dropshipping\CustomerClient\Hydrators\CustomerClientHydrateBasket;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\GenerateInvoiceFromOrder;
use App\Actions\Ordering\Order\UpdateOrderShippingEngineAsManual;
use App\Actions\Ordering\PreOrder\SplitOrderPreOrders;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Dispatching\CrossDispatch\CrossDispatchRefusalEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\Picking\PickingNotPickedReasonEnum;
use App\Enums\Dispatching\Picking\PickingTypeEnum;
use App\Enums\Ordering\Order\OrderChargesEngineEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Enums\Ordering\Transaction\TransactionStatusEnum;
use App\Models\Accounting\Invoice;
use App\Models\Ordering\Transaction;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use App\Actions\Ordering\Order\UpdateState\MoveOrderLinesToOtherWarehouse;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Ordering\Order;
use App\Models\Procurement\OrgPartner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

class RouteNotPickedLinesToOtherWarehouse
{
    use AsObject;

    /**
     * HELP-5173 pilot, shadow only. Most lines a wholesale order goes without are found missing by the picker, not
     * when the order goes to the warehouse, so the routing there never sees them. When the order is invoiced, the
     * lines its home pickers could not find are checked against each sister company with wholesale routing on: what
     * that warehouse could have sent on, its value at the customer's price and its weight, kept on the order for the
     * pilot report. Nothing moves; the customer is credited for those lines as today. A note shipped by the sister
     * company is never routed back. Null when there is nothing to record.
     *
     * @return array<string, mixed>|null
     */
    public function handle(Order $order, bool $live = false): ?array
    {
        if ($order->shop->type !== ShopTypeEnum::B2B || $order->salesChannel?->code === 'intercompany' || MoveOrderLinesToOtherWarehouse::orderRefusal($order)) {
            return null;
        }

        $notes = $order->deliveryNotes()->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)->get();
        if (
            $notes->count() !== 1
            || $notes->contains(fn (DeliveryNote $note) => $note->isCrossDispatch() || $note->type === DeliveryNoteTypeEnum::REPLACEMENT || $note->handling_blocked_at)
            || DB::table('delivery_note_order')->where('delivery_note_id', $notes->first()->id)->count() !== 1
        ) {
            return null;
        }

        $missing = $this->notPickedLines($order, $notes);
        if ($missing->isEmpty()) {
            return null;
        }

        $pairs = OrgPartner::where('organisation_id', $order->organisation_id)->with('partner')->orderBy('id')->get()
            ->filter(fn (OrgPartner $orgPartner) => $orgPartner->partner && ($live
                ? $orgPartner->crossDispatchSettings()['pick_time_routing'] && $orgPartner->isCrossDispatchEnabled() && $orgPartner->crossDispatchSettings()['allow_wholesale']
                : $orgPartner->crossDispatchSettings()['wholesale_routing'] !== 'off'));
        if ($pairs->isEmpty()) {
            return null;
        }

        $best = null;
        foreach ($pairs as $orgPartner) {
            $lines = $this->coveredLines($missing, $orgPartner);
            if (!$best || count($lines) > count($best['lines'])) {
                $best = ['orgPartner' => $orgPartner, 'lines' => $lines];
            }
        }

        $lines  = $best['lines'];
        $goods  = round(array_sum(array_column($lines, 'goods_amount')), 2);
        $weight = round(array_sum(array_column($lines, 'weight')));
        $reason = $lines
            ? ResolveCrossDispatch::make()->shippingRefusalFor($order, $best['orgPartner']->partner, $goods, $weight, ResolveCrossDispatch::make()->landedCostOf(array_map(fn (array $line) => ['org_stock_id' => $line['sister_org_stock_id'], 'quantity' => $line['quantity']], $lines)))?->value
            : 'sister_cannot_take_them';

        return [
            'decision'        => $reason ? 'home' : 'send',
            'reason'          => $reason,
            'organisation_id' => $best['orgPartner']->partner_id,
            'missing_lines'   => $missing->count(),
            'missing_amount'  => round($missing->sum('goods_amount'), 2),
            'lines'           => $lines,
            'goods_amount'    => $goods,
            'weight'          => $weight,
            'at'              => now()->toIso8601String(),
        ];
    }

    /**
     * HELP-5173. The live move, for pairs with pick_time_routing on: run inside the invoice's transaction, right after
     * the invoice credited the customer for the lines the home pickers could not find. Those lines go on a new order of
     * the same customer, linked to this one, at the price this order sold them for, paid from that credit and no more,
     * with no shipping, and raised in the sister company's warehouse, which checks stock, content, customs and the
     * shipping limit again. Only whole products of lines sold at their submitted price move. All or nothing: any
     * refusal throws, the caller's savepoint rolls it back, and the credit stays with the customer as today. Once per
     * order.
     *
     * @throws \Throwable
     */
    public function send(Order $order, Invoice $invoice): ?Order
    {
        if (Arr::has($order->data ?? [], 'pick_route_order_id')) {
            return null;
        }

        $decision = $this->handle($order, live: true);
        if (($decision['decision'] ?? null) !== 'send') {
            return null;
        }

        $sister    = Organisation::findOrFail($decision['organisation_id']);
        $released  = round(abs((float) $order->payments()->where('payments.type', PaymentTypeEnum::REFUND)->where('payments.reference', 'like', 'cu-%')
            ->where('payments.created_at', '>=', $invoice->created_at)->orderByDesc('payments.id')->value('payments.amount')), 2);
        $billed    = DB::table('invoice_transactions')->where('invoice_id', $invoice->id)->whereNotNull('transaction_id')->groupBy('transaction_id')->selectRaw('transaction_id, sum(net_amount) as net')->pluck('net', 'transaction_id');
        $originals = Transaction::whereIn('id', array_column($decision['lines'], 'transaction_id'))->get()->keyBy('id');

        $itemsPerLine = array_count_values(array_column($decision['lines'], 'transaction_id'));
        $lines        = [];
        foreach ($decision['lines'] as $line) {
            if ($itemsPerLine[$line['transaction_id']] > 1) {
                continue;
            }
            $original = $originals->get($line['transaction_id']);
            $units    = $line['units'];
            if (
                !$original || !$units || $original->agreed_unit_price !== null || (float) $original->quantity_bonus > 0 || $original->submitted_net_amount === null
                || (float) $original->submitted_quantity_ordered !== (float) $original->quantity_ordered
                || (float) $original->submitted_discount_factor !== (float) $original->current_discount_factor
            ) {
                continue;
            }

            $net = round((float) $original->submitted_net_amount - (float) ($billed[$original->id] ?? 0), 2);
            if ($net <= 0) {
                continue;
            }

            $lines[] = ['original' => $original, 'units' => $units, 'net' => $net];
        }

        if (!$lines || $released <= 0) {
            return null;
        }

        $splitOrder = SplitOrderPreOrders::make()->storeSiblingOrder($order);
        $splitOrder->update(['tax_category_id' => $order->tax_category_id, 'charges_engine' => OrderChargesEngineEnum::MANUAL]);
        UpdateOrderShippingEngineAsManual::run($splitOrder, ['shipping_amount' => 0]);

        foreach ($lines as ['original' => $original, 'units' => $units, 'net' => $net]) {
            $share = $units / (float) $original->quantity_ordered;
            $gross = round((float) $original->submitted_gross_amount * $share, 2);
            $copy  = $original->replicate(['invoice_id', 'source_id', 'source_alt_id', 'fetched_at', 'last_fetched_at', 'platform_transaction_id', 'settled_at', 'dispatched_at', 'cancelled_at', 'in_warehouse_at', 'fail_status', 'out_of_stock_in_basket_at']);
            $copy->fill([
                'order_id'                   => $splitOrder->id,
                'state'                      => TransactionStateEnum::SUBMITTED,
                'status'                     => TransactionStatusEnum::PROCESSING,
                'quantity_ordered'           => $units,
                'submitted_quantity_ordered' => $units,
                'quantity_bonus'             => 0,
                'quantity_dispatched'        => 0,
                'quantity_picked'            => 0,
                'quantity_fail'              => 0,
                'quantity_cancelled'         => 0,
                'out_of_stock_in_basket'     => false,
                'gross_amount'               => $gross,
                'submitted_gross_amount'     => $gross,
                'net_amount'                 => $net,
                'submitted_net_amount'       => $net,
                'org_net_amount'             => $net * (float) $original->org_exchange,
                'grp_net_amount'             => $net * (float) $original->grp_exchange,
                'estimated_weight'           => (float) $original->estimated_weight * $share,
                'profit_amount'              => $original->profit_amount === null ? null : round((float) $original->profit_amount * $share, 2),
                'commission_amount'          => $original->commission_amount === null ? null : round((float) $original->commission_amount * $share, 2),
                'submitted_at'               => now(),
            ]);
            $copy->save();
        }

        CalculateOrderTotalAmounts::run($splitOrder->refresh(), calculateDiscounts: false);
        $splitOrder->refresh();
        $this->takeOffTaxRounding($splitOrder, round((float) $splitOrder->total_amount - $released, 2));
        if ((float) $splitOrder->total_amount <= 0 || (float) $splitOrder->total_amount > $released) {
            throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::NOTHING_TO_DISPATCH->value]]);
        }

        PayOrderWithCustomerBalance::make()->handle($splitOrder, false);
        $splitOrder->refresh();
        if (round((float) $splitOrder->payment_amount, 2) < round((float) $splitOrder->total_amount, 2)) {
            throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::NOTHING_TO_DISPATCH->value]]);
        }

        $splitOrder->update([
            'state'        => OrderStateEnum::SUBMITTED,
            'status'       => OrderStatusEnum::PROCESSING,
            'submitted_at' => now(),
            'data'         => array_merge($splitOrder->data ?? [], ['split_from_order_id' => $order->id]),
        ]);
        RaiseCrossDispatchDeliveryNote::run($splitOrder->refresh(), $sister, true);

        $order->update([
            'data' => array_merge($order->refresh()->data ?? [], [
                'split_order_ids'     => array_merge(Arr::get($order->data, 'split_order_ids', []), [$splitOrder->id]),
                'pick_route_order_id' => $splitOrder->id,
                'pick_route_paid'     => round((float) $splitOrder->payment_amount, 2),
            ]),
        ]);
        MoveOrderLinesToOtherWarehouse::noteOnBoth($order->refresh(), $splitOrder->refresh(), $sister);
        $order->customer_client_id ? CustomerClientHydrateBasket::run($order->customer_client_id) : CustomerHydrateBasket::run($order->customer_id);

        return $splitOrder->refresh();
    }

    /**
     * HELP-5349. The credit is the difference of two totals whose tax was rounded apart, so the split order, taxed
     * once, can come out a penny dearer than the credit that pays for it, and was then refused. The dearest line gives
     * up that penny. Anything more than a penny per tax rate is not rounding and is still refused.
     */
    private function takeOffTaxRounding(Order $splitOrder, float $excess): void
    {
        if ($excess <= 0 || $excess > round($splitOrder->transactions()->where('model_type', 'Product')->distinct()->count('tax_category_id') * 0.01, 2)) {
            return;
        }

        $line = $splitOrder->transactions()->where('model_type', 'Product')->orderByDesc('net_amount')->orderBy('id')->first();
        $net  = round((float) $line->net_amount - $excess, 2);
        $line->update([
            'net_amount'           => $net,
            'submitted_net_amount' => $net,
            'org_net_amount'       => $net * (float) $line->org_exchange,
            'grp_net_amount'       => $net * (float) $line->grp_exchange,
        ]);
        CalculateOrderTotalAmounts::run($splitOrder->refresh(), calculateDiscounts: false);
        $splitOrder->refresh();
    }

    public function recordShadow(Order $order): void
    {
        $record = $this->handle($order);
        if (!$record) {
            return;
        }

        DB::update(
            "update orders set data = coalesce(data, '{}'::jsonb) || jsonb_build_object('pick_route_shadow', ?::jsonb) where id = ?",
            [json_encode($record), $order->id]
        );
    }

    /**
     * Product lines short on the home note, in SKOs, with the value and weight of what is missing. The missing
     * quantity is capped at what was required and not picked, since repeated not-picked pickings add up. Value at
     * what the whole line was sold for, read back from its submitted amounts as the invoice does: from picked on,
     * net_amount only holds what was picked, nothing for a missing line (HELP-5349). Products made of several SKOs
     * are left out: one missing part does not tell what share of the product's price and weight it carries.
     *
     * @param  Collection<int, DeliveryNote>  $notes
     */
    private function notPickedLines(Order $order, Collection $notes): Collection
    {
        $missing = 'least(coalesce(delivery_note_items.quantity_not_picked, 0), greatest(delivery_note_items.quantity_required - coalesce(delivery_note_items.quantity_picked, 0), 0))';

        $lines = DB::table('delivery_note_items')
            ->join('transactions', 'transactions.id', 'delivery_note_items.transaction_id')
            ->join('products', 'products.id', 'transactions.model_id')
            ->join('org_stocks', 'org_stocks.id', 'delivery_note_items.org_stock_id')
            ->join('product_has_org_stocks', fn ($join) => $join->on('product_has_org_stocks.product_id', 'products.id')->on('product_has_org_stocks.org_stock_id', 'org_stocks.id'))
            ->whereIn('delivery_note_items.delivery_note_id', $notes->pluck('id'))
            ->where('transactions.order_id', $order->id)
            ->where('transactions.model_type', 'Product')
            ->where('transactions.is_gift', false)
            ->whereNull('transactions.deleted_at')
            ->where('product_has_org_stocks.quantity', '>', 0)
            ->whereRaw('(select count(*) from product_has_org_stocks as parts where parts.product_id = products.id) = 1')
            ->whereRaw("$missing > 0")
            ->whereNull('delivery_note_items.waiting_warehouse_released_at')
            ->whereNull('delivery_note_items.waiting_warehouse_cleared_at')
            ->whereNull('delivery_note_items.replacement_reason')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('pickings')
                ->whereColumn('pickings.delivery_note_item_id', 'delivery_note_items.id')
                ->where('pickings.type', PickingTypeEnum::NOT_PICK->value)
                ->whereIn('pickings.not_picked_reason', [PickingNotPickedReasonEnum::CANCELLED_BY_CUSTOMER->value, PickingNotPickedReasonEnum::CANCELLED_BY_WAREHOUSE->value]))
            ->orderBy('delivery_note_items.id')
            ->get([
                'transactions.id as transaction_id',
                'org_stocks.id as org_stock_id',
                'org_stocks.stock_id',
                'org_stocks.packed_in',
                DB::raw("$missing as quantity"),
                DB::raw("$missing / product_has_org_stocks.quantity as units"),
                DB::raw("coalesce(transactions.estimated_weight, 0) * $missing / coalesce(nullif(delivery_note_items.quantity_required, 0), 1) as weight"),
            ]);
        if ($lines->isEmpty()) {
            return $lines;
        }

        $invoiceGenerator = GenerateInvoiceFromOrder::make();
        $productLines     = $invoiceGenerator->loadTransactions($order, null)->where('model_type', 'Product')->where('is_follow_on', false);
        $sold             = $invoiceGenerator->recalculateTransactionsTotals($productLines, null);

        return $lines->map(fn ($line) => tap($line, function ($line) use ($sold) {
            $soldLine           = $sold[$line->transaction_id] ?? null;
            $line->goods_amount = (float) ($soldLine['quantity'] ?? 0) > 0 ? (float) $soldLine['net_amount'] * (float) $line->units / (float) $soldLine['quantity'] : 0.0;
            $line->quantity     = (float) $line->quantity;
            $line->units        = floor((float) $line->units) == round((float) $line->units, 6) ? (int) round((float) $line->units) : 0;
            $line->weight       = (float) $line->weight;
        }));
    }

    /**
     * The missing lines the sister company holds as the same SKO, with stock for them after the pair's minimum.
     *
     * @return array<int, array{transaction_id: int, org_stock_id: int, sister_org_stock_id: int, quantity: float, units: int, goods_amount: float, weight: float}>
     */
    private function coveredLines(Collection $missing, OrgPartner $orgPartner): array
    {
        // ponytail: same stock and pack size; ResolveCrossDispatch also compares trade units, do that when this goes live
        $candidates = DB::table('org_stocks')
            ->where('organisation_id', $orgPartner->partner_id)
            ->whereIn('stock_id', $missing->pluck('stock_id')->filter()->unique())
            ->whereNull('deleted_at')
            ->whereIn('state', [OrgStockStateEnum::ACTIVE->value, OrgStockStateEnum::DISCONTINUING->value])
            ->get(['id', 'stock_id', 'packed_in', 'quantity_available'])
            ->groupBy('stock_id');

        $minimumStock = (float) $orgPartner->crossDispatchSettings()['minimum_stock'];
        $needed       = [];
        $lines        = [];
        foreach ($missing as $line) {
            $matches = $candidates->get($line->stock_id, collect());
            $sko     = $matches->count() === 1 ? $matches->first() : null;
            if (!$sko || (string) $sko->packed_in !== (string) $line->packed_in) {
                continue;
            }

            if ((float) $sko->quantity_available - $minimumStock < ($needed[$sko->id] ?? 0) + $line->quantity) {
                continue;
            }

            $needed[$sko->id] = ($needed[$sko->id] ?? 0) + $line->quantity;
            $lines[]          = [
                'transaction_id'      => $line->transaction_id,
                'org_stock_id'        => $line->org_stock_id,
                'sister_org_stock_id' => $sko->id,
                'quantity'            => $line->quantity,
                'units'               => $line->units,
                'goods_amount'        => round($line->goods_amount, 2),
                'weight'              => round($line->weight),
            ];
        }

        return $lines;
    }
}
