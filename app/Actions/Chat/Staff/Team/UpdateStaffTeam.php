<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Models\Chat\StaffConversation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A Verba admin changes who a V·Team is for (job positions, departments, everyone, people, organisations) or archives it (everyone is taken out and
 * keeps the history up to then). Members follow at once. Its name, crest and independence are the members' to vote
 * on (Referendum), never an admin edit.
 */
class UpdateStaffTeam
{
    use AsAction;
    use WithStaffTeamAdmin;

    /**
     * Someone picked by hand who left is shown apart (IndexVerbaChannelSettings): picking them again brings them back,
     * removing them takes them off the list for good, and any other change keeps them out but able to join again. The page
     * sends only whom the admin added or removed, so one opened before somebody left or came back changes nothing for them.
     *
     * @param  array<string, mixed>  $modelData
     */
    public function handle(StaffConversation $team, array $modelData): StaffConversation
    {
        $stayedOut     = $team->participants()->newPivotStatement()->where('staff_conversation_id', $team->id)->whereNotNull('stayed_out_at');
        $pickedAndLeft = array_values(array_intersect($team->team_user_ids ?? [], (clone $stayedOut)->pluck('user_id')->all()));
        $this->fillTeam($team, $modelData);
        $added               = array_map('intval', $modelData['add_user_ids'] ?? []);
        $removed             = array_map('intval', $modelData['remove_user_ids'] ?? []);
        $pickedNow           = [...(array_key_exists('user_ids', $modelData) ? $team->team_user_ids ?? [] : []), ...$added];
        $team->team_user_ids = array_values(array_unique(array_diff([...$team->team_user_ids ?? [], ...$pickedAndLeft, ...$added], $removed))) ?: null;
        $this->refuseTeamWithoutMembers($team);
        if (array_key_exists('is_archived', $modelData)) {
            $team->team_archived_at = $modelData['is_archived'] ? ($team->team_archived_at ?? now()) : null;
        }
        $team->save();

        $stayedOut->whereIn('user_id', $pickedNow)->update(['stayed_out_at' => null]);
        SyncStaffTeamMembers::run($team);

        return $team;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(ActionRequest $request): array
    {
        return [
            ...Arr::only($this->teamRules($request->user(), false), [
                'job_position_codes', 'job_position_codes.*', 'departments', 'departments.*', 'everyone', 'user_ids', 'user_ids.*', 'add_user_ids', 'add_user_ids.*', 'remove_user_ids', 'remove_user_ids.*', 'is_project', 'organisation_ids', 'organisation_ids.*',
            ]),
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): StaffConversation
    {
        return $this->handle($staffConversation, $request->validated());
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
