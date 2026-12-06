<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Alert;

use App\Models\Chat\StaffConversation;
use Illuminate\Database\UniqueConstraintViolationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * One Alerts feed per group, made the first time an alert is raised, with its members filled straight away.
 */
class GetStaffAlertsFeed
{
    use AsAction;

    public function handle(int $groupId): StaffConversation
    {
        $feed = StaffConversation::where('group_id', $groupId)->where('is_alerts_feed', true)->first();
        if ($feed) {
            return $feed;
        }

        try {
            $feed = StaffConversation::create([
                'group_id'       => $groupId,
                'type'           => 'group',
                'name'           => 'Alerts',
                'is_alerts_feed' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            $feed = StaffConversation::where('group_id', $groupId)->where('is_alerts_feed', true)->firstOrFail();
        }

        SyncStaffAlertsFeedMembers::run($feed);

        return $feed;
    }
}
