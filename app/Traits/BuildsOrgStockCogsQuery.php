<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 05 Aug 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Traits;

use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

trait BuildsOrgStockCogsQuery
{
    protected function joinDispatchedQuantity(Builder $query, string $pivot = 'pivot'): Builder
    {
        return $query
            ->leftJoin('org_stocks', 'org_stocks.id', '=', "$pivot.org_stock_id")
            ->leftJoinLateral($this->dispatchedQuantitySubQuery($pivot), 'dispatched');
    }

    protected function dispatchedQuantitySubQuery(string $pivot = 'pivot'): Builder
    {
        return DB::connection('aiku_no_sticky')->table('delivery_note_items')
            ->selectRaw('COALESCE(SUM(delivery_note_items.quantity_dispatched), 0) as quantity')
            ->whereColumn('delivery_note_items.transaction_id', 'invoice_transactions.transaction_id')
            ->whereColumn('delivery_note_items.org_stock_id', "$pivot.org_stock_id")
            ->where('delivery_note_items.state', '!=', DeliveryNoteItemStateEnum::CANCELLED->value);
    }

    /**
     * INI-484. The cost is in the SKO's company's currency. When another company's sale shipped it, the sale line's own
     * exchange is the wrong one, so the rate is the one its picks were booked at, which a free or cheap line also has.
     */
    protected function cogsSelects(): array
    {
        $cogsOrgCurrency = 'COALESCE(dispatched.quantity, 0) * COALESCE(org_stocks.sku_value, 0)';
        $hasOrgExchange  = 'invoice_transactions.org_exchange > 0';

        $fromOtherCompany = 'org_stocks.organisation_id <> invoice_transactions.organisation_id';
        $pickedExchange   = '(SELECT SUM(ABS(osm.grp_amount)) / NULLIF(SUM(ABS(osm.org_amount)), 0)
            FROM delivery_note_items picked_items
            JOIN pickings ON pickings.delivery_note_item_id = picked_items.id
            JOIN org_stock_movements osm ON osm.id = pickings.org_stock_movement_id
            WHERE picked_items.transaction_id = invoice_transactions.transaction_id AND picked_items.org_stock_id = org_stocks.id)';

        return [
            DB::raw("SUM($cogsOrgCurrency) as cogs_org_currency"),
            DB::raw("SUM(CASE WHEN $fromOtherCompany THEN $cogsOrgCurrency * COALESCE($pickedExchange, pivot.grp_net_amount / NULLIF(pivot.org_net_amount, 0), 0) WHEN $hasOrgExchange THEN $cogsOrgCurrency * invoice_transactions.grp_exchange / invoice_transactions.org_exchange ELSE 0 END) as cogs_grp_currency"),
        ];
    }
}
