<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team\Referendum;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffTeamReferendum;
use App\Models\SysAdmin\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A V·Team member proposes a new name, a new crest, or independence for an organisation they work in (INI-604). The
 * others add options for a day, then everyone who may vote has a day to vote. The team is told in its own chat.
 */
class StoreStaffTeamReferendum
{
    use AsAction;
    use WithStaffTeamReferendum;

    /**
     * @param  array<string, mixed>  $modelData
     */
    public function handle(StaffConversation $team, User $proposer, array $modelData): StaffTeamReferendum
    {
        $kind           = $modelData['kind'];
        $organisationId = $kind === StaffTeamReferendum::INDEPENDENCE ? (int) $modelData['organisation_id'] : null;

        if ($kind === StaffTeamReferendum::INDEPENDENCE) {
            if ($team->team_organisation_ids !== null) {
                throw ValidationException::withMessages(['organisation_id' => __('Only a group-wide V·Team can vote on independence')]);
            }
            $voterIds = self::voterIds($team, $organisationId);
            if (!in_array($proposer->id, $voterIds, true)) {
                throw ValidationException::withMessages(['organisation_id' => __('Only people working there can propose its independence')]);
            }
            if (count($voterIds) < self::MIN_INDEPENDENT_MEMBERS) {
                throw ValidationException::withMessages(['organisation_id' => __('One person cannot be a team: independence needs at least :count members', ['count' => self::MIN_INDEPENDENT_MEMBERS])]);
            }
            if (StaffConversation::where('team_parent_id', $team->id)->whereNull('team_archived_at')->whereJsonContains('team_organisation_ids', $organisationId)->exists()) {
                throw ValidationException::withMessages(['organisation_id' => __('This organisation already has its own V·Team')]);
            }
        }

        try {
            $referendum = DB::transaction(function () use ($team, $proposer, $modelData, $kind, $organisationId) {
                $referendum = StaffTeamReferendum::create([
                    'group_id'              => $team->group_id,
                    'staff_conversation_id' => $team->id,
                    'kind'                  => $kind,
                    'organisation_id'       => $organisationId,
                    'proposer_id'           => $proposer->id,
                    'proposals_close_at'    => now()->addDay(),
                    'votes_close_at'        => now()->addDays(2),
                ]);
                $referendum->options()->create(['group_id' => $team->group_id, 'user_id' => $proposer->id, 'is_keep' => true]);
                $this->addOption($referendum, $proposer, $modelData);

                return $referendum;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['kind' => __('There is already a vote on this, add your option to it')]);
        }

        SendStaffMessage::run($team, $proposer, ['body' => match ($kind) {
            StaffTeamReferendum::NAME   => __('🗳️ I propose a new name for the team: :name. Add yours in the team room until tomorrow, then we vote for a day.', ['name' => trim($modelData['name'])]),
            StaffTeamReferendum::CREST  => __('🗳️ I propose a new crest for the team. Add yours in the team room until tomorrow, then we vote for a day.'),
            default                     => __('🗳️ I propose that :organisation goes independent as :region. Anyone working there can add options until tomorrow, then they vote for a day.', ['organisation' => $referendum->organisation_id ? DB::table('organisations')->where('id', $referendum->organisation_id)->value('name') : '', 'region' => trim($modelData['region'])]),
        }]);

        return $referendum;
    }

    public function authorize(ActionRequest $request): bool
    {
        $team = $request->route('staffConversation');

        return $team->isTeam() && $team->team_archived_at === null && $team->isActiveParticipant($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(ActionRequest $request): array
    {
        $kind = (string) $request->input('kind');

        return [
            'kind'            => ['required', Rule::in(StaffTeamReferendum::KINDS)],
            'organisation_id' => ['required_if:kind,'.StaffTeamReferendum::INDEPENDENCE, 'nullable', 'integer', 'between:1,32767', Rule::exists('organisations', 'id')->where('group_id', $request->user()->group_id)->where('type', OrganisationTypeEnum::SHOP->value)],
            ...(in_array($kind, StaffTeamReferendum::KINDS, true) ? $this->optionRules($kind) : []),
        ];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): StaffTeamReferendum
    {
        return $this->handle($staffConversation, $request->user(), $request->validated());
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
