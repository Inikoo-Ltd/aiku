<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\Slack\GetSlackChannelUnreadCounts;
use App\Http\Resources\Chat\StaffConversationResource;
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

    public function asController(ActionRequest $request): JsonResponse
    {
        return response()->json(['people' => (object) $this->handle($request->user())])->header('Cache-Control', 'no-store, private');
    }
}
