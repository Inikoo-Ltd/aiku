<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team\Referendum;

use App\Models\Chat\StaffTeamReferendum;
use App\Models\Chat\StaffTeamReferendumVote;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * One vote per person on each V·Team vote, changeable until it closes.
 */
class CastStaffTeamReferendumVote
{
    use AsAction;
    use WithStaffTeamReferendum;

    public function handle(StaffTeamReferendum $referendum, User $voter, int $optionId): StaffTeamReferendumVote
    {
        return StaffTeamReferendumVote::updateOrCreate(
            ['staff_team_referendum_id' => $referendum->id, 'user_id' => $voter->id],
            ['staff_team_referendum_option_id' => $optionId]
        );
    }

    public function authorize(ActionRequest $request): bool
    {
        $referendum = $request->route('staffTeamReferendum');

        return $referendum->isVoting() && in_array($request->user()->id, self::voterIds($referendum->team, $referendum->organisation_id), true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(ActionRequest $request): array
    {
        return ['option_id' => ['required', 'integer', Rule::exists('staff_team_referendum_options', 'id')->where('staff_team_referendum_id', $request->route('staffTeamReferendum')->id)]];
    }

    public function asController(StaffTeamReferendum $staffTeamReferendum, ActionRequest $request): StaffTeamReferendumVote
    {
        return $this->handle($staffTeamReferendum, $request->user(), (int) $request->validated('option_id'));
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
