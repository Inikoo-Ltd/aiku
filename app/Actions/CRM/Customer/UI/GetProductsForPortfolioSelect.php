<?php

namespace App\Actions\CRM\Customer\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCRMEditAuthorisation;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\UI\Portfolio\CustomerSalesChannelPortfolioTabsEnum;
use App\Http\Resources\CRM\ProductsForPortfolioSelectResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Services\QueryBuilder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class GetProductsForPortfolioSelect extends OrgAction
{
    use WithCRMEditAuthorisation;

    public function handle(CustomerSalesChannel $customerSalesChannel, $prefix = null): LengthAwarePaginator
    {
        $locale               = $customerSalesChannel->productTextsLocale();
        $translatedNameColumn = $locale ? "coalesce(nullif(btrim(products.name_i8n->>".DB::getPdo()->quote($locale)."), ''), products.name)" : null;

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) use ($translatedNameColumn) {
            // Get the type filter to determine how to filter products
            $type = Arr::get(request()->input('filter'), 'type');

            switch (strtolower($type)) {
                case 'department':
                    // Find products that belong to departments matching the search term
                    $query->whereHas('department', function ($query) use ($value) {
                        $query->whereAnyWordStartWith('product_categories.name', $value);
                    });
                    break;

                case 'family':
                    // Find products that belong to families matching the search term
                    $query->whereHas('family', function ($query) use ($value) {
                        $query->whereAnyWordStartWith('product_categories.name', $value);
                    });
                    break;

                case 'sub_department':
                    // Find products that belong to subdepartments matching the search term
                    $query->whereHas('subDepartment', function ($query) use ($value) {
                        $query->whereAnyWordStartWith('product_categories.name', $value);
                    });
                    break;

                case 'all':
                default:
                    // Search products by their own attributes (name, code, etc.)
                    $query->where(function ($query) use ($value, $translatedNameColumn) {
                        $query->where(fn ($query) => $query->whereAnyWordStartWith('products.name', $value))
                            ->when($translatedNameColumn, fn ($query) => $query->orWhere(fn ($query) => $query->whereAnyWordStartWith($translatedNameColumn, $value)))
                            ->orWhereStartWith('products.code', $value);
                    });
                    break;
            }
        });

        // Type filter - validates the type parameter
        $typeFilter = AllowedFilter::callback('type', function ($query, $value) {
            // This filter doesn't modify the query directly
            // It's used by the global search to determine filtering behavior
            $allowedTypes = ['all', 'department', 'family', 'sub_department'];
            if (!in_array(strtolower($value), $allowedTypes)) {
                // Default to 'all' if invalid type provided
                request()->merge(['filter' => array_merge(request()->input('filter', []), ['type' => 'all'])]);
            }
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(Product::class);

        $queryBuilder->where('products.is_for_sale', true);
        $queryBuilder->whereNot('products.state', ProductStateEnum::DISCONTINUED->value);

        $origin = CustomerSalesChannelPortfolioTabsEnum::BUNDLES->value;
        if (request()->input('origin') !== $origin) {
            $queryBuilder->where('products.shop_id', $customerSalesChannel->shop->id)
                ->whereNotIn('products.id', function ($subQuery) use ($customerSalesChannel) {
                    $subQuery->select('item_id')
                        ->from('portfolios')
                        ->where('status', true)
                        ->where('customer_sales_channel_id', $customerSalesChannel->id);
                });
        } else {
            $queryBuilder->where('products.shop_id', $customerSalesChannel->shop->id);
        }

        $queryBuilder->leftJoin('currencies', 'currencies.id', 'products.currency_id');


        $queryBuilder
            ->defaultSort('products.code')
            ->select([
                'products.id',
                'products.code',
                $translatedNameColumn ? DB::raw("$translatedNameColumn as name") : 'products.name',
                'products.price',
                'products.state',
                'products.created_at',
                'products.updated_at',
                'products.gross_weight',
                'products.rrp',
                'products.available_quantity',
                'products.web_images',
                'products.slug',
                'currencies.code as currency_code',
                'currencies.id as currency_id',
            ])
            ->leftJoin('product_stats', 'products.id', 'product_stats.product_id');

        return $queryBuilder->allowedSorts(['code', 'name', 'shop_slug', 'department_slug', 'family_slug'])
            ->allowedFilters([$globalSearch, $typeFilter])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }


    public function jsonResponse(LengthAwarePaginator $products): AnonymousResourceCollection
    {
        return ProductsForPortfolioSelectResource::collection($products);
    }

    public function asController(CustomerSalesChannel $customerSalesChannel, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromShop($customerSalesChannel->shop, $request);

        return $this->handle($customerSalesChannel);
    }

}
