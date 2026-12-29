<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\SupplierPlanReview\UI;

use App\Actions\OrgAction;
use App\Actions\Procurement\UI\ShowProcurementDashboard;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Procurement\SupplierPlanReview;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Supplier Planning Requests: the suppliers that asked the organisation to review their plan for next orders, oldest
 * waiting first, with the buyer who reviews it and when the supplier wants an answer.
 */
class IndexSupplierPlanReviews extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        abort_if($this->organisation->type === OrganisationTypeEnum::AGENT, 404);

        return $request->user()->authTo("procurement.{$this->organisation->id}.view");
    }

    public static function awaitingCount(Organisation $organisation): int
    {
        return SupplierPlanReview::where('organisation_id', $organisation->id)->where('state', SupplierPlanReviewStateEnum::AWAITING_REVIEW)->count();
    }

    public function handle(Organisation $organisation, ?string $prefix = null): LengthAwarePaginator
    {
        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($query) => $query->whereStartWith('suppliers.code', $value)->orWhereAnyWordStartWith('suppliers.full_name', $value));
        });

        $query = SupplierPlanReview::query()
            ->join('suppliers', 'suppliers.id', 'supplier_plan_reviews.supplier_id')
            ->join('org_suppliers', 'org_suppliers.id', 'supplier_plan_reviews.org_supplier_id')
            ->leftJoin('users as buyers', 'buyers.id', 'org_suppliers.buyer_user_id')
            ->leftJoin('supplier_plan_versions as published', 'published.id', 'supplier_plan_reviews.published_version_id')
            ->where('supplier_plan_reviews.organisation_id', $organisation->id)
            ->where('supplier_plan_reviews.state', '!=', SupplierPlanReviewStateEnum::NOT_REQUESTED->value)
            ->select([
                'supplier_plan_reviews.id',
                'supplier_plan_reviews.state',
                'supplier_plan_reviews.requested_at',
                'supplier_plan_reviews.respond_by',
                'suppliers.code',
                'suppliers.full_name as name',
                'org_suppliers.slug as org_supplier_slug',
                'published.published_at',
                'published.next_review_on',
            ])
            ->selectRaw('coalesce(buyers.contact_name, buyers.username) as buyer')
            ->selectRaw("case when supplier_plan_reviews.state = 'awaiting_review' then 0 else 1 end as waiting_order");

        return QueryBuilder::for($query)
            ->defaultSort('waiting_order', 'requested_at')
            ->allowedSorts(['code', 'name', 'requested_at', 'respond_by', 'published_at', 'next_review_on', 'waiting_order'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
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
                ->withLabelRecord([__('request'), __('requests')])
                ->withEmptyState(['title' => __('No supplier has asked for a plan review yet')])
                ->column(key: 'code', label: __('Supplier'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'name', label: __('Name'), sortable: true, searchable: true)
                ->column(key: 'state', label: __('Status'), canBeHidden: false)
                ->column(key: 'requested_at', label: __('Asked on'), canBeHidden: false, sortable: true)
                ->column(key: 'respond_by', label: __('Answer by'), sortable: true)
                ->column(key: 'buyer', label: __('Buyer'))
                ->column(key: 'published_at', label: __('Last published'), sortable: true)
                ->column(key: 'next_review_on', label: __('Next review'), sortable: true)
                ->column(key: 'action', label: '', canBeHidden: false);
        };
    }

    public function asController(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation);
    }

    public function htmlResponse(LengthAwarePaginator $reviews, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Procurement/SupplierPlanRequests',
            [
                'title'       => __('Supplier planning requests'),
                'breadcrumbs' => array_merge(
                    ShowProcurementDashboard::make()->getBreadcrumbs($request->route()->originalParameters()),
                    [
                        [
                            'type'   => 'simple',
                            'simple' => [
                                'label' => __('Supplier planning requests'),
                                'route' => [
                                    'name'       => 'grp.org.procurement.supplier_plan_reviews.index',
                                    'parameters' => [$this->organisation->slug],
                                ],
                            ],
                        ],
                    ]
                ),
                'pageHead'    => [
                    'icon'  => ['title' => __('Supplier planning requests'), 'icon' => 'fal fa-calendar-check'],
                    'title' => __('Supplier planning requests'),
                ],
                'data'        => $reviews->through(fn (SupplierPlanReview $review) => [
                    'code'           => $review->code,
                    'name'           => $review->name,
                    'state'          => $review->state->value,
                    'state_label'    => SupplierPlanReviewStateEnum::labels()[$review->state->value],
                    'requested_at'   => $review->requested_at?->toIso8601String(),
                    'respond_by'     => $review->respond_by?->toDateString(),
                    'buyer'          => $review->buyer,
                    'published_at'   => $review->published_at,
                    'next_review_on' => $review->next_review_on,
                    'route'          => [
                        'name'       => 'grp.org.procurement.org_suppliers.show.plan_review',
                        'parameters' => [$this->organisation->slug, $review->org_supplier_slug],
                    ],
                ]),
            ]
        )->table($this->tableStructure());
    }
}
