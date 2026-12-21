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
        return ($conversation->type === 'dm' || self::isAttached($conversation)) && $conversation->context_type === null && $conversation->isActiveParticipant($viewer);
    }

    /**
     * A V·Desk given a Slack channel by Attach (INI-479), and not detached from it since.
     */
    public static function isAttached(StaffConversation $conversation): bool
    {
        return $conversation->slack_channel_id !== null && $conversation->slackChannel?->detached_at === null;
    }

    /**
     * The attached channel when this viewer may read it: anyone in the V·Desk for a public one, Slack members only for a
     * private one, as on every private channel path.
     */
    public static function attachedChannelFor(StaffConversation $conversation, User $viewer): ?SlackChannel
    {
        $channel = self::isAttached($conversation) ? $conversation->slackChannel : null;
        if (!$channel) {
            return null;
        }

        return ($channel->is_public ? $channel->isVisibleTo($viewer) || $channel->isAttachedReadableBy($viewer) : $channel->isPrivateVisibleTo($viewer)) ? $channel : null;
    }

    /**
     * Slack when this viewer can write in the attached channel, with their own token or the stand-in bot in a public one;
     * Verba otherwise, and the message stays in aiku.
     *
     * @return array{0: string, 1: array<string, mixed>|null}
     */
    private function attachedRoute(User $viewer, ?SlackChannel $channel): array
    {
        if (!$channel || $channel->is_archived) {
            return [GetStaffDirectRoute::AIKU, null];
        }
        $write = $channel->is_public ? ShowStaffSlackChannels::make()->writeState($viewer, $channel) : ShowStaffSlackChannels::make()->privateWriteState($viewer, $channel);
        $mayWrite = $write && $write['allowed'] && (!$write['reason'] || ($write['stand_in'] ?? false));

        return [$mayWrite ? GetStaffDirectRoute::SLACK : GetStaffDirectRoute::AIKU, $write];
    }

    /**
     * Where a new message of this viewer goes, the Slack channel it goes to when there is one, and what they may write there.
     *
     * @return array{0: string, 1: SlackChannel|null, 2: array<string, mixed>|null}
     */
    public function routeOf(StaffConversation $conversation, User $viewer): array
    {
        if (self::isAttached($conversation)) {
            $channel           = self::attachedChannelFor($conversation, $viewer);
            [$sendsTo, $write] = $this->attachedRoute($viewer, $channel);

            return [$sendsTo, $channel, $write];
        }
        $channel = self::slackDirectOf($conversation, $viewer);

        return [
            GetStaffDirectRoute::run($conversation, $viewer, $channel),
            $channel,
            $channel ? ShowStaffSlackChannels::make()->directWriteState($viewer, $channel) : null,
        ];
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
        [$sendsTo, $channel, $write] = $this->routeOf($conversation, $viewer);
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
                'write'        => $write,
                'live'         => $channel->is_public ? \App\Events\SlackChannelMessageChanged::channelName($channel) : 'grp.slack-direct.'.$viewer->id,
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
