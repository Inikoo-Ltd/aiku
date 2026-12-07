<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Independence (INI-604): when the people of an organisation vote for it (CloseStaffTeamReferendums), it breaks away
 * from a group-wide V·Team into its own V·Team, with the same job positions and crest, a region badge and the name
 * plus the region (Pick & Pack Crew UK). Its members follow by organisation; the group-wide team stays for
 * announcements unless an admin archives it.
 */
class DeclareStaffTeamIndependence
{
    use AsAction;

    /**
     * @param  array<int, array{region: string, organisation_ids: array<int, int>}>  $regions
     * @return Collection<int, StaffConversation>
     */
    public function handle(User $founder, StaffConversation $team, array $regions): Collection
    {
        if ($team->team_organisation_ids !== null || $team->team_archived_at !== null) {
            throw ValidationException::withMessages(['regions' => __('Only a group-wide V·Team that is not archived can declare independence')]);
        }
        $children = StaffConversation::where('team_parent_id', $team->id)->whereNull('team_archived_at')->get(['team_region', 'team_organisation_ids']);
        $alreadyOut = $children->pluck('team_organisation_ids')->flatten()->map(fn ($id) => (int) $id);
        if (collect($regions)->pluck('organisation_ids')->flatten()->map(fn ($id) => (int) $id)->intersect($alreadyOut)->isNotEmpty()) {
            throw ValidationException::withMessages(['regions' => __('This organisation already has its own V·Team')]);
        }
        $taken = $children->pluck('team_region')->map(fn ($region) => mb_strtolower((string) $region))->all();
        $asked = collect($regions)->map(fn (array $region) => mb_strtolower(trim($region['region'])));
        if ($asked->intersect($taken)->isNotEmpty() || $asked->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['regions' => __('This region already has its own V·Team')]);
        }

        return collect($regions)->map(fn (array $region) => StoreStaffTeam::make()->handle($founder, [
            'name'               => Str::limit(trim($team->name.' '.trim($region['region'])), 64, ''),
            'region'             => trim($region['region']),
            'job_position_codes' => $team->team_job_position_codes,
            'departments'        => $team->team_departments ?? [],
            'everyone'           => $team->team_everyone,
            'user_ids'           => $team->team_user_ids ?? [],
            'is_project'         => $team->team_is_project,
            'organisation_ids'   => $region['organisation_ids'],
            'crest'              => $team->crest ?? [],
        ], $team));
    }
}
