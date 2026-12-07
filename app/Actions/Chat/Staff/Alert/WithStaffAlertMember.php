<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Alert;

use App\Models\Chat\StaffAlert;
use App\Models\SysAdmin\User;

trait WithStaffAlertMember
{
    public static function isFeedMember(StaffAlert $alert, User $user): bool
    {
        return $alert->group_id === $user->group_id && (bool) $alert->message?->conversation?->isActiveParticipant($user);
    }
}
