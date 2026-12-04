<?php

/*
 * Author Louis Perez
 * Created on 04-12-2026-11h-05m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Verba;

use App\Actions\Chat\Staff\Slack\GetSlackChannelMessages;
use App\Actions\Chat\Staff\UI\ShowStaffSlackChannels;
use App\Models\Chat\SlackChannel;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * A Slack V·Desk, private channel or Slack DM in the staff app: newest messages first, 50 a page with the cursor of the
 * older ones, and on the first page the channel header the web shows. The same visibility as the web page.
 */
class IndexMobileVerbaSlackMessages
{
    use AsController;

    public function authorize(ActionRequest $request): bool
    {
        /** @var SlackChannel $slackChannel */
        $slackChannel = $request->route('slackChannel');
        $user         = $request->user();

        return $slackChannel->isVisibleTo($user) || $slackChannel->isPrivateVisibleTo($user) || $slackChannel->isDirectVisibleTo($user);
    }

    public function rules(): array
    {
        return [
            GetSlackChannelMessages::CURSOR_NAME => ['sometimes', 'nullable', 'string', 'max:512'],
            'around'                             => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,12}\.\d{1,8}$/'],
        ];
    }

    public function asController(SlackChannel $slackChannel, ActionRequest $request): JsonResponse
    {
        $page = GetSlackChannelMessages::make()->handle($slackChannel, aroundTs: $request->validated('around'));

        return response()->json([
            'channel'     => $request->filled(GetSlackChannelMessages::CURSOR_NAME) ? null : ShowStaffSlackChannels::make()->channelProps($slackChannel, $request->user()),
            'data'        => $page->items(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'prev_cursor' => $page->previousCursor()?->encode(),
        ]);
    }
}
