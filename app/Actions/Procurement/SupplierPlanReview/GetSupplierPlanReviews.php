<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\SupplierPlanReview;

use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanLineDecisionEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanVersionStateEnum;
use App\Models\Procurement\SupplierPlanReview;
use App\Models\Procurement\SupplierPlanVersion;
use App\Models\Procurement\SupplierPlanVersionLine;
use App\Models\SupplyChain\Supplier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What the organisations' buyers published about a supplier's plan, as the plan and the portal read it. A reviewed
 * quantity is reduced by what the organisation ordered from the supplier on purchase orders submitted after the
 * version was published, so an order placed from the plan is never counted again as demand still to come.
 */
class GetSupplierPlanReviews
{
    use AsObject;

    /**
     * Every line of the versions published as reviewed, by "org supplier id-supplier product id".
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function reviewedLines(Supplier $supplier): Collection
    {
        $versions = SupplierPlanVersion::whereIn('id', SupplierPlanReview::where('supplier_id', $supplier->id)->whereNotNull('published_version_id')->select('published_version_id'))
            ->where('decision', SupplierPlanReviewStateEnum::REVIEWED)
            ->with('lines')
            ->get();
        if ($versions->isEmpty()) {
            return collect();
        }

        $previous = $this->previousLines($versions);
        $ordered  = $this->orderedSincePublished($versions);

        return $versions->flatMap(fn (SupplierPlanVersion $version) => $version->lines->mapWithKeys(function (SupplierPlanVersionLine $line) use ($version, $previous, $ordered) {
            $key       = $version->org_supplier_id.'-'.$line->supplier_product_id;
            $orders    = $ordered->get($key, collect());
            $planned   = $line->decision->plansAnOrder() ? (int) round((float) $line->units) : 0;
            $orderedUnits = (int) round((float) $orders->sum('units'));

            return [$key => [
                'version'         => $version->number,
                'published_at'    => $version->published_at?->toDateString(),
                'decision'        => $line->decision->value,
                'decision_label'  => SupplierPlanLineDecisionEnum::labels()[$line->decision->value],
                'planned_units'   => $planned,
                'ordered_units'   => $orderedUnits,
                'remaining_units' => max(0, $planned - $orderedUnits),
                'orders'          => $orders->map(fn (object $order) => ['id' => (int) $order->id, 'reference' => $order->reference, 'units' => (int) round((float) $order->units)])->values()->all(),
                'order_from'      => $line->order_from?->toDateString(),
                'order_to'        => $line->order_to?->toDateString(),
                'feedback'        => $line->supplier_feedback,
                'previous'        => $previous->get($version->id.'-'.$line->supplier_product_id),
            ]];
        }));
    }

    /**
     * The same product in the version published before each of these, when its answer was different.
     *
     * @param  Collection<int, SupplierPlanVersion>  $versions
     *
     * @return Collection<string, array{units: int, order_from: string|null, order_to: string|null, decision: string}>
     */
    private function previousLines(Collection $versions): Collection
    {
        return $versions->flatMap(function (SupplierPlanVersion $version) {
            $before = SupplierPlanVersion::where('supplier_plan_review_id', $version->supplier_plan_review_id)
                ->where('number', '<', $version->number)
                ->where('state', SupplierPlanVersionStateEnum::SUPERSEDED)
                ->whereNotNull('published_at')
                ->orderByDesc('number')
                ->with('lines')
                ->first();
            if (!$before) {
                return [];
            }

            $current = $version->lines->keyBy('supplier_product_id');

            return $before->lines
                ->filter(fn (SupplierPlanVersionLine $line) => ($now = $current->get($line->supplier_product_id)) && self::answerChanged($line, $now))
                ->mapWithKeys(fn (SupplierPlanVersionLine $line) => [$version->id.'-'.$line->supplier_product_id => [
                    'units'      => $line->decision->plansAnOrder() ? (int) round((float) $line->units) : 0,
                    'order_from' => $line->order_from?->toDateString(),
                    'order_to'   => $line->order_to?->toDateString(),
                    'decision'   => $line->decision->value,
                ]]);
        });
    }

    public static function answerChanged(SupplierPlanVersionLine $before, SupplierPlanVersionLine $now): bool
    {
        return $before->decision !== $now->decision
            || round((float) $before->units, 3) !== round((float) $now->units, 3)
            || $before->order_from?->toDateString() !== $now->order_from?->toDateString()
            || $before->order_to?->toDateString() !== $now->order_to?->toDateString()
            || (string) $before->supplier_feedback !== (string) $now->supplier_feedback;
    }

    /**
     * What each organisation ordered of each product on purchase orders submitted after its version was published.
     *
     * @param  Collection<int, SupplierPlanVersion>  $versions
     *
     * @return Collection<string, Collection<int, object>>
     */
    private function orderedSincePublished(Collection $versions): Collection
    {
        $query = null;
        foreach ($versions as $version) {
            $part = DB::table('purchase_order_transactions as t')
                ->join('purchase_orders as po', 'po.id', 't.purchase_order_id')
                ->where('po.parent_type', 'OrgSupplier')
                ->where('po.parent_id', $version->org_supplier_id)
                ->where('po.submitted_at', '>=', $version->published_at)
                ->whereNull('po.deleted_at')
                ->whereNull('t.deleted_at')
                ->whereNotIn('t.state', [PurchaseOrderTransactionStateEnum::CANCELLED->value, PurchaseOrderTransactionStateEnum::NOT_RECEIVED->value])
                ->whereIn('t.supplier_product_id', $version->lines->pluck('supplier_product_id')->all() ?: [0])
                ->selectRaw('po.parent_id as org_supplier_id, t.supplier_product_id, po.id, po.reference, sum(t.quantity_ordered) as units')
                ->groupBy('po.parent_id', 't.supplier_product_id', 'po.id', 'po.reference');
            $query = $query ? $query->unionAll($part) : $part;
        }

        return $query->get()->groupBy(fn (object $row) => $row->org_supplier_id.'-'.$row->supplier_product_id);
    }

    /**
     * Where each organisation involved is with its review, for the portal: requested, reviewed or deferred, when it
     * was asked and when the buyer looks again.
     *
     * @param  array<int, int>  $orgSupplierIds  organisations with something expected in the plan
     *
     * @return list<array<string, mixed>>
     */
    public function forPortal(Supplier $supplier, array $orgSupplierIds): array
    {
        $reviews = SupplierPlanReview::where('supplier_id', $supplier->id)->with(['publishedVersion', 'organisation'])->get()->keyBy('org_supplier_id');

        return $supplier->orgSuppliers()->with('organisation')
            ->whereIn('id', array_unique([...$orgSupplierIds, ...$reviews->keys()->all()]))
            ->get()
            ->map(function ($orgSupplier) use ($reviews) {
                /** @var SupplierPlanReview|null $review */
                $review  = $reviews->get($orgSupplier->id);
                $state   = $review?->state ?? SupplierPlanReviewStateEnum::NOT_REQUESTED;
                $version = $review?->publishedVersion;

                return [
                    'organisation'   => $orgSupplier->organisation->name,
                    'state'          => $state->value,
                    'state_label'    => SupplierPlanReviewStateEnum::labels()[$state->value],
                    'requested_at'   => $review?->requested_at?->toDateString(),
                    'respond_by'     => $review?->respond_by?->toDateString(),
                    'published_at'   => $version?->published_at?->toDateString(),
                    'version'        => $version?->number,
                    'next_review_on' => $version?->next_review_on?->toDateString(),
                    'message'        => $version?->supplier_message,
                ];
            })
            ->sortBy('organisation')
            ->values()
            ->all();
    }
}
