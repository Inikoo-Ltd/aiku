<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Actions\Chat\Staff\GetStaffDirectRoute;
use App\Actions\Chat\Staff\Slack\GetSlackChannelMessages;
use App\Actions\Chat\Staff\UI\ShowStaffSlackChannels;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The Slack half of a direct chat (INI-635): the messages of the Slack DM between the same two people, read beside the
 * aiku ones and never copied. Being in the aiku chat opens nothing in Slack: the Slack DM is found only through
 * directVisibleTo. Archived DMs stay readable, as history.
 */
class GetStaffConversationSlackMessages
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return self::mayRead($request->route('staffConversation'), $request->user());
    }

    public static function mayRead(StaffConversation $conversation, User $viewer): bool
    {
        return $conversation->type === 'dm' && $conversation->context_type === null && $conversation->isActiveParticipant($viewer);
    }

    public function rules(): array
    {
        return ['before_ts' => ['sometimes', 'string', 'regex:/^\d{1,12}\.\d{1,8}$/']];
    }

    public static function slackDirectOf(StaffConversation $conversation, User $viewer): ?SlackChannel
    {
        $other = $conversation->participants()->where('users.id', '!=', $viewer->id)->first();
        if (!$other) {
            return null;
        }
        $theirs = SlackChannel::linkedSlackIds($other);
        if ($theirs === []) {
            return null;
        }

        return SlackChannel::directVisibleTo($viewer)
            ->where('direct_type', 'im')
            ->whereIn('id', GetStaffDirectRoute::workspaceFor($viewer, $other)->channels()->select('id'))
            ->whereHas('members', fn ($query) => $query->whereIn('slack_user_id', $theirs))
            ->orderBy('is_archived')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array{sends_to: string, channel: array<string, mixed>|null, messages: list<array<string, mixed>>, has_more: bool}
     */
    public function handle(StaffConversation $conversation, User $viewer, ?string $beforeTs = null): array
    {
        $channel = self::slackDirectOf($conversation, $viewer);
        $sendsTo = GetStaffDirectRoute::run($conversation, $viewer, $channel);
        if (!$channel) {
            return ['sends_to' => $sendsTo, 'channel' => null, 'messages' => [], 'has_more' => false];
        }

        $messages = GetSlackChannelMessages::streamQuery($channel)
            ->with(GetSlackChannelMessages::relations())
            ->when($beforeTs, fn ($query) => $query->where('ts', '<', $beforeTs))
            ->orderByDesc('ts')
            ->limit(GetSlackChannelMessages::PER_PAGE + 1)
            ->get(GetSlackChannelMessages::COLUMNS);

        $page = $messages->take(GetSlackChannelMessages::PER_PAGE)->reverse()->values();

        return [
            'sends_to' => $sendsTo,
            'channel'  => [
                'id'           => $channel->id,
                'is_archived'  => $channel->is_archived,
                'last_read_ts' => DB::table('slack_channel_reads')->where('user_id', $viewer->id)->where('slack_channel_id', $channel->id)->value('last_read_ts'),
                'write'        => ShowStaffSlackChannels::make()->directWriteState($viewer, $channel),
            ],
            'messages' => GetSlackChannelMessages::make()->rows($channel, $page, $viewer),
            'has_more' => $messages->count() > GetSlackChannelMessages::PER_PAGE,
        ];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): JsonResponse
    {
        return response()
            ->json($this->handle($staffConversation, $request->user(), $request->validated('before_ts')))
            ->header('Cache-Control', 'no-store, private');
    }
}
