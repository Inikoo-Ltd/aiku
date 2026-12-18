<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-17 13:17
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\CRM\CustomerClaim\UI;

use App\Actions\OrgAction;
use App\InertiaTable\InertiaTable;
use App\Models\CRM\CustomerClaim\CustomerClaimLine;
use App\Models\Goods\Stock;
use App\Models\Goods\StockFamily;
use App\Models\Inventory\OrgStock;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The Issues tab of an SKO or a master SKO family (HELP-5279): every customer claim line on an order
 * line whose delivery note items took this SKO (or an SKO of the family), newest first.
 */
class IndexCustomerClaimLinesInStock extends OrgAction
{
    public function handle(OrgStock|Stock|StockFamily $parent, ?string $prefix = null): LengthAwarePaginator
    {
        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('customer_claims.reference', $value)
                    ->orWhereAnyWordStartWith('customers.name', $value);
            });
        });

        $stockColumn = match (true) {
            $parent instanceof OrgStock    => 'org_stock_id',
            $parent instanceof StockFamily => 'stock_family_id',
            default                        => 'stock_id',
        };

        $query = QueryBuilder::for(CustomerClaimLine::class)
            ->join('customer_claims', 'customer_claims.id', '=', 'customer_claim_lines.customer_claim_id')
            ->whereExists(function ($query) use ($stockColumn, $parent) {
                $query->selectRaw('1')
                    ->from('delivery_note_items')
                    ->whereColumn('delivery_note_items.transaction_id', 'customer_claim_lines.transaction_id')
                    ->where("delivery_note_items.$stockColumn", $parent->id);
            })
            ->leftJoin('customers', 'customers.id', '=', 'customer_claims.customer_id')
            ->leftJoin('orders', 'orders.id', '=', 'customer_claims.order_id')
            ->leftJoin('shops', 'shops.id', '=', 'customer_claims.shop_id')
            ->leftJoin('organisations', 'organisations.id', '=', 'customer_claims.organisation_id')
            ->select([
                'customer_claim_lines.id',
                'customer_claim_lines.code',
                'customer_claim_lines.quantity',
                'customer_claim_lines.reason',
                'customer_claims.ulid',
                'customer_claims.reference',
                'customer_claims.state',
                'customer_claims.resolution',
                'customer_claims.created_at',
                'customers.name as customer_name',
                'customers.slug as customer_slug',
                'orders.reference as order_reference',
                'orders.slug as order_slug',
                'shops.code as shop_code',
                'shops.slug as shop_slug',
                'organisations.slug as organisation_slug',
            ]);

        $allowedSorts = ['created_at', 'reference', 'quantity'];

        if ($parent instanceof StockFamily) {
            $query->selectSub(function ($query) use ($parent) {
                $query->selectRaw("string_agg(DISTINCT stocks.code, ', ')")
                    ->from('delivery_note_items')
                    ->join('stocks', 'stocks.id', '=', 'delivery_note_items.stock_id')
                    ->whereColumn('delivery_note_items.transaction_id', 'customer_claim_lines.transaction_id')
                    ->where('delivery_note_items.stock_family_id', $parent->id);
            }, 'sko_codes');
            $allowedSorts[] = 'sko_codes';
        }

        return $query
            ->defaultSort('-created_at')
            ->allowedSorts($allowedSorts)
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(?string $prefix = null, bool $inFamily = false): Closure
    {
        return function (InertiaTable $table) use ($prefix, $inFamily) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState(['title' => __('No customer has claimed for this SKO')])
                ->column(key: 'state', label: '', type: 'icon', canBeHidden: false)
                ->column(key: 'reference', label: __('Claim'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'created_at', label: __('Date'), type: 'date', canBeHidden: false, sortable: true)
                ->column(key: 'shop_code', label: __('Shop'), canBeHidden: false)
                ->column(key: 'customer_name', label: __('Customer'), canBeHidden: false, searchable: true)
                ->column(key: 'order_reference', label: __('Order'), canBeHidden: false)
                ->column(key: 'code', label: __('Product'), canBeHidden: false);

            if ($inFamily) {
                $table->column(key: 'sko_codes', label: __('SKO'), canBeHidden: false, sortable: true);
            }

            $table
                ->column(key: 'quantity', label: __('Quantity'), type: 'number', canBeHidden: false, sortable: true)
                ->column(key: 'reason', label: __('Reason'), canBeHidden: false)
                ->column(key: 'resolution', label: __('Outcome'), canBeHidden: false);
        };
    }
}
