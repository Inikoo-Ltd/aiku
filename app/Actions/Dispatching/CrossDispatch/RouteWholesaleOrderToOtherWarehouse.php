<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\Ordering\Order\UpdateState\MoveOrderLinesToOtherWarehouse;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Ordering\Order;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsObject;

class RouteWholesaleOrderToOtherWarehouse
{
    use AsObject;

    /**
     * HELP-5173. Where a wholesale order goes when it is sent to the warehouse, with nobody deciding: home when home
     * covers every line or no sister company switched on for wholesale can help; the sister company's warehouse whole,
     * one parcel, when it can ship all of it within the pair's shipping limit and no line is being made for it at home;
     * otherwise home, and the lines home cannot cover go on from the sister company that can take the most of them,
     * once the home note is raised. Partner orders between our companies never move. Reads only.
     *
     * @return array{whole: Organisation}|array{lines: array<int, int>, from: Organisation}|null
     */
    public function handle(Order $order): ?array
    {
        if ($order->shop->type !== ShopTypeEnum::B2B || $order->salesChannel?->code === 'intercompany') {
            return null;
        }

        $shortLines = $this->shortLines($order);
        $sisters    = $shortLines ? $this->sisters($order) : collect();
        if ($sisters->isEmpty() || MoveOrderLinesToOtherWarehouse::orderRefusal($order)) {
            return null;
        }

        $resolver  = ResolveCrossDispatch::make();
        $toProduce = DB::table('partner_shopping_list_items')
            ->whereIn('transaction_id', $order->transactions()->select('id'))
            ->whereNull('deleted_at')
            ->exists();
        foreach ($toProduce ? [] : $sisters as $sister) {
            if (!$resolver->handle($order, $sister)['refusals'] && !$resolver->shippingRefusal($order, $sister)) {
                return ['whole' => $sister];
            }
        }

        $best = null;
        foreach ($sisters as $sister) {
            $lines = array_values(array_intersect($shortLines, $resolver->movableLines($order, $sister)));
            if (count($lines) > count($best['lines'] ?? [])) {
                $best = ['lines' => $lines, 'from' => $sister];
            }
        }

        return $best;
    }

    /**
     * After the home note is raised, the short lines go on from the sister company a few minutes later, once the
     * customer's confirmation has gone out listing everything they ordered. A refusal by then (the home warehouse
     * started picking, the shipping limit on just these lines, stock taken meanwhile) leaves them at home as today.
     */
    public function sendShortLines(Order $order, array $route): void
    {
        if (!isset($route['lines'])) {
            return;
        }

        $orderId = $order->id;
        $fromId  = $route['from']->id;
        $lines   = $route['lines'];
        dispatch(function () use ($orderId, $fromId, $lines) {
            $order = Order::find($orderId);
            $from  = Organisation::find($fromId);
            if (!$order || !$from) {
                return;
            }

            try {
                MoveOrderLinesToOtherWarehouse::make()->handle($order, $from, $lines);
            } catch (ValidationException) {
                return;
            }
        })->afterCommit()->delay(now()->addMinutes(self::SPLIT_DELAY_MINUTES));
    }

    public const int SPLIT_DELAY_MINUTES = 3;

    /**
     * Product lines, not gifts and not made on demand, whose home SKOs cannot cover them.
     *
     * @return array<int, int>
     */
    private function shortLines(Order $order): array
    {
        return DB::table('transactions')
            ->join('products', 'products.id', 'transactions.model_id')
            ->join('product_has_org_stocks', 'product_has_org_stocks.product_id', 'transactions.model_id')
            ->join('org_stocks', 'org_stocks.id', 'product_has_org_stocks.org_stock_id')
            ->where('transactions.order_id', $order->id)
            ->where('transactions.model_type', 'Product')
            ->where('transactions.is_gift', false)
            ->whereNull('transactions.deleted_at')
            ->whereNull('org_stocks.deleted_at')
            ->where('products.is_on_demand', false)
            ->whereRaw('org_stocks.quantity_available < coalesce(product_has_org_stocks.quantity, 1) * (coalesce(transactions.quantity_ordered, 0) + coalesce(transactions.quantity_bonus, 0))')
            ->distinct()
            ->orderBy('transactions.id')
            ->pluck('transactions.id')
            ->all();
    }

    /** @return Collection<int, Organisation> */
    private function sisters(Order $order): Collection
    {
        return OrgPartner::where('organisation_id', $order->organisation_id)
            ->with('partner')
            ->orderBy('id')
            ->get()
            ->filter(fn (OrgPartner $orgPartner) => $orgPartner->isCrossDispatchEnabled() && $orgPartner->crossDispatchSettings()['allow_wholesale'])
            ->map(fn (OrgPartner $orgPartner) => $orgPartner->partner)
            ->filter()
            ->values();
    }
}
