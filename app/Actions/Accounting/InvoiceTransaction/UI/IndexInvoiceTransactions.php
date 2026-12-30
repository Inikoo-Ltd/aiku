<?php

/*
 * author Arya Permana - Kirin
 * created on 20-03-2025-15h-51m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Accounting\InvoiceTransaction\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\WithMarginData;
use App\InertiaTable\InertiaTable;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\InvoiceTransaction;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;

class IndexInvoiceTransactions extends OrgAction
{
    use WithMarginData;

    public function handle(Invoice $invoice, $prefix = null, bool $withMargins = false): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('historic_assets.code', $value)
                    ->orWhereStartWith('historic_assets.name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(InvoiceTransaction::class);
        $queryBuilder->where('invoice_transactions.invoice_id', $invoice->id);
        $queryBuilder->leftJoin('historic_assets', 'invoice_transactions.historic_asset_id', 'historic_assets.id');
        $queryBuilder->leftJoin('assets', 'invoice_transactions.asset_id', 'assets.id');
        $queryBuilder->leftJoin('invoices', 'invoice_transactions.invoice_id', 'invoices.id');
        $queryBuilder->leftJoin('currencies', 'invoices.currency_id', 'currencies.id');
        $queryBuilder->leftJoin('packagings', function ($join) {
            $join->on('invoice_transactions.model_id', '=', 'packagings.id')
                ->where('invoice_transactions.model_type', '=', 'Packaging');
        });
        $queryBuilder->leftJoin('leaflets', function ($join) {
            $join->on('invoice_transactions.model_id', '=', 'leaflets.id')
                ->where('invoice_transactions.model_type', '=', 'Leaflet');
        });
        $queryBuilder->leftJoin('adjustments', function ($join) {
            $join->on('invoice_transactions.model_id', 'adjustments.id')->where('invoice_transactions.model_type', 'Adjustment');
        });
        $queryBuilder->orderByRaw("case invoice_transactions.model_type when 'Product' then 0 when 'Service' then 1 else 2 end");


        $queryBuilder
            ->defaultSort('invoice_transactions.id')
            ->select([
                'invoice_transactions.model_type',
                'invoice_transactions.model_id',
                'invoice_transactions.is_gift',
                'invoice_transactions.in_process',
                'invoice_transactions.data',
                /* Adjustments name themselves; everything else falls back through the
                   joined packaging and leaflet tables. */
                DB::raw("CASE WHEN invoice_transactions.model_type = 'Adjustment' THEN 'Adjustment' ELSE COALESCE(historic_assets.code, packagings.code) END as code"),
                DB::raw("CASE WHEN invoice_transactions.model_type = 'Adjustment' THEN concat('Adjustment (', adjustments.type, ')') ELSE COALESCE(historic_assets.name, packagings.name, leaflets.name) END as description"),
                'invoice_transactions.historic_asset_id',
                'assets.id as asset_id',
                'assets.shop_id as asset_shop_id',
                'invoice_transactions.quantity',
                'invoice_transactions.net_amount',
                'invoice_transactions.id',
                'invoice_transactions.recurring_bill_transaction_id',
                'currencies.code as currency_code',
                'currencies.id as currency_id'
            ]);

        if ($withMargins) {
            $queryBuilder->leftJoin('products', function ($join) {
                $join->on('assets.model_id', '=', 'products.id')->where('assets.model_type', 'Product');
            });
            $queryBuilder->leftJoin('transactions as margin_transactions', 'margin_transactions.id', '=', 'invoice_transactions.transaction_id');
            $queryBuilder->addSelect([
                'invoice_transactions.org_net_amount',
                DB::raw('('.$this->actualCostSql('invoice_transactions.transaction_id').') * invoice_transactions.quantity / NULLIF(margin_transactions.quantity_ordered, 0) as margin_actual_cost'),
                DB::raw($this->estimatedCostSql('invoice_transactions.quantity', 'margin_transactions.data').' as margin_estimated_cost'),
            ]);
        }

        $queryBuilder->with('model');

        return $queryBuilder
            ->allowedFilters([$globalSearch])
            ->allowedSorts(['code', 'description', 'quantity', 'net_amount'])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure($prefix = null, bool $withMargins = false): Closure
    {
        return function (InertiaTable $table) use ($prefix, $withMargins) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix . 'Page');
            }

            $table
                ->withGlobalSearch();

            $table->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'description', label: __('Description'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'quantity', label: __('Quantity'), canBeHidden: false, sortable: true, searchable: true, type: 'number');
            $table->column(key: 'net_amount', label: __('Net'), canBeHidden: false, sortable: true, searchable: true, type: 'number');
            if ($withMargins) {
                $table->column(key: 'margin', label: __('Profit margin'), canBeHidden: false, align: 'right');
            }
            $table->defaultSort('code');
        };
    }
}
