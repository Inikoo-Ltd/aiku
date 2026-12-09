<?php

/*
 * Author: Vika Aqordi
 * Created on 09-12-2026
 * Github: https://github.com/aqordeon
 * Copyright: 2026
 */

namespace App\Actions\Chat\Staff\Json;

use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackChannelMember;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The people in a Slack channel, as the channel header counts them: linked staff look as in the staff chat, anyone
 * else gets the Slack name and no picture. Bots last, then by name.
 */
class GetSlackChannelMembers
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('slackChannel')->isReadableBy($request->user());
    }

    /**
     * @return list<array{key: string, user_id: int|null, name: string, avatar: array<string, mixed>|null, is_bot: bool}>
     */
    public function handle(SlackChannel $slackChannel): array
    {
        return $slackChannel->members()
            ->with('slackUser:id,slack_id,user_id,name,real_name,display_name,is_bot,is_deleted', 'slackUser.user')
            ->get()
            ->map(function (SlackChannelMember $member) {
                $slackUser = $member->slackUser;
                $user      = $slackUser?->user;
                $slackName = $slackUser ? ($slackUser->display_name ?: $slackUser->real_name ?: $slackUser->name) : null;

                return [
                    'key'     => $member->slack_user_id,
                    'user_id' => $user?->id,
                    'name'    => $user?->chatName() ?? $slackName ?? $member->slack_user_id,
                    'avatar'  => $user?->image_id ? User::chatAvatarOf($user->imageSources(0, 48)) : null,
                    'is_bot'  => (bool) $slackUser?->is_bot,
                ];
            })
            ->sortBy([['is_bot', 'asc'], fn (array $a, array $b) => strcasecmp($a['name'], $b['name'])])
            ->values()
            ->all();
    }

    /**
     * @return list<array{key: string, user_id: int|null, name: string, avatar: array<string, mixed>|null, is_bot: bool}>
     */
    public function asController(SlackChannel $slackChannel): array
    {
        return $this->handle($slackChannel);
    }
}
