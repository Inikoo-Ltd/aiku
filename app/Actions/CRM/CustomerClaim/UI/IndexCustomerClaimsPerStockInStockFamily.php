<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\CustomerClaim\UI;

use App\Actions\OrgAction;
use App\InertiaTable\InertiaTable;
use App\Models\Goods\Stock;
use App\Models\Goods\StockFamily;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The Issues tab of a master SKO family, by SKO (HELP-5279): how many customer claim lines each SKO of
 * the family had (the rows its own Issues tab lists), most claimed first.
 */
class IndexCustomerClaimsPerStockInStockFamily extends OrgAction
{
    public function handle(StockFamily $stockFamily, ?string $prefix = null): LengthAwarePaginator
    {
        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('stocks.code', $value)
                    ->orWhereAnyWordStartWith('stocks.name', $value);
            });
        });

        return QueryBuilder::for(Stock::class)
            ->join('delivery_note_items', 'delivery_note_items.stock_id', '=', 'stocks.id')
            ->join('customer_claim_lines', 'customer_claim_lines.transaction_id', '=', 'delivery_note_items.transaction_id')
            ->join('customer_claims', 'customer_claims.id', '=', 'customer_claim_lines.customer_claim_id')
            ->where('stocks.stock_family_id', $stockFamily->id)
            ->groupBy('stocks.id')
            ->select([
                'stocks.id',
                'stocks.slug',
                'stocks.code',
                'stocks.name',
                DB::raw('count(distinct customer_claim_lines.id) as claims'),
                DB::raw('max(customer_claims.created_at) as last_claim_at'),
            ])
            ->defaultSort('-claims')
            ->allowedSorts(['code', 'claims', 'last_claim_at'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->column(key: 'code', label: __('SKO'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'name', label: __('Name'), canBeHidden: false, searchable: true)
                ->column(key: 'claims', label: __('Claims'), type: 'number', canBeHidden: false, sortable: true)
                ->column(key: 'last_claim_at', label: __('Last claim'), type: 'date', canBeHidden: false, sortable: true);
        };
    }
}
