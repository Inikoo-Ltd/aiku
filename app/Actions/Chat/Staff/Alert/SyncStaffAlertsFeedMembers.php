<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Alert;

use App\Actions\Chat\Staff\Team\SyncStaffTeamMembers;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The Alerts feed holds the active engineers, lead engineers, QA (Raul, 6 Dec 2026) and group admins, people only: bots are never members.
 * Nobody is added or taken out by hand; verba:sync-teams runs this every few minutes. Group admins who are not
 * engineers join muted (Raul, 6 Dec 2026): they can look, and unmuting is theirs to keep. That mute is set the moment
 * they join, so an admin who later becomes an engineer is unmuted; a mute anyone sets by hand later is left alone.
 */
class SyncStaffAlertsFeedMembers
{
    use AsAction;

    public const array ENGINEER_CODES = ['gp-hd', 'gp-hd-m', 'gp-qa'];

    public const array ADMIN_CODES = ['group-admin'];

    /**
     * @return array{added: int, removed: int}
     */
    public function handle(StaffConversation $feed): array
    {
        $engineerIds = self::peopleHolding($feed->group_id, self::ENGINEER_CODES);
        $peopleIds   = array_values(array_unique([...$engineerIds, ...self::peopleHolding($feed->group_id, self::ADMIN_CODES)]));

        $knownIds = $feed->participants()->newPivotStatement()->where('staff_conversation_id', $feed->id)->pluck('user_id')->all();
        $result   = SyncStaffTeamMembers::applyMembers($feed, $peopleIds);

        $newAdminIds = array_values(array_diff($peopleIds, $knownIds, $engineerIds));
        if ($newAdminIds) {
            $feed->participants()->newPivotStatement()
                ->where('staff_conversation_id', $feed->id)
                ->whereIn('user_id', $newAdminIds)
                ->update(['muted_at' => now()]);
        }

        if ($engineerIds) {
            $feed->participants()->newPivotStatement()
                ->where('staff_conversation_id', $feed->id)
                ->whereIn('user_id', $engineerIds)
                ->whereNotNull('muted_at')
                ->whereRaw("muted_at < created_at + interval '1 minute'")
                ->update(['muted_at' => null]);
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, int>
     */
    private static function peopleHolding(int $groupId, array $codes): array
    {
        return User::whereIn('id', SyncStaffTeamMembers::holderIdsFor($groupId, $codes, null))->where('is_bot', false)->pluck('id')->all();
    }
}
