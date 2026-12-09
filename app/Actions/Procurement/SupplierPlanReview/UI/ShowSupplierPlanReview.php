<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\SupplierPlanReview\UI;

use App\Actions\OrgAction;
use App\Actions\Procurement\OrgSupplier\UI\ShowOrgSupplier;
use App\Actions\Procurement\OrgSupplier\WithOrgSupplierSubNavigation;
use App\Actions\Procurement\SupplierPlanReview\GetSupplierPlanReviews;
use App\Actions\SupplyChain\SupplierShareLink\UI\GetSupplierPortalOrderPlan;
use App\Actions\Traits\Authorisations\WithProcurementAuthorisation;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanLineDecisionEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanVersionStateEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\SupplierPlanReview;
use App\Models\Procurement\SupplierPlanVersion;
use App\Models\Procurement\SupplierPlanVersionLine;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The buyer's page to review one supplier's plan for the organisation: the live system estimate of each product with
 * what it was worked out from, beside the answer being drafted or last published, the versions before it, and what
 * the supplier asked.
 */
class ShowSupplierPlanReview extends OrgAction
{
    use WithProcurementAuthorisation;
    use WithOrgSupplierSubNavigation;

    private OrgSupplier $orgSupplier;

    public function asController(Organisation $organisation, OrgSupplier $orgSupplier, ActionRequest $request): OrgSupplier
    {
        abort_if($orgSupplier->organisation_id !== $organisation->id, 404);
        $this->orgSupplier = $orgSupplier;
        $this->initialisation($organisation, $request);

        return $orgSupplier;
    }

    /**
     * @return array<string, mixed>
     */
    public function handle(OrgSupplier $orgSupplier): array
    {
        $orgSupplier->loadMissing(['supplier.currency', 'buyer', 'organisation']);
        $review    = SupplierPlanReview::where('org_supplier_id', $orgSupplier->id)->with(['supplierPortalContact', 'publishedVersion.lines', 'publishedVersion.publishedBy'])->first();
        $draft     = $review?->versions()->where('state', SupplierPlanVersionStateEnum::DRAFT)->with('lines')->first();
        $published = $review?->publishedVersion;
        $estimates = GetSupplierPortalOrderPlan::make()->orgSupplierEstimates($orgSupplier);
        $ordered   = GetSupplierPlanReviews::make()->reviewedLines($orgSupplier->supplier)
            ->filter(fn (array $line, string $key) => str_starts_with($key, $orgSupplier->id.'-'))
            ->mapWithKeys(fn (array $line, string $key) => [(int) substr($key, strlen($orgSupplier->id.'-')) => $line]);

        $draftLines     = $draft?->lines->keyBy('supplier_product_id') ?? collect();
        $publishedLines = $published?->lines->keyBy('supplier_product_id') ?? collect();
        $productIds     = $estimates->where('status', 'estimate')->keys()->merge($draftLines->keys())->merge($publishedLines->keys())->unique()->values();
        $products       = SupplierProduct::whereIn('id', $productIds)->with(['image', 'tradeUnits.image'])->get()->keyBy('id');

        $state = $review?->state ?? SupplierPlanReviewStateEnum::NOT_REQUESTED;

        return [
            'review'    => [
                'state'        => $state->value,
                'state_label'  => SupplierPlanReviewStateEnum::labels()[$state->value],
                'requested_at' => $review?->requested_at?->toIso8601String(),
                'respond_by'   => $review?->respond_by?->toDateString(),
                'request_note' => $review?->request_note,
                'requested_by' => $review?->supplierPortalContact?->name,
            ],
            'buyer'     => $orgSupplier->buyer?->contact_name ?? $orgSupplier->buyer?->username,
            'draft'     => $draft ? $this->versionHeader($draft) : null,
            'published' => $published ? $this->versionHeader($published) : null,
            'versions'  => $review ? $this->history($review) : [],
            'method'    => GetSupplierPortalOrderPlan::method(),
            'lines'     => $productIds->map(function (int $supplierProductId) use ($products, $estimates, $draftLines, $publishedLines, $ordered) {
                $product    = $products->get($supplierProductId);
                $estimate   = $estimates->get($supplierProductId);
                $imageOwner = $product?->image_id ? $product : $product?->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null);
                $answer     = $draftLines->get($supplierProductId) ?? $publishedLines->get($supplierProductId);

                return [
                    'supplier_product_id' => $supplierProductId,
                    'code'                => $product?->code,
                    'name'                => $product?->name,
                    'image'               => $imageOwner?->imageSources(80, 80),
                    'cost'                => (float) $product?->cost,
                    'units_per_carton'    => $product?->units_per_carton ? (int) $product->units_per_carton : null,
                    'estimate'            => $estimate ? [
                        'status'      => $estimate['status'],
                        'reason'      => $estimate['reason'],
                        'flags'       => $estimate['flags'],
                        'order_on'    => $estimate['order_on']?->toDateString(),
                        'order_from'  => $estimate['order_from']?->toDateString(),
                        'order_to'    => $estimate['order_to']?->toDateString(),
                        'units_low'   => (int) ceil((float) $estimate['units_low']),
                        'units'       => (int) ceil((float) $estimate['units']),
                        'units_high'  => (int) ceil((float) $estimate['units_high']),
                        'assumptions' => $estimate['assumptions'],
                    ] : null,
                    'answer'              => $answer ? $this->answer($answer) : null,
                    'published'           => ($line = $publishedLines->get($supplierProductId)) ? $this->answer($line) : null,
                    'ordered'             => $ordered->get($supplierProductId) ? [
                        'units'     => $ordered->get($supplierProductId)['ordered_units'],
                        'remaining' => $ordered->get($supplierProductId)['remaining_units'],
                        'orders'    => $ordered->get($supplierProductId)['orders'],
                    ] : null,
                ];
            })->sortBy(fn (array $line) => [$line['estimate']['order_on'] ?? '9999-12-31', $line['code']])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function versionHeader(SupplierPlanVersion $version): array
    {
        return [
            'number'           => $version->number,
            'state'            => $version->state->value,
            'decision'         => $version->decision->value,
            'supplier_message' => $version->supplier_message,
            'internal_note'    => $version->internal_note,
            'next_review_on'   => $version->next_review_on?->toDateString(),
            'published_at'     => $version->published_at?->toIso8601String(),
            'published_by'     => $version->publishedBy?->contact_name ?? $version->publishedBy?->username,
            'updated_at'       => $version->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(SupplierPlanVersionLine $line): array
    {
        return [
            'decision'          => $line->decision->value,
            'decision_label'    => SupplierPlanLineDecisionEnum::labels()[$line->decision->value],
            'units'             => (int) round((float) $line->units),
            'order_from'        => $line->order_from?->toDateString(),
            'order_to'          => $line->order_to?->toDateString(),
            'supplier_feedback' => $line->supplier_feedback,
            'internal_note'     => $line->internal_note,
            'estimate_units'    => (int) ceil((float) $line->estimate_units),
        ];
    }

    /**
     * The published versions, newest first, with how many products each answered differently from the one before.
     *
     * @return list<array<string, mixed>>
     */
    private function history(SupplierPlanReview $review): array
    {
        /** @var Collection<int, SupplierPlanVersion> $versions */
        $versions = $review->versions()->whereNotNull('published_at')->with(['lines', 'publishedBy'])->orderBy('number')->get();

        return $versions->map(function (SupplierPlanVersion $version, int $index) use ($versions) {
            $before  = $index > 0 ? $versions[$index - 1]->lines->keyBy('supplier_product_id') : collect();
            $changed = $version->lines->filter(fn (SupplierPlanVersionLine $line) => !$before->has($line->supplier_product_id) || GetSupplierPlanReviews::answerChanged($before->get($line->supplier_product_id), $line))->count();

            return [
                'number'         => $version->number,
                'state'          => $version->state->value,
                'state_label'    => SupplierPlanVersionStateEnum::labels()[$version->state->value],
                'decision_label' => SupplierPlanReviewStateEnum::labels()[$version->decision->value],
                'published_at'   => $version->published_at?->toIso8601String(),
                'published_by'   => $version->publishedBy?->contact_name ?? $version->publishedBy?->username,
                'lines'          => $version->lines->count(),
                'changed'        => $changed,
                'planned_units'  => (int) round((float) $version->lines->filter(fn (SupplierPlanVersionLine $line) => $line->decision->plansAnOrder())->sum('units')),
                'estimate_units' => (int) round((float) $version->lines->sum('estimate_units')),
            ];
        })->reverse()->values()->all();
    }

    public function htmlResponse(OrgSupplier $orgSupplier, ActionRequest $request): Response
    {
        $routeParameters = ['organisation' => $this->organisation->slug, 'orgSupplier' => $orgSupplier->slug];

        return Inertia::render(
            'Procurement/SupplierPlanReview',
            [
                'breadcrumbs' => $this->getBreadcrumbs($routeParameters),
                'title'       => __('Plan review'),
                'pageHead'    => [
                    'icon'          => ['icon' => ['fal', 'fa-calendar-check'], 'title' => __('Plan review')],
                    'model'         => $orgSupplier->supplier->full_name,
                    'title'         => __('Plan review'),
                    'subNavigation' => $this->getOrgSupplierNavigation($orgSupplier),
                ],
                'orgSupplier' => [
                    'name'         => $orgSupplier->supplier->full_name,
                    'organisation' => $orgSupplier->organisation->name,
                    'currency'     => $orgSupplier->supplier->currency?->code,
                ],
                'data'        => $this->handle($orgSupplier),
                'canEdit'     => $request->user()->authTo("procurement.{$this->organisation->id}.edit"),
                'saveRoute'   => [
                    'name'       => 'grp.org.procurement.org_suppliers.show.plan_review.store',
                    'parameters' => $routeParameters,
                ],
                'editBuyerRoute' => [
                    'name'       => 'grp.org.procurement.org_suppliers.edit',
                    'parameters' => $routeParameters,
                ],
            ]
        );
    }

    /**
     * @param  array{organisation: string, orgSupplier: string}  $routeParameters
     */
    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowOrgSupplier::make()->getBreadcrumbs('grp.org.procurement.org_suppliers.show', $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.procurement.org_suppliers.show.plan_review',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Plan review'),
                        'icon'  => 'fal fa-calendar-check',
                    ],
                ],
            ]
        );
    }
}
