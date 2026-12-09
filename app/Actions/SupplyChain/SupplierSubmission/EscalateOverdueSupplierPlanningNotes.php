<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-16 20:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\SupplierSubmission;

use App\Actions\Procurement\SupplierPlanReview\NotifyOfSupplierPlanReview;
use App\Actions\SupplyChain\SupplierShareLink\NotifyPurchasingOfSupplierOrderProposal;
use App\Enums\Procurement\SupplierOrderProposal\SupplierOrderProposalStateEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Procurement\SupplierOrderProposal;
use App\Models\Procurement\SupplierPlanReview;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A material planning note nobody has replied to (still received or under review, with no new reply written to the
 * supplier since it was last sent: data.replied_at, set by DecideSupplierSubmission only when the reply text changes,
 * because the staff form sends the earlier reply back with every decision)
 * the set number of days after the supplier sent it goes to the people chosen in the supplier page settings, once
 * per sending: data.escalated_for keeps the sending it was escalated for, so a note sent again can escalate again.
 * Nobody chosen means no escalation. A supplier's request for a buyer review of its plan escalates the same way, and
 * so do proposed order lines offered with another price or MOQ (volume quotes), once each (escalated_at).
 */
class EscalateOverdueSupplierPlanningNotes
{
    use AsAction;

    public const int DEFAULT_DAYS = 5;

    public string $commandSignature = 'supplier-portal:escalate_planning_notes';

    /**
     * @return array{days: int, user_ids: array<int, int>}
     */
    public static function settings(Group $group): array
    {
        $settings = data_get($group->settings, 'supplier_portal.planning_escalation', []);

        return [
            'days'     => (int) data_get($settings, 'days', self::DEFAULT_DAYS),
            'user_ids' => array_values(array_map('intval', (array) data_get($settings, 'user_ids', []))),
        ];
    }

    public function handle(Group $group): int
    {
        $settings = self::settings($group);
        $users    = $this->recipients($group, $settings['user_ids']);
        if ($users->isEmpty()) {
            return 0;
        }

        $escalated = 0;
        SupplierSubmission::where('group_id', $group->id)
            ->where('type', SupplierSubmissionTypeEnum::MATERIAL_PLANNING)
            ->whereIn('state', [SupplierSubmissionStateEnum::RECEIVED, SupplierSubmissionStateEnum::UNDER_REVIEW])
            ->where('submitted_at', '<=', now()->subDays($settings['days']))
            ->with(['supplier', 'supplierProduct'])
            ->chunkById(100, function (Collection $submissions) use ($users, &$escalated) {
                foreach ($submissions as $submission) {
                    $sending   = $submission->submitted_at->toIso8601String();
                    $repliedAt = data_get($submission->data, 'replied_at');
                    if (data_get($submission->data, 'escalated_for') === $sending || ($repliedAt && Carbon::parse($repliedAt)->gte($submission->submitted_at))) {
                        continue;
                    }
                    NotifyPurchasingOfSupplierPlanningNote::make()->send($submission, $users, UserNotificationEnum::SUPPLIER_PLANNING_OVERDUE);
                    $submission->update(['data' => [...$submission->data, 'escalated_for' => $sending]]);
                    $escalated++;
                }
            });

        return $escalated + $this->escalateReviewRequests($group, $users, $settings['days']) + $this->escalateVolumeQuotes($group, $users, $settings['days']);
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function escalateVolumeQuotes(Group $group, Collection $users, int $days): int
    {
        $proposals = SupplierOrderProposal::where('group_id', $group->id)
            ->where('state', SupplierOrderProposalStateEnum::PENDING)
            ->whereNull('escalated_at')
            ->where(fn ($query) => $query->whereNotNull('proposed_unit_cost')->orWhereNotNull('proposed_minimum_carton_order'))
            ->where('created_at', '<=', now()->subDays($days))
            ->get();

        $proposals->groupBy('org_supplier_id')->each(fn (Collection $proposalsOfOrgSupplier) => NotifyPurchasingOfSupplierOrderProposal::make()->overdue($proposalsOfOrgSupplier, $users));
        SupplierOrderProposal::whereIn('id', $proposals->pluck('id'))->update(['escalated_at' => now()]);

        return $proposals->groupBy('org_supplier_id')->count();
    }

    /**
     * A supplier's request for a buyer review still waiting the same number of days goes to the same people, once per
     * request: data.escalated_for keeps the request it was escalated for.
     *
     * @param  Collection<int, User>  $users
     */
    private function escalateReviewRequests(Group $group, Collection $users, int $days): int
    {
        $escalated = 0;
        SupplierPlanReview::where('group_id', $group->id)
            ->where('state', SupplierPlanReviewStateEnum::AWAITING_REVIEW)
            ->where('requested_at', '<=', now()->subDays($days))
            ->with(['supplier', 'orgSupplier.organisation'])
            ->chunkById(100, function (Collection $reviews) use ($users, &$escalated) {
                foreach ($reviews as $review) {
                    $request = $review->requested_at->toIso8601String();
                    if (data_get($review->data, 'escalated_for') === $request) {
                        continue;
                    }
                    NotifyOfSupplierPlanReview::make()->overdue($review, $users);
                    $review->update(['data' => [...($review->data ?? []), 'escalated_for' => $request]]);
                    $escalated++;
                }
            });

        return $escalated;
    }

    /**
     * @param  array<int, int>  $userIds
     *
     * @return Collection<int, User>
     */
    private function recipients(Group $group, array $userIds): Collection
    {
        if (!$userIds) {
            return collect();
        }

        return User::where('group_id', $group->id)->where('status', true)->whereIn('id', $userIds)->get();
    }

    public function asCommand(Command $command): int
    {
        foreach (Group::all() as $group) {
            $command->info($group->code.': '.$this->handle($group).' planning notes escalated');
        }

        return 0;
    }
}
