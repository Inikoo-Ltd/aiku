<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\SupplierPlanReview;

use App\Actions\OrgAction;
use App\Actions\SupplyChain\SupplierShareLink\UI\GetSupplierPortalOrderPlan;
use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanLineDecisionEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanVersionStateEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\SupplierPlanReview;
use App\Models\Procurement\SupplierPlanVersion;
use App\Models\Procurement\SupplierPlanVersionLine;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The organisation's buyer answers the plan of one supplier: each product the system expects is accepted as
 * estimated, amended (quantity and order window), deferred or declined with a reason the supplier reads, with private
 * notes and the date the buyer looks again. Saving keeps one draft; publishing it supersedes the version published
 * before and shows it to the supplier. Every line keeps the system estimate of that moment beside the answer.
 * Nothing here creates or changes a purchase order.
 */
class StoreSupplierPlanVersion extends OrgAction
{
    use WithProcurementEditAuthorisation;

    /**
     * @param  array{decision: string, supplier_message?: string|null, internal_note?: string|null, next_review_on?: string|null, publish?: bool, lines?: list<array<string, mixed>>}  $modelData
     *
     * @throws ValidationException
     */
    public function handle(OrgSupplier $orgSupplier, array $modelData, ?User $user): SupplierPlanVersion
    {
        $estimates = GetSupplierPortalOrderPlan::make()->orgSupplierEstimates($orgSupplier);
        $answers   = collect($modelData['lines'] ?? [])->keyBy(fn (array $line) => (int) $line['supplier_product_id']);

        $unknown = $answers->keys()->diff($estimates->keys());
        if ($unknown->isNotEmpty()) {
            throw ValidationException::withMessages(['lines' => __('Some products are no longer in this supplier\'s plan. Reload the page.')]);
        }

        $version = DB::transaction(function () use ($orgSupplier, $modelData, $user, $estimates, $answers) {
            $review = $this->review($orgSupplier);
            SupplierPlanReview::whereKey($review->id)->lockForUpdate()->first();

            $version = $review->versions()->where('state', SupplierPlanVersionStateEnum::DRAFT)->first() ?? new SupplierPlanVersion([
                'group_id'                => $orgSupplier->group_id,
                'organisation_id'         => $orgSupplier->organisation_id,
                'supplier_plan_review_id' => $review->id,
                'org_supplier_id'         => $orgSupplier->id,
                'number'                  => (int) $review->versions()->max('number') + 1,
                'state'                   => SupplierPlanVersionStateEnum::DRAFT,
                'created_by_user_id'      => $user?->id,
            ]);

            $version->fill([
                'decision'         => SupplierPlanReviewStateEnum::from($modelData['decision']),
                'supplier_message' => $this->text($modelData['supplier_message'] ?? null),
                'internal_note'    => $this->text($modelData['internal_note'] ?? null),
                'next_review_on'   => $modelData['next_review_on'] ?? null,
                'assumptions'      => [...GetSupplierPortalOrderPlan::method(), 'calculated_on' => now()->toDateString()],
            ])->save();

            $version->lines()->delete();
            $this->lines($estimates, $answers)->each(fn (array $line) => $version->lines()->create($line));

            if (!empty($modelData['publish'])) {
                $this->publish($review, $version, $user);
            }

            return $version;
        });

        if ($version->state === SupplierPlanVersionStateEnum::PUBLISHED && $this->changedSincePrevious($version)) {
            NotifyOfSupplierPlanReview::make()->published($version, $user);
        }

        return $version;
    }

    private function review(OrgSupplier $orgSupplier): SupplierPlanReview
    {
        return SupplierPlanReview::firstOrCreate(['org_supplier_id' => $orgSupplier->id], [
            'group_id'        => $orgSupplier->group_id,
            'organisation_id' => $orgSupplier->organisation_id,
            'supplier_id'     => $orgSupplier->supplier_id,
            'state'           => SupplierPlanReviewStateEnum::NOT_REQUESTED,
            'data'            => [],
        ]);
    }

    /**
     * One line per product the system expects, accepted as estimated unless the buyer answered it, plus the products
     * with no order expected that the buyer chose to plan.
     *
     * @param  Collection<int, array<string, mixed>>  $estimates
     * @param  Collection<int, array<string, mixed>>  $answers
     *
     * @return Collection<int, array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function lines(Collection $estimates, Collection $answers): Collection
    {
        return $estimates
            ->filter(fn (array $estimate, int $supplierProductId) => $estimate['status'] === 'estimate' || $answers->has($supplierProductId))
            ->map(function (array $estimate, int $supplierProductId) use ($answers) {
                $answer   = $answers->get($supplierProductId, []);
                $decision = SupplierPlanLineDecisionEnum::from($answer['decision'] ?? SupplierPlanLineDecisionEnum::ACCEPTED->value);
                $feedback = $this->text($answer['supplier_feedback'] ?? null);

                if ($decision === SupplierPlanLineDecisionEnum::ACCEPTED && $estimate['status'] !== 'estimate') {
                    $decision = SupplierPlanLineDecisionEnum::AMENDED;
                }
                if (in_array($decision, [SupplierPlanLineDecisionEnum::DEFERRED, SupplierPlanLineDecisionEnum::DECLINED], true) && !$feedback) {
                    throw ValidationException::withMessages(["lines.$supplierProductId.supplier_feedback" => __('Tell the supplier why: it reads this on its page.')]);
                }

                $answered = match ($decision) {
                    SupplierPlanLineDecisionEnum::ACCEPTED => [
                        'units'      => (int) ceil((float) $estimate['units']),
                        'order_from' => $estimate['order_from']?->toDateString(),
                        'order_to'   => $estimate['order_to']?->toDateString(),
                    ],
                    SupplierPlanLineDecisionEnum::AMENDED  => [
                        'units'      => max(0, (int) round((float) ($answer['units'] ?? 0))),
                        'order_from' => $answer['order_from'] ?? $estimate['order_from']?->toDateString(),
                        'order_to'   => $answer['order_to'] ?? $answer['order_from'] ?? $estimate['order_to']?->toDateString(),
                    ],
                    default                                => ['units' => 0, 'order_from' => null, 'order_to' => null],
                };

                if ($answered['order_from'] && $answered['order_to'] && $answered['order_to'] < $answered['order_from']) {
                    throw ValidationException::withMessages(["lines.$supplierProductId.order_to" => __('The order window ends before it starts.')]);
                }

                return [
                    'supplier_product_id'  => $supplierProductId,
                    'estimate_status'      => $estimate['status'],
                    'estimate_reason'      => $estimate['reason'],
                    'estimate_order_on'    => $estimate['order_on']?->toDateString(),
                    'estimate_order_from'  => $estimate['order_from']?->toDateString(),
                    'estimate_order_to'    => $estimate['order_to']?->toDateString(),
                    'estimate_units_low'   => round((float) $estimate['units_low'], 3),
                    'estimate_units'       => round((float) $estimate['units'], 3),
                    'estimate_units_high'  => round((float) $estimate['units_high'], 3),
                    'estimate_assumptions' => [...$estimate['assumptions'], 'flags' => $estimate['flags']],
                    'decision'             => $decision,
                    ...$answered,
                    'supplier_feedback'    => $feedback,
                    'internal_note'        => $this->text($answer['internal_note'] ?? null),
                ];
            })
            ->values();
    }

    private function publish(SupplierPlanReview $review, SupplierPlanVersion $version, ?User $user): void
    {
        if ($version->decision === SupplierPlanReviewStateEnum::DEFERRED && !$version->supplier_message) {
            throw ValidationException::withMessages(['supplier_message' => __('Tell the supplier why the review is deferred: it reads this on its page.')]);
        }

        $review->versions()
            ->where('state', SupplierPlanVersionStateEnum::PUBLISHED)
            ->update(['state' => SupplierPlanVersionStateEnum::SUPERSEDED->value, 'superseded_at' => now(), 'updated_at' => now()]);

        $version->update([
            'state'                => SupplierPlanVersionStateEnum::PUBLISHED,
            'published_at'         => now(),
            'published_by_user_id' => $user?->id,
        ]);

        $review->update([
            'state'                => $version->decision,
            'published_version_id' => $version->id,
        ]);
    }

    /**
     * Whether the supplier and the other buyers have anything new to read: the first version, a new decision, message
     * or review date, or a product answered differently.
     */
    private function changedSincePrevious(SupplierPlanVersion $version): bool
    {
        $previous = SupplierPlanVersion::where('supplier_plan_review_id', $version->supplier_plan_review_id)
            ->where('number', '<', $version->number)
            ->whereNotNull('published_at')
            ->orderByDesc('number')
            ->with('lines')
            ->first();
        if (!$previous) {
            return true;
        }

        if ($previous->decision !== $version->decision || (string) $previous->supplier_message !== (string) $version->supplier_message || $previous->next_review_on?->toDateString() !== $version->next_review_on?->toDateString()) {
            return true;
        }

        $before = $previous->lines->keyBy('supplier_product_id');
        $now    = $version->lines()->get()->keyBy('supplier_product_id');
        if ($before->keys()->sort()->values()->all() !== $now->keys()->sort()->values()->all()) {
            return true;
        }

        return $now->contains(fn (SupplierPlanVersionLine $line, int $supplierProductId) => GetSupplierPlanReviews::answerChanged($before->get($supplierProductId), $line));
    }

    private function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    public function rules(): array
    {
        return [
            'decision'                    => ['required', Rule::in([SupplierPlanReviewStateEnum::REVIEWED->value, SupplierPlanReviewStateEnum::DEFERRED->value])],
            'supplier_message'            => ['nullable', 'string', 'max:2000'],
            'internal_note'               => ['nullable', 'string', 'max:2000'],
            'next_review_on'              => ['nullable', 'date'],
            'publish'                     => ['sometimes', 'boolean'],
            'lines'                       => ['sometimes', 'array', 'max:1000'],
            'lines.*.supplier_product_id' => ['required', 'integer', 'distinct'],
            'lines.*.decision'            => ['required', Rule::enum(SupplierPlanLineDecisionEnum::class)],
            'lines.*.units'               => ['nullable', 'numeric', 'min:0'],
            'lines.*.order_from'          => ['nullable', 'date'],
            'lines.*.order_to'            => ['nullable', 'date'],
            'lines.*.supplier_feedback'   => ['nullable', 'string', 'max:2000'],
            'lines.*.internal_note'       => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function asController(Organisation $organisation, OrgSupplier $orgSupplier, ActionRequest $request): SupplierPlanVersion
    {
        abort_if($orgSupplier->organisation_id !== $organisation->id, 404);
        $this->initialisation($organisation, $request);

        return $this->handle($orgSupplier, $this->validatedData, $request->user());
    }

    /**
     * @param  array<string, mixed>  $modelData
     *
     * @throws ValidationException
     */
    public function action(OrgSupplier $orgSupplier, array $modelData, ?User $user = null): SupplierPlanVersion
    {
        $this->asAction = true;
        $this->initialisation($orgSupplier->organisation, $modelData);

        return $this->handle($orgSupplier, $this->validatedData, $user);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
