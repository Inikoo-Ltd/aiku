<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierShareLink\UI;

use App\InertiaTable\InertiaTable;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierProduct;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The Compliance tab as a standard table: the products on the supplier's open orders and in its plan for next orders
 * (GetSupplierPortalCompliance, worked out in PHP), paged by their ids, one column per document. The capsules narrow
 * it to the products needing the supplier, on open orders or in the plan.
 */
class IndexSupplierPortalCompliance
{
    use AsObject;

    /**
     * @var Collection<int, array<string, mixed>>|null
     */
    private ?Collection $products = null;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function products(Supplier $supplier): Collection
    {
        return $this->products ??= collect(GetSupplierPortalCompliance::make()->handle($supplier)['products'])->keyBy('id');
    }

    /**
     * @return array<string, string>
     */
    private static function filterLabels(): array
    {
        return ['needs_attention' => __('Needs your attention'), 'open_orders' => __('On open orders'), 'in_plan' => __('In the plan')];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function filtered(Supplier $supplier, ?string $filter): Collection
    {
        return match ($filter) {
            'needs_attention' => $this->products($supplier)->where('needs_attention', true),
            'open_orders'     => $this->products($supplier)->filter(fn (array $product) => $product['open_orders'] !== []),
            'in_plan'         => $this->products($supplier)->where('in_plan', true),
            default           => $this->products($supplier),
        };
    }

    /**
     * @return array{facets: array{state: list<array{value: string, label: string, count: int}>}, active_facets: array{state: string|null}}
     */
    public function facets(Supplier $supplier, string $prefix): array
    {
        return [
            'facets'        => ['state' => collect(self::filterLabels())->map(fn (string $label, string $filter) => [
                'value' => $filter,
                'label' => $label,
                'count' => $this->filtered($supplier, $filter)->count(),
            ])->values()->all()],
            'active_facets' => ['state' => $this->selectedFilter($prefix)],
        ];
    }

    private function selectedFilter(?string $prefix): ?string
    {
        $filter = request()->input(($prefix ? $prefix.'_' : '').'facets.state');

        return array_key_exists((string) $filter, self::filterLabels()) ? $filter : null;
    }

    public function handle(Supplier $supplier, ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($query) => $query->whereStartWith('supplier_products.code', $value)->orWhereAnyWordStartWith('supplier_products.name', $value));
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $products = $this->products($supplier);
        $ids      = $this->filtered($supplier, $this->selectedFilter($prefix))->keys()->map(fn ($id) => (int) $id);

        $rows = QueryBuilder::for(SupplierProduct::query()->where('supplier_products.supplier_id', $supplier->id)->whereIn('supplier_products.id', $ids))
            ->defaultSort('code')
            ->select(['supplier_products.id', 'supplier_products.code', 'supplier_products.name'])
            ->allowedSorts(['code', 'name'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix)
            ->withQueryString();

        $rows->setCollection($rows->getCollection()->map(fn (SupplierProduct $product) => $products->get($product->id)));

        return $rows;
    }

    public function tableStructure(?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('product'), __('products')])
                ->column(key: 'code', label: __('Product'), canBeHidden: false, sortable: true, searchable: true);

            foreach (GetSupplierPortalCompliance::make()->documentTypes() as $type) {
                $table->column(key: 'document_'.$type['value'], label: $type['label'], canBeHidden: false, align: 'center');
            }

            $table->defaultSort('code');
        };
    }
}
