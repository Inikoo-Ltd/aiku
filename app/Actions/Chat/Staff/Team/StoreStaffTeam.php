<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A Verba admin creates a V·Team (INI-604, HELP-4934): a Verba-only conversation whose members are everyone holding its
 * job positions or working in its HR departments, everyone, or people put in by hand, group-wide or in the chosen
 * organisations. Nothing is created in Slack.
 */
class StoreStaffTeam
{
    use AsAction;
    use WithStaffTeamAdmin;

    /**
     * @param  array<string, mixed>  $modelData
     */
    public function handle(User $creator, array $modelData, ?StaffConversation $parent = null): StaffConversation
    {
        $team = DB::transaction(function () use ($creator, $modelData, $parent) {
            $team = new StaffConversation([
                'group_id'           => $creator->group_id,
                'type'               => 'group',
                'created_by_user_id' => $creator->id,
                'team_parent_id'     => $parent?->id,
                'team_region'        => $modelData['region'] ?? null,
            ]);
            $this->fillTeam($team, $modelData);
            $this->refuseTeamWithoutMembers($team);
            $team->crest ??= [];
            $team->save();

            return $team;
        });

        $this->saveLogo($team, $modelData);
        SyncStaffTeamMembers::run($team);

        return $team;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(ActionRequest $request): array
    {
        return $this->teamRules($request->user(), true);
    }

    public function asController(ActionRequest $request): StaffConversation
    {
        return $this->handle($request->user(), $request->validated());
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
