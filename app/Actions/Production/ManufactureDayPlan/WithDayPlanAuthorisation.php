<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Models\Production\Production;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;

/**
 * Only the production manager proposes, edits and approves day plans; floor supervisors can look at them.
 */
trait WithDayPlanAuthorisation
{
    public static function canManage(User $user, Production $production): bool
    {
        return $user->authTo('org-supervisor.'.$production->organisation_id);
    }

    public static function canView(User $user, Production $production): bool
    {
        return $user->authTo([
            'org-supervisor.'.$production->organisation_id,
            "productions_operations.$production->id.orchestrate",
        ]);
    }

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || self::canManage($request->user(), $this->production);
    }
}
