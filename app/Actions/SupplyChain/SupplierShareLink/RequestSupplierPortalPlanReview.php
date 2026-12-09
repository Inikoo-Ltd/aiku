<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\SupplierShareLink;

use App\Actions\Procurement\SupplierPlanReview\NotifyOfSupplierPlanReview;
use App\Actions\SupplyChain\SupplierShareLink\UI\GetSupplierPortalOrderPlan;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\SupplierPlanReview;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The supplier asks, from its Plan for next orders page, every organisation whose estimate expects an order from it
 * to have its buyer review the plan. An organisation already asked and not answered yet is not asked again, so
 * repeated clicks never create or notify twice; one that answered is asked afresh. Each new request tells the buyer.
 */
class RequestSupplierPortalPlanReview
{
    use AsAction;

    /**
     * @return Collection<int, SupplierPlanReview> the organisations asked now
     *
     * @throws ValidationException
     */
    public function handle(SupplierShareLink $link, ?string $respondBy, ?string $note): Collection
    {
        $supplier = $link->supplier;

        $requested = DB::transaction(function () use ($supplier, $link, $respondBy, $note) {
            Supplier::whereKey($supplier->id)->lockForUpdate()->first();

            $orgSuppliers = $this->organisationsToReview($supplier);
            if ($orgSuppliers->isEmpty()) {
                throw ValidationException::withMessages(['review' => __('AW Group does not expect to order from you in the next :days days, so there is nothing to review.', ['days' => GetSupplierPortalOrderPlan::HORIZON_DAYS])]);
            }

            return $orgSuppliers->map(fn (OrgSupplier $orgSupplier) => $this->request($orgSupplier, $link, $respondBy, $note))->filter()->values();
        });

        $requested->each(fn (SupplierPlanReview $review) => NotifyOfSupplierPlanReview::make()->requested($review));

        return $requested;
    }

    /**
     * @return Collection<int, OrgSupplier>
     */
    private function organisationsToReview(Supplier $supplier): Collection
    {
        $plan = GetSupplierPortalOrderPlan::make();

        return $supplier->orgSuppliers()->with('organisation')->get()
            ->filter(fn (OrgSupplier $orgSupplier) => $plan->orgSupplierEstimates($orgSupplier)->contains('status', 'estimate'))
            ->values();
    }

    private function request(OrgSupplier $orgSupplier, SupplierShareLink $link, ?string $respondBy, ?string $note): ?SupplierPlanReview
    {
        $review = SupplierPlanReview::firstOrNew(['org_supplier_id' => $orgSupplier->id], [
            'group_id'        => $orgSupplier->group_id,
            'organisation_id' => $orgSupplier->organisation_id,
            'supplier_id'     => $orgSupplier->supplier_id,
            'data'            => [],
        ]);

        if ($review->exists && $review->state === SupplierPlanReviewStateEnum::AWAITING_REVIEW) {
            return null;
        }

        $review->fill([
            'state'                      => SupplierPlanReviewStateEnum::AWAITING_REVIEW,
            'requested_at'               => now(),
            'respond_by'                 => $respondBy,
            'request_note'               => $note,
            'supplier_share_link_id'     => $link->id,
            'supplier_portal_contact_id' => $link->supplier_portal_contact_id,
            'data'                       => [...($review->data ?? []), 'escalated_for' => null],
        ])->save();

        return $review;
    }

    public function asController(string $token, Request $request): JsonResponse
    {
        $link = SupplierShareLink::findLiveByToken($token);
        abort_if($link->needsCode(), 403);

        $validated = Validator::make($request->all(), [
            'respond_by' => ['nullable', 'date', 'after_or_equal:today'],
            'note'       => ['nullable', 'string', 'max:2000'],
        ])->validate();

        $requested = $this->handle($link, $validated['respond_by'] ?? null, $validated['note'] ?? null);

        return response()->json(['requested' => $requested->count()]);
    }
}
