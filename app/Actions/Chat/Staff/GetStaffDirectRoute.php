<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackConnection;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Where new messages of a direct chat go (INI-635), the only place that decides it: Slack when both people opted in and
 * their Slack DM is not closed, else aiku. A Slack connection that needs renewing does not change it: the box then says
 * so, and a message is never sent to aiku instead.
 */
class GetStaffDirectRoute
{
    use AsObject;

    public const string SLACK = 'slack';

    public const string AIKU = 'aiku';

    public function handle(StaffConversation $conversation, User $viewer, ?SlackChannel $slackDirect): string
    {
        $other = $conversation->activeParticipants()->where('users.id', '!=', $viewer->id)->first();
        if (!$other || $slackDirect?->is_archived) {
            return self::AIKU;
        }

        $workspace = $slackDirect ? SlackWorkspace::forChannel($slackDirect) : self::workspaceFor($viewer, $other);

        return $workspace && self::hasOptedIn($viewer, $workspace) && self::hasOptedIn($other, $workspace) ? self::SLACK : self::AIKU;
    }

    /**
     * The Slack workspace a direct chat between these two goes through (INI-629): one where the viewer may write and both
     * have an account, the main one first; the main one when there is none.
     */
    public static function workspaceFor(User $viewer, ?User $other): SlackWorkspace
    {
        return ($other ? SlackWorkspace::sharedWith($viewer, [$other]) : null) ?? SlackWorkspace::main();
    }

    public static function hasOptedIn(User $user, ?SlackWorkspace $workspace = null): bool
    {
        $workspace ??= SlackWorkspace::main();

        return $user->status
            && SlackConnection::forWorkspace($workspace)->where('user_id', $user->id)->whereNotNull('private_consented_at')->whereNull('revoked_at')->exists()
            && ($workspace->isMain() ? SlackChannel::linkedSlackIds($user) !== [] : $workspace->personOf($user) !== null);
    }
}
