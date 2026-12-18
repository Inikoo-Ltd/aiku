<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierShareLink\UI;

use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\InertiaTable\InertiaTable;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierSubmission;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;

/**
 * What the supplier sent us from Grow together, newest first, as a standard table: searched by product code or name,
 * narrowed by capsules on how each is going. Price changes have their own tab and stay out.
 */
class IndexSupplierPortalSubmissions
{
    use AsObject;

    /**
     * @var array<string, list<string>>
     */
    private const array STATES = [
        'waiting'          => [SupplierSubmissionStateEnum::RECEIVED->value, SupplierSubmissionStateEnum::UNDER_REVIEW->value],
        'more_information' => [SupplierSubmissionStateEnum::MORE_INFORMATION_REQUESTED->value],
        'accepted'         => [SupplierSubmissionStateEnum::ACCEPTED->value],
        'not_proceeding'   => [SupplierSubmissionStateEnum::NOT_PROCEEDING->value],
        'draft'            => [SupplierSubmissionStateEnum::DRAFT->value],
    ];

    private function submissions(Supplier $supplier): Builder
    {
        return SupplierSubmission::query()
            ->where('supplier_submissions.supplier_id', $supplier->id)
            ->where('supplier_submissions.type', '!=', SupplierSubmissionTypeEnum::PRICE_CHANGE)
            ->where(fn (Builder $query) => $query->whereNotNull('supplier_submissions.supplier_share_link_id')->orWhere('supplier_submissions.type', '!=', SupplierSubmissionTypeEnum::CANNOT_MAKE));
    }

    /**
     * @return array{facets: array{state: list<array{value: string, label: string, count: int}>}, active_facets: array{state: string|null}}
     */
    public function facets(Supplier $supplier, string $prefix): array
    {
        $labels = ['waiting' => __('Waiting for us'), 'more_information' => __('More information'), 'accepted' => __('Accepted'), 'not_proceeding' => __('Not proceeding'), 'draft' => __('Draft')];

        return [
            'facets'        => ['state' => collect(self::STATES)->map(fn (array $states, string $key) => [
                'value' => $key,
                'label' => $labels[$key],
                'count' => $this->submissions($supplier)->whereIn('supplier_submissions.state', $states)->count(),
            ])->values()->all()],
            'active_facets' => ['state' => $this->selectedState($prefix)],
        ];
    }

    private function selectedState(?string $prefix): ?string
    {
        $state = request()->input(($prefix ? $prefix.'_' : '').'facets.state');

        return array_key_exists((string) $state, self::STATES) ? $state : null;
    }

    public function handle(Supplier $supplier, ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($query) => $query->whereStartWith('supplier_products.code', $value)->orWhereAnyWordStartWith('supplier_products.name', $value));
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $query = QueryBuilder::for($this->submissions($supplier)->leftJoin('supplier_products', 'supplier_products.id', 'supplier_submissions.supplier_product_id'));
        if ($state = $this->selectedState($prefix)) {
            $query->whereIn('supplier_submissions.state', self::STATES[$state]);
        }

        $submissions = $query
            ->defaultSort('-sent_at')
            ->select('supplier_submissions.*')
            ->selectRaw('coalesce(supplier_submissions.submitted_at, supplier_submissions.created_at) as sent_at')
            ->with(['supplierProduct:id,code,name', 'attachments', 'decidedBy:id,contact_name,username'])
            ->allowedSorts(['sent_at', AllowedSort::field('type', 'supplier_submissions.type'), AllowedSort::field('state', 'supplier_submissions.state')])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix)
            ->withQueryString();

        $submissions->setCollection($submissions->getCollection()->map(fn (SupplierSubmission $submission) => GetSupplierPortalDetails::make()->submissionRow($submission)));

        return $submissions;
    }

    public function tableStructure(Supplier $supplier, ?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($supplier, $prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('submission'), __('submissions')])
                ->withEmptyState(['title' => __('Nothing yet'), 'count' => $this->submissions($supplier)->count()])
                ->column(key: 'sent_at', label: __('Sent'), canBeHidden: false, sortable: true)
                ->column(key: 'type', label: __('What'), canBeHidden: false, sortable: true)
                ->column(key: 'state', label: __('Status'), canBeHidden: false, sortable: true)
                ->column(key: 'feedback', label: __('Our reply'))
                ->column(key: 'actions', label: '', canBeHidden: false)
                ->defaultSort('-sent_at');
        };
    }
}
