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
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The products of the plan for next orders (GetSupplierPortalOrderPlan) as a standard table: the plan is worked out
 * from the forecasts in PHP, so the table pages through the supplier's products whose ids are in it, in the plan's own
 * order (expected first, soonest first) unless sorted by code or name. The capsules are the months of the plan and
 * Later. The plan is worked out once per instance, for the rows, the capsules and the cards above the table.
 */
class IndexSupplierPortalOrderPlan
{
    use AsObject;

    private const string LATER = 'later';

    /**
     * @var array<string, mixed>|null
     */
    private ?array $plan = null;

    /**
     * @return array<string, mixed>
     */
    public function plan(Supplier $supplier): array
    {
        return $this->plan ??= GetSupplierPortalOrderPlan::make()->handle($supplier);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function products(Supplier $supplier): Collection
    {
        return collect($this->plan($supplier)['products'])->keyBy('id');
    }

    /**
     * @return array<string, string>
     */
    private function windows(Supplier $supplier): array
    {
        return collect($this->plan($supplier)['months'])
            ->mapWithKeys(fn (array $month, int $index) => [$month['key'] => $index === 0 ? __('This month') : Carbon::parse($month['key'].'-01')->locale(app()->getLocale())->isoFormat('MMMM YYYY')])
            ->put(self::LATER, __('Later'))
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function inWindow(Supplier $supplier, ?string $window): Collection
    {
        return match ($window) {
            null        => $this->products($supplier),
            self::LATER => $this->products($supplier)->whereNull('order_month'),
            default     => $this->products($supplier)->where('order_month', $window),
        };
    }

    /**
     * @return array{facets: array{state: list<array{value: string, label: string, count: int}>}, active_facets: array{state: string|null}}
     */
    public function facets(Supplier $supplier, string $prefix): array
    {
        return [
            'facets'        => ['state' => collect($this->windows($supplier))->map(fn (string $label, string $window) => [
                'value' => $window,
                'label' => $label,
                'count' => $this->inWindow($supplier, $window)->count(),
            ])->values()->all()],
            'active_facets' => ['state' => $this->selectedWindow($supplier, $prefix)],
        ];
    }

    private function selectedWindow(Supplier $supplier, ?string $prefix): ?string
    {
        $window = request()->input(($prefix ? $prefix.'_' : '').'facets.state');

        return array_key_exists((string) $window, $this->windows($supplier)) ? $window : null;
    }

    public function handle(Supplier $supplier, ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($query) => $query->whereStartWith('supplier_products.code', $value)->orWhereAnyWordStartWith('supplier_products.name', $value));
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $products   = $this->products($supplier);
        $ids        = $this->inWindow($supplier, $this->selectedWindow($supplier, $prefix))->keys()->map(fn ($id) => (int) $id);
        $planOrder  = 'array_position(array['.$products->keys()->map(fn ($id) => (int) $id)->implode(',').']::int[], supplier_products.id)';

        $rows = QueryBuilder::for(SupplierProduct::query()->where('supplier_products.supplier_id', $supplier->id)->whereIn('supplier_products.id', $ids))
            ->defaultSort('order_window')
            ->select(['supplier_products.id', 'supplier_products.code', 'supplier_products.name'])
            ->selectRaw("$planOrder as order_window")
            ->allowedSorts(['order_window', 'code', 'name'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix)
            ->withQueryString();

        $rows->setCollection($rows->getCollection()->map(fn (SupplierProduct $product) => $products->get($product->id)));

        return $rows;
    }

    /**
     * The cards over the table: the plan without its products, which the table pages through.
     *
     * @return array<string, mixed>
     */
    public function summary(Supplier $supplier): array
    {
        return Arr::except($this->plan($supplier), ['products']);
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
                ->column(key: 'code', label: __('Product'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'status', label: __('Status'), canBeHidden: false)
                ->column(key: 'order_window', label: __('Order window'), canBeHidden: false, sortable: true)
                ->column(key: 'delivery_window', label: __('Delivery window'))
                ->column(key: 'quantity', label: __('Quantity'), canBeHidden: false, align: 'right')
                ->column(key: 'value', label: __('Value at your price'), align: 'right')
                ->column(key: 'monthly_units', label: __('Sells per month'), align: 'right')
                ->column(key: 'organisations', label: __('Our companies'))
                ->column(key: 'open_orders', label: __('Open orders'))
                ->column(key: 'planning_notes', label: __('Material planning'), canBeHidden: false)
                ->defaultSort('order_window');
        };
    }
}
