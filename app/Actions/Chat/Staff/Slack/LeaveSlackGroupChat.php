<?php

/*
 * Author Louis Perez
 * Created on 29-12-2026-10h-00m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
*/

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Events\BroadcastSlackChannelRead;
use App\Models\Chat\SlackChannel;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Leaves a Slack group chat in Verba, on all the person's devices (verba-platforms.md L20). Slack is not told: the person
 * stays in it there, and is back in Verba once they write in it from Slack (StoreSlackDirectMessage) or start the same group again (StoreStaffConversation).
 */
class LeaveSlackGroupChat
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        $slackChannel = $request->route('slackChannel');

        return $slackChannel->direct_type === 'mpim' && $slackChannel->isDirectVisibleTo($request->user());
    }

    public function handle(User $user, SlackChannel $slackChannel): void
    {
        MarkSlackChannelRead::make()->upToNow($user, [$slackChannel->id]);
        $slackChannel->members()->whereIn('slack_user_id', SlackChannel::linkedSlackIds($user))->update(['left_in_verba_at' => now()]);
        StaffUnreadNumber::forgetSlack($user->id);
        BroadcastSlackChannelRead::dispatch($user->id, [$slackChannel->id], isArchived: true);
    }

    /**
     * @return array{ok: true}
     */
    public function asController(SlackChannel $slackChannel, ActionRequest $request): array
    {
        $this->handle($request->user(), $slackChannel);

        return ['ok' => true];
    }
}
