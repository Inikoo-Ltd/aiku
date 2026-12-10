<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-10 08:45
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Chat\Staff\Slack;

use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Whose messages in a Slack DM or group DM are still gaps for this viewer, so the room can say what to do about them:
 * the viewer brings their own side from their profile, and may ask each colleague who has not said yes in that workspace yet.
 * People who already said yes are left out: FillSlackDirectGaps is filling theirs.
 */
class GetSlackDirectGaps
{
    use AsObject;

    public const int ASK_AGAIN_AFTER_HOURS = 24;

    /**
     * @return array{workspace: string|null, mine: bool, bring_url: string, others: list<array{user_id: int, name: string, asked: bool}>}|null
     */
    public function handle(SlackChannel $slackChannel, User $viewer): ?array
    {
        if ($slackChannel->direct_type === null) {
            return null;
        }

        $authorSlackIds = SlackMessage::where('slack_channel_id', $slackChannel->id)
            ->whereNull('data')
            ->where(fn ($query) => $query->whereNull('subtype')->orWhereNotIn('subtype', GetSlackChannelMessages::SYSTEM_SUBTYPES))
            ->distinct()
            ->pluck('slack_user_id')
            ->filter()
            ->reject(fn (string $slackUserId) => StoreSlackDirectMessage::accountOptedIn($slackUserId))
            ->values();
        if ($authorSlackIds->isEmpty()) {
            return null;
        }

        $viewerSlackIds = SlackChannel::linkedSlackIds($viewer);
        $isMine         = $authorSlackIds->intersect($viewerSlackIds)->isNotEmpty();
        $workspace      = SlackWorkspace::forChannel($slackChannel);

        $others = User::whereIn('id', SlackUser::whereIn('slack_id', $authorSlackIds->diff($viewerSlackIds))->whereNotNull('user_id')->select('user_id'))
            ->where('status', true)
            ->where('is_bot', false)
            ->whereKeyNot($viewer->id)
            ->get()
            ->map(fn (User $author) => [
                'user_id' => $author->id,
                'name'    => $author->chatName(),
                'asked'   => Cache::has(self::askedKey($author, $workspace)),
            ])
            ->values()
            ->all();

        if (!$isMine && $others === []) {
            return null;
        }

        return [
            'workspace' => $workspace?->displayName(),
            'mine'      => $isMine,
            'bring_url' => route('grp.profile.edit', ['section' => 'slack']),
            'others'    => $others,
        ];
    }

    public static function askedKey(User $author, ?SlackWorkspace $workspace): string
    {
        return 'slack_direct_bring_asked:'.$author->id.':'.($workspace?->teamId ?? 'main');
    }
}
