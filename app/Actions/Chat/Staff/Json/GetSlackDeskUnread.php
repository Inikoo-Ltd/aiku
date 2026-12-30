<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Actions\Chat\Staff\UI\ShowStaffSlackChannels;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackChannelMember;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The V·Desks of the right bar's Channels group (INI-635), as Slack's sidebar lists them: the channels the viewer is a
 * member of or starred, or that hold something for them alone (verba-platforms.md L28), public and private together, never archived ones, with unread and unread mention counts. Names
 * and counts only, never words. Asked for once after the page has opened (INI-447); new posts then count up in the browser.
 */
class GetSlackDeskUnread
{
    use AsAction;

    /**
     * @return array{desks: list<array{id: int, name: string|null, is_private: bool, is_starred: bool, is_muted: bool, unread: int, mentions: int}>, muted_desks: list<int>, live_channel: string|null, live_team_channels: list<string>}
     */
    public function handle(User $user): array
    {
        if (!$user->status) {
            return ['desks' => [], 'live_channel' => null, 'live_team_channels' => []];
        }

        $starred = array_flip((array) (Arr::get($user->settings, 'desk_starred') ?? []));
        $list    = ShowStaffSlackChannels::make();
        $public  = $list->channels($user);
        $row     = fn (array $channel, bool $isPrivate) => [
            'id'         => $channel['id'],
            'name'       => $channel['name'],
            'is_private' => $isPrivate,
            'is_starred' => isset($starred['slack-'.$channel['id']]),
            'is_muted'   => $channel['is_muted'],
            'unread'     => $channel['unread_count'],
            'mentions'   => $channel['unread_mentions'],
        ];
        $memberOf = array_flip(SlackChannelMember::whereIn('slack_user_id', SlackChannel::linkedSlackIds($user))->pluck('slack_channel_id')->all());

        $desks = [
            ...collect($public)->reject(fn (array $channel) => $channel['is_archived'])
                ->filter(fn (array $channel) => isset($memberOf[$channel['id']]) || isset($starred['slack-'.$channel['id']]) || $channel['unread_mentions'] > 0)
                ->map(fn (array $channel) => $row($channel, false))->values()->all(),
            ...collect($list->channels($user, private: true))->reject(fn (array $channel) => $channel['is_archived'])
                ->map(fn (array $channel) => $row($channel, true))->values()->all(),
        ];

        return [
            'desks'              => $desks,
            'muted_desks'        => StaffUnreadNumber::mutedChannelIds($user),
            'live_channel'       => SlackChannel::userMayReadPublicChannels($user) && collect($public)->contains(fn (array $channel) => $channel['workspace'] === null) ? 'grp.slack.'.$user->group_id : null,
            'live_team_channels' => !SlackChannel::userMayReadPublicChannels($user) ? [] : SlackChannel::visibleTo($user)->whereNotNull('slack_team_id')->distinct()->pluck('slack_team_id')
                ->map(fn (string $teamId) => 'grp.slack.'.$user->group_id.'.team.'.$teamId)->values()->all(),
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        return response()->json($this->handle($request->user()))->header('Cache-Control', 'no-store, private');
    }
}
