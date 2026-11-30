<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team\Referendum;

use App\Models\Chat\StaffTeamReferendum;
use App\Models\Chat\StaffTeamReferendumOption;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * While a V·Team vote takes options (its first day), anyone who may vote on it adds theirs, two at most each.
 */
class StoreStaffTeamReferendumOption
{
    use AsAction;
    use WithStaffTeamReferendum;

    /**
     * @param  array<string, mixed>  $modelData
     */
    public function handle(StaffTeamReferendum $referendum, User $user, array $modelData): StaffTeamReferendumOption
    {
        return DB::transaction(function () use ($referendum, $user, $modelData) {
            StaffTeamReferendum::whereKey($referendum->id)->lockForUpdate()->first();

            return $this->addOption($referendum, $user, $modelData);
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        $referendum = $request->route('staffTeamReferendum');

        return $referendum->isTakingOptions() && in_array($request->user()->id, self::voterIds($referendum->team, $referendum->organisation_id), true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(ActionRequest $request): array
    {
        return $this->optionRules($request->route('staffTeamReferendum')->kind);
    }

    public function asController(StaffTeamReferendum $staffTeamReferendum, ActionRequest $request): StaffTeamReferendumOption
    {
        return $this->handle($staffTeamReferendum, $request->user(), $request->validated());
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
