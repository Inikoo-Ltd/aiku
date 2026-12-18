<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 12 Nov 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\ShoppingAssistant;

use App\Actions\Catalogue\Product\GetProductIncomingStock;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Models\Catalogue\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * When an out of stock product is expected back, from what is on order for its stock. A date is
 * only given when it is reliable: a stock delivery on its way with an expected receiving date still
 * ahead, or an open purchase order line submitted in the last RECENT_MONTHS months whose order has
 * an expected arrival still ahead. On 12 Nov 2026 only 30-60% of recent open orders had a date,
 * hundreds of orders from 2021-2023 were still open and a third of the dates were already past, so
 * anything else is "on order, no reliable date" or "not on order", and the customer is offered an
 * answer from the purchasing team instead.
 *
 * A purchase order's expected arrival is the submit date plus the slowest line's lead time, and a
 * measured lead time can be far off (60 days expected, 270 to 416 measured on some lines in Nov
 * 2026), which put a Nag Champa restock in July 2027. An order date more than MAX_ORDER_DAYS ahead
 * is not reliable either: the product is "on order, no reliable date".
 *
 * Goods from a partner organisation have no purchase order: they are a partner request, then a
 * delivery from the partner. Those are dated as the website dates them (GetProductIncomingStock:
 * no date for a late or on hold line), under the same MAX_ORDER_DAYS, so the assistant does not say
 * "no date" under a product page that shows one (HELP-5327).
 *
 * A product made of several stocks is expected when the last of them arrives; if one of them has
 * no reliable date, the product has none.
 *
 * @return array{status: 'expected'|'on_order_no_date'|'not_on_order', date: ?CarbonImmutable}
 */
class GetProductRestockEstimate
{
    use AsAction;

    public const int RECENT_MONTHS = 9;

    public const int MAX_ORDER_DAYS = 180;


    private const array ON_ITS_WAY_DELIVERY_STATES = ['confirmed', 'ready_to_ship', 'dispatched'];

    private const array FINISHED_LINE_DELIVERY_STATES = ['received', 'checked', 'settled', 'placed', 'cancelled', 'not_received'];

    public function handle(Product $product): array
    {
        $orgStockIds = DB::table('product_has_org_stocks')->where('product_id', $product->id)->pluck('org_stock_id');
        if ($orgStockIds->isEmpty()) {
            return ['status' => 'not_on_order', 'date' => null];
        }

        $today    = now()->startOfDay();
        $latest   = $today->copy()->addDays(self::MAX_ORDER_DAYS);
        $fromPartners = collect(GetProductIncomingStock::make()->forOrgStocks($orgStockIds->all()))
            ->where('supplier_type', 'OrgPartner')
            ->where('type', '!=', 'purchase_order')
            ->groupBy('org_stock_id');
        $dates    = [];
        $onOrder  = false;

        foreach ($orgStockIds as $orgStockId) {
            $delivery = DB::table('stock_delivery_items')
                ->join('stock_deliveries', 'stock_deliveries.id', '=', 'stock_delivery_items.stock_delivery_id')
                ->where('stock_delivery_items.org_stock_id', $orgStockId)
                ->whereIn('stock_deliveries.state', self::ON_ITS_WAY_DELIVERY_STATES)
                ->whereNull('stock_deliveries.deleted_at')
                ->selectRaw("min(nullif(stock_deliveries.data->>'estimated_receiving_date', '')::date) filter (where nullif(stock_deliveries.data->>'estimated_receiving_date', '')::date >= ?) as expected, count(*) as lines", [$today->toDateString()])
                ->first();

            $order = DB::table('purchase_order_transactions')
                ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_transactions.purchase_order_id')
                ->where('purchase_order_transactions.org_stock_id', $orgStockId)
                ->whereIn('purchase_orders.state', PurchaseOrderStateEnum::openValues())
                ->where('purchase_orders.submitted_at', '>=', now()->subMonths(self::RECENT_MONTHS))
                ->whereNull('purchase_orders.deleted_at')
                ->where(fn ($query) => $query->whereNull('purchase_order_transactions.delivery_state')->orWhereNotIn('purchase_order_transactions.delivery_state', self::FINISHED_LINE_DELIVERY_STATES))
                ->selectRaw('min(purchase_orders.estimated_received_at::date) filter (where purchase_orders.estimated_received_at >= ? and purchase_orders.estimated_received_at < ?) as expected, count(*) as lines', [$today, $latest])
                ->first();

            $fromPartner     = $fromPartners->get($orgStockId, collect());
            $partnerExpected = $fromPartner
                ->reject(fn (array $line) => $line['is_overdue'])
                ->pluck('eta')
                ->filter(fn (?string $eta) => $eta && $eta >= $today->toDateString() && $eta < $latest->toDateString())
                ->min();

            $onOrder  = $onOrder || (int) $delivery->lines > 0 || (int) $order->lines > 0 || $fromPartner->isNotEmpty();
            $expected = collect([$delivery->expected, $order->expected, $partnerExpected])->filter()->min();

            if (!$expected) {
                return ['status' => $onOrder ? 'on_order_no_date' : 'not_on_order', 'date' => null];
            }

            $dates[] = CarbonImmutable::parse($expected);
        }

        return ['status' => 'expected', 'date' => collect($dates)->max()];
    }
}
