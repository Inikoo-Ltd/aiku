<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team\Referendum;

use App\Actions\Chat\Staff\Team\SyncStaffTeamMembers;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffTeamReferendum;
use App\Models\Chat\StaffTeamReferendumOption;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The V·Team room beside the chat: who is in, by organisation, what the team did this week, and its votes. Loaded
 * only when a member opens the team, so the conversation list stays light.
 */
class GetStaffTeamRoom
{
    use AsAction;
    use WithStaffTeamReferendum;

    /**
     * @return array<string, mixed>
     */
    public function handle(StaffConversation $team, User $viewer): array
    {
        $memberIds  = $team->activeParticipants()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $isGroupWide = $team->team_organisation_ids === null;

        $openIndependence = StaffTeamReferendum::open()->where('staff_conversation_id', $team->id)->where('kind', StaffTeamReferendum::INDEPENDENCE)->pluck('organisation_id')->all();
        $independentIds   = StaffConversation::where('team_parent_id', $team->id)->whereNull('team_archived_at')->pluck('team_organisation_ids')->flatten()->map(fn ($id) => (int) $id)->all();

        $organisations = Organisation::whereIn('id', SyncStaffTeamMembers::teamOrganisationIds($team->group_id))
            ->when(!$isGroupWide, fn ($query) => $query->whereIn('id', $team->team_organisation_ids))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function (Organisation $organisation) use ($team, $memberIds, $viewer, $isGroupWide, $openIndependence, $independentIds) {
                $ids = array_values(array_intersect($memberIds, SyncStaffTeamMembers::holderIds($team, [$organisation->id])));

                return [
                    'id'                     => $organisation->id,
                    'name'                   => $organisation->name,
                    'member_ids'             => $ids,
                    'is_independent'         => in_array($organisation->id, $independentIds, true),
                    'can_propose_independence' => $isGroupWide && $team->team_archived_at === null && in_array($viewer->id, $ids, true) && count($ids) >= self::MIN_INDEPENDENT_MEMBERS
                        && !in_array($organisation->id, $openIndependence, true) && !in_array($organisation->id, $independentIds, true),
                ];
            })
            ->filter(fn (array $organisation) => $organisation['member_ids'] !== [])
            ->values();

        $openKinds = StaffTeamReferendum::open()->where('staff_conversation_id', $team->id)->pluck('kind')->all();

        return [
            'positions'     => DB::table('job_positions')->where('group_id', $team->group_id)->whereIn('code', $team->team_job_position_codes ?? [])->orderBy('name')->pluck('name')->unique()->merge(array_map('__', $team->team_departments ?? []))->values()->all(),
            'is_group_wide' => $isGroupWide,
            'week'          => (array) DB::table('staff_messages')->where('staff_conversation_id', $team->id)->whereNull('deleted_at')->where('created_at', '>=', now()->subWeek())
                ->selectRaw('count(*)::int as messages, count(distinct user_id)::int as people')->first(),
            'organisations' => $organisations,
            'crest_icons'   => StaffConversation::TEAM_CREST_ICONS,
            'can_propose'   => [
                StaffTeamReferendum::NAME  => $team->team_archived_at === null && !in_array(StaffTeamReferendum::NAME, $openKinds, true),
                StaffTeamReferendum::CREST => $team->team_archived_at === null && !in_array(StaffTeamReferendum::CREST, $openKinds, true),
            ],
            'referendums'   => $this->referendums($team, $viewer),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function referendums(StaffConversation $team, User $viewer): array
    {
        return StaffTeamReferendum::where('staff_conversation_id', $team->id)
            ->where(fn ($query) => $query->whereNull('decided_at')->orWhere('decided_at', '>=', now()->subDays(3)))
            ->with(['options', 'proposer'])
            ->latest('id')
            ->get()
            ->map(function (StaffTeamReferendum $referendum) use ($team, $viewer) {
                $mayVote = in_array($viewer->id, self::voterIds($team, $referendum->organisation_id), true);
                $votes   = $referendum->votes()->selectRaw('staff_team_referendum_option_id as option_id, count(*) as votes')->groupBy('staff_team_referendum_option_id')->pluck('votes', 'option_id');
                $mine    = $referendum->votes()->where('user_id', $viewer->id)->value('staff_team_referendum_option_id');
                $optionsByUser = $referendum->options->where('is_keep', false)->where('user_id', $viewer->id)->count();

                return [
                    'id'                 => $referendum->id,
                    'kind'               => $referendum->kind,
                    'organisation'       => $referendum->organisation_id ? Organisation::find($referendum->organisation_id)?->name : null,
                    'proposer'           => $referendum->proposer?->chatName(),
                    'phase'              => $referendum->decided_at ? 'decided' : ($referendum->isTakingOptions() ? 'options' : ($referendum->isVoting() ? 'voting' : 'counting')),
                    'proposals_close_at' => $referendum->proposals_close_at->toIso8601String(),
                    'votes_close_at'     => $referendum->votes_close_at->toIso8601String(),
                    'outcome'            => $referendum->outcome,
                    'winning_option_id'  => $referendum->winning_option_id,
                    'may_vote'           => $mayVote,
                    'can_add_option'     => $mayVote && $referendum->isTakingOptions() && $optionsByUser < self::MAX_OPTIONS_PER_PERSON && $referendum->options->where('is_keep', false)->count() < self::MAX_OPTIONS,
                    'my_option_id'       => $mine,
                    'options'            => $referendum->options->map(fn (StaffTeamReferendumOption $option) => [
                        'id'      => $option->id,
                        'is_keep' => $option->is_keep,
                        'name'    => $option->name,
                        'region'  => $option->region,
                        'crest'   => $option->crest ?: (object) [],
                        'logo'    => $option->image_id ? $option->imageSources(96, 96) : null,
                        'votes'   => (int) ($votes[$option->id] ?? 0),
                    ])->values()->all(),
                ];
            })
            ->all();
    }

    public function authorize(ActionRequest $request): bool
    {
        $team = $request->route('staffConversation');

        return $team->isTeam() && $team->isActiveParticipant($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        return $this->handle($staffConversation, $request->user());
    }
}
