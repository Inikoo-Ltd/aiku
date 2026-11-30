<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 01:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Help;

use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class EndStaffHelp
{
    use AsAction;

    public function handle(StaffHelpGrant $grant, User $user): void
    {
        $grant->end($user->id === $grant->granter_user_id ? StaffHelpGrant::ENDED_BY_GRANTER : StaffHelpGrant::STOPPED_BY_HELPER);
    }

    public function authorize(ActionRequest $request): bool
    {
        $grant = $request->route('staffHelpGrant');

        return in_array($request->user()->id, [$grant->granter_user_id, $grant->helper_user_id], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(StaffHelpGrant $staffHelpGrant, ActionRequest $request): array
    {
        $grant = StaffHelpGrant::current($staffHelpGrant->id);
        $this->handle($grant, $request->user());

        return $grant->toBanner();
    }
}
