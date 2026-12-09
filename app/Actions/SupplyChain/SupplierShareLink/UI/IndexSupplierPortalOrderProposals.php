<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierShareLink\UI;

use App\Enums\Procurement\SupplierOrderProposal\SupplierOrderProposalStateEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Procurement\SupplierOrderProposal;
use App\Models\SupplyChain\Supplier;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;

/**
 * The lines the supplier proposed in the last GetSupplierPortalOrderNow::HISTORY_DAYS days with the buyer's answer, newest
 * first, as a standard table: searched by product code or name, narrowed by Waiting / Accepted / Rejected capsules.
 */
class IndexSupplierPortalOrderProposals
{
    use AsObject;

    private function proposals(Supplier $supplier): Builder
    {
        return SupplierOrderProposal::query()
            ->where('supplier_order_proposals.supplier_id', $supplier->id)
            ->where('supplier_order_proposals.created_at', '>', now()->subDays(GetSupplierPortalOrderNow::HISTORY_DAYS));
    }

    /**
     * @return array{facets: array{state: list<array{value: string, label: string, count: int}>}, active_facets: array{state: string|null}}
     */
    public function facets(Supplier $supplier, string $prefix): array
    {
        return [
            'facets'        => ['state' => collect(SupplierOrderProposalStateEnum::labels())->map(fn (string $label, string $state) => [
                'value' => $state,
                'label' => $label,
                'count' => $this->proposals($supplier)->where('supplier_order_proposals.state', $state)->count(),
            ])->values()->all()],
            'active_facets' => ['state' => $this->selectedState($prefix)],
        ];
    }

    private function selectedState(?string $prefix): ?string
    {
        $state = request()->input(($prefix ? $prefix.'_' : '').'facets.state');

        return array_key_exists((string) $state, SupplierOrderProposalStateEnum::labels()) ? $state : null;
    }

    public function handle(Supplier $supplier, ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($query) => $query->whereStartWith('supplier_products.code', $value)->orWhereAnyWordStartWith('supplier_products.name', $value));
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $query = QueryBuilder::for($this->proposals($supplier)->leftJoin('supplier_products', 'supplier_products.id', 'supplier_order_proposals.supplier_product_id'));
        if ($state = $this->selectedState($prefix)) {
            $query->where('supplier_order_proposals.state', $state);
        }

        $stateLabels = SupplierOrderProposalStateEnum::labels();
        $proposals   = $query
            ->defaultSort('-proposed_at')
            ->select('supplier_order_proposals.*')
            ->selectRaw('supplier_order_proposals.created_at as proposed_at, supplier_products.code as code')
            ->selectRaw('coalesce(supplier_order_proposals.accepted_quantity_units, supplier_order_proposals.quantity_units) * coalesce(supplier_order_proposals.proposed_unit_cost, supplier_order_proposals.unit_cost) as value')
            ->with(['organisation', 'supplierProduct'])
            ->allowedSorts(['proposed_at', 'code', 'value', AllowedSort::field('state', 'supplier_order_proposals.state')])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix)
            ->withQueryString();

        $proposals->setCollection($proposals->getCollection()->map(fn (SupplierOrderProposal $proposal) => [
            'id'                      => $proposal->id,
            'code'                    => $proposal->supplierProduct?->code,
            'name'                    => $proposal->supplierProduct?->name,
            'organisation'            => $proposal->organisation->name,
            'quantity_units'          => (float) $proposal->quantity_units,
            'accepted_quantity_units' => $proposal->accepted_quantity_units !== null ? (float) $proposal->accepted_quantity_units : null,
            'value'                   => round((float) ($proposal->accepted_quantity_units ?? $proposal->quantity_units) * (float) ($proposal->proposed_unit_cost ?? $proposal->unit_cost), 2),
            'unit_cost'               => (float) $proposal->unit_cost,
            'proposed_unit_cost'      => $proposal->proposed_unit_cost !== null ? (float) $proposal->proposed_unit_cost : null,
            'proposed_moq'            => $proposal->proposed_minimum_carton_order,
            'state'                   => $proposal->state->value,
            'state_label'             => $stateLabels[$proposal->state->value],
            'reject_reason'           => $proposal->reject_reason,
            'proposed_at'             => $proposal->created_at?->toIso8601String(),
            'decided_at'              => $proposal->decided_at?->toIso8601String(),
        ]));

        return $proposals;
    }

    public function tableStructure(Supplier $supplier, ?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($supplier, $prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('proposal'), __('proposals')])
                ->withEmptyState(['title' => __('No proposals yet'), 'count' => $this->proposals($supplier)->count()])
                ->column(key: 'proposed_at', label: __('Sent'), canBeHidden: false, sortable: true)
                ->column(key: 'code', label: __('Product'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'organisation', label: __('Company'))
                ->column(key: 'quantity_units', label: __('Quantity (units)'), align: 'right')
                ->column(key: 'proposed_unit_cost', label: __('Your offer'), align: 'right')
                ->column(key: 'value', label: __('Value at your price'), sortable: true, align: 'right')
                ->column(key: 'state', label: __('Answer'), canBeHidden: false, sortable: true)
                ->defaultSort('-proposed_at');
        };
    }
}
