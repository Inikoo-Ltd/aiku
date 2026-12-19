<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\UI;

use App\Actions\OrgAction;
use App\Actions\Production\Artefact\GetArtefactUnitCost;
use App\Actions\Production\Production\UI\ShowArtisansDashboard;
use App\Actions\Traits\Authorisations\WithCRMAuthorisation;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Product;
use App\Models\CRM\Customer;
use App\Models\Production\Production;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * HELP-5159: the products only this customer may buy, with what they sold in the last year and, for who may see
 * margins, what one costs to make (GetArtefactUnitCost) against the price really invoiced, or the list price when
 * nothing was invoiced. No cost means no margin: a recipe with a gap never reads as profit. The breakdown behind the
 * cost carries what each step was paid only for who may see artisan pay.
 */
class IndexCustomerBespokeProducts extends OrgAction
{
    use WithCRMAuthorisation;

    public function handle(Customer $parent, ?string $prefix = null, bool $withCost = false): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('products.code', $value)
                    ->orWhereAnyWordStartWith('products.name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $sales = DB::table('invoice_transactions')
            ->join('invoices', 'invoices.id', '=', 'invoice_transactions.invoice_id')
            ->where('invoice_transactions.customer_id', $parent->id)
            ->where('invoice_transactions.model_type', 'Product')
            ->where('invoice_transactions.quantity', '>', 0)
            ->whereNull('invoice_transactions.deleted_at')
            ->where('invoices.type', InvoiceTypeEnum::INVOICE->value)
            ->whereNull('invoices.deleted_at')
            ->where('invoice_transactions.date', '>=', now()->subYear())
            ->groupBy('invoice_transactions.model_id')
            ->selectRaw('invoice_transactions.model_id as product_id, sum(invoice_transactions.quantity) as quantity_sold, sum(invoice_transactions.net_amount) / sum(invoice_transactions.quantity) as average_price');

        $shopCurrency = $parent->shop->currency->code;
        $sameCurrency = $shopCurrency === $parent->organisation->currency->code;
        $production   = Production::where('organisation_id', $parent->organisation_id)->first();
        $withPay      = $withCost && $production && request()->user() && ShowArtisansDashboard::canSeeArtisanPay(request()->user(), $production);

        return QueryBuilder::for(self::exclusiveProducts($parent))
            ->leftJoinSub($sales, 'sales', 'sales.product_id', '=', 'products.id')
            ->select([
                'products.id',
                'products.organisation_id',
                'products.slug',
                'products.code',
                'products.name',
                'products.state',
                'products.price',
                'sales.quantity_sold',
                'sales.average_price',
            ])
            ->with('tradeUnits')
            ->defaultSort('code')
            ->allowedSorts(['code', 'name', 'price', 'quantity_sold', 'average_price'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString()
            ->through(function (Product $product) use ($withCost, $withPay, $shopCurrency, $sameCurrency) {
                $product->setAttribute('currency_code', $shopCurrency)->setAttribute('is_made', null)->setAttribute('cost', null)->setAttribute('cost_gaps', [])->setAttribute('cost_breakdown', null)->setAttribute('margin', null);
                if (!$withCost) {
                    return $product;
                }

                $made  = GetArtefactUnitCost::make()->forProduct($product);
                $price = (float) ($product->average_price ?? $product->price);

                return $product
                    ->setAttribute('is_made', $made !== null)
                    ->setAttribute('cost', $sameCurrency ? $made['cost'] ?? null : null)
                    ->setAttribute('cost_gaps', $made['gaps'] ?? [])
                    ->setAttribute('cost_breakdown', $made && $sameCurrency ? [
                        'materials' => $made['materials'],
                        'labour'    => $made['labour'],
                        'steps'     => $withPay ? $made['steps'] : [],
                        'paid_days' => GetArtefactUnitCost::PAID_LOOK_BACK_DAYS,
                    ] : null)
                    ->setAttribute('margin', $sameCurrency && isset($made['cost']) && $price > 0 ? round(1 - $made['cost'] / $price, 4) : null);
            });
    }

    /**
     * Products exclusive to the customer: its own (exclusive_for_customer_id) and the ones shared with it.
     *
     * @return Builder<Product>
     */
    public static function exclusiveProducts(Customer $customer): Builder
    {
        return Product::query()->whereIn(
            'products.id',
            DB::table('products')->where('exclusive_for_customer_id', $customer->id)->select('id')
                ->union(DB::table('product_has_exclusive_customers')->where('customer_id', $customer->id)->select('product_id'))
        );
    }

    public function tableStructure(?string $prefix = null, bool $withCost = false): Closure
    {
        return function (InertiaTable $table) use ($prefix, $withCost) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState(['title' => __('No bespoke products yet')])
                ->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'quantity_sold', label: __('Sold (12 months)'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'price', label: __('Price'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'average_price', label: __('Invoiced price'), tooltip: __('Average price invoiced to this customer in the last 12 months'), canBeHidden: false, sortable: true, align: 'right');

            if ($withCost) {
                $table
                    ->column(key: 'cost', label: __('Cost to make'), tooltip: __('Recipe materials plus labour as paid in the last :days days, before overheads', ['days' => GetArtefactUnitCost::PAID_LOOK_BACK_DAYS]), canBeHidden: false, align: 'right')
                    ->column(key: 'margin', label: __('Profit margin'), tooltip: __('On the invoiced price, or the price when nothing was invoiced'), canBeHidden: false, align: 'right');
            }
        };
    }
}
