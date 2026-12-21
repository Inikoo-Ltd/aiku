<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\Slack\GetSlackChannelUnreadCounts;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\SlackChannel;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Unread messages of the viewer's own Slack DMs, by the other person (INI-635), for the chat tabs and the right bar.
 * Counts only, never words. Asked for after the page has opened, so no page waits for Slack (INI-447).
 */
class GetSlackDirectUnread
{
    use AsAction;

    /**
     * @return array<int, array{channel_id: int, count: int}>
     */
    public function handle(User $user): array
    {
        $channels = StaffConversationResource::slackDirectMap($user);
        if ($channels === []) {
            return [];
        }
        $counts = GetSlackChannelUnreadCounts::make()->handle($user, array_values($channels));

        return array_map(fn (int $channelId) => ['channel_id' => $channelId, 'count' => (int) ($counts[$channelId]['count'] ?? 0)], $channels);
    }

    /**
     * The other Slack direct and group chats, with people who have no aiku account or with several: they count too.
     *
     * @param  array<int, array{channel_id: int, count: int}> $people
     * @return list<array{channel_id: int, count: int}>
     */
    public function others(User $user, array $people): array
    {
        $ids = SlackChannel::directVisibleTo($user)->where('is_archived', false)->whereNotIn('id', array_column($people, 'channel_id'))->pluck('id')->all();

        return collect(GetSlackChannelUnreadCounts::make()->handle($user, $ids))
            ->filter(fn (array $counts) => $counts['count'] > 0)
            ->map(fn (array $counts, int $channelId) => ['channel_id' => $channelId, 'count' => $counts['count']])->values()->all();
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $people = $this->handle($request->user());

        return response()->json(['people' => (object) $people, 'others' => $this->others($request->user(), $people)])->header('Cache-Control', 'no-store, private');
    }
}
