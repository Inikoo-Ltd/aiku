<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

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
    public function handle(Order $order): ?array
    {
        if ($order->shop->type !== ShopTypeEnum::B2B || $order->salesChannel?->code === 'intercompany' || MoveOrderLinesToOtherWarehouse::orderRefusal($order)) {
            return null;
        }

        $notes = $order->deliveryNotes()->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)->get();
        if ($notes->isEmpty() || $notes->contains(fn (DeliveryNote $note) => $note->isCrossDispatch())) {
            return null;
        }

        $missing = $this->notPickedLines($order, $notes);
        if ($missing->isEmpty()) {
            return null;
        }

        $pairs = OrgPartner::where('organisation_id', $order->organisation_id)->with('partner')->orderBy('id')->get()
            ->filter(fn (OrgPartner $orgPartner) => $orgPartner->partner && $orgPartner->crossDispatchSettings()['wholesale_routing'] !== 'off');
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
            ? ResolveCrossDispatch::make()->shippingRefusalFor($order, $best['orgPartner']->partner, $goods, $weight)?->value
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
     * the product's price, before order discounts. Products made of several SKOs are left out: one missing part
     * does not tell what share of the product's price and weight it carries.
     *
     * @param  Collection<int, DeliveryNote>  $notes
     */
    private function notPickedLines(Order $order, Collection $notes): Collection
    {
        $missing = 'least(coalesce(delivery_note_items.quantity_not_picked, 0), greatest(delivery_note_items.quantity_required - coalesce(delivery_note_items.quantity_picked, 0), 0))';

        // ponytail: product list price, not the discounted line price; good enough for the pilot report
        return DB::table('delivery_note_items')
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
            ->orderBy('delivery_note_items.id')
            ->get([
                'transactions.id as transaction_id',
                'org_stocks.id as org_stock_id',
                'org_stocks.stock_id',
                'org_stocks.packed_in',
                DB::raw("$missing as quantity"),
                DB::raw("coalesce(products.price, 0) * $missing / product_has_org_stocks.quantity as goods_amount"),
                DB::raw("coalesce(transactions.estimated_weight, 0) * $missing / coalesce(nullif(delivery_note_items.quantity_required, 0), 1) as weight"),
            ])
            ->map(fn ($line) => tap($line, function ($line) {
                $line->quantity     = (float) $line->quantity;
                $line->goods_amount = (float) $line->goods_amount;
                $line->weight       = (float) $line->weight;
            }));
    }

    /**
     * The missing lines the sister company holds as the same SKO, with stock for them after the pair's minimum.
     *
     * @return array<int, array{transaction_id: int, org_stock_id: int, sister_org_stock_id: int, quantity: float, goods_amount: float, weight: float}>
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
                'goods_amount'        => round($line->goods_amount, 2),
                'weight'              => round($line->weight),
            ];
        }

        return $lines;
    }
}
