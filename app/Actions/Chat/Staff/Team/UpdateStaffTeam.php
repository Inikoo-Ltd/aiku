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
     * @param  array<string, mixed>  $modelData
     */
    public function handle(StaffConversation $team, array $modelData): StaffConversation
    {
        $this->fillTeam($team, $modelData);
        $this->refuseTeamWithoutMembers($team);
        if (array_key_exists('is_archived', $modelData)) {
            $team->team_archived_at = $modelData['is_archived'] ? ($team->team_archived_at ?? now()) : null;
        }
        $team->save();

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
                'job_position_codes', 'job_position_codes.*', 'departments', 'departments.*', 'everyone', 'user_ids', 'user_ids.*', 'is_project', 'organisation_ids', 'organisation_ids.*',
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
