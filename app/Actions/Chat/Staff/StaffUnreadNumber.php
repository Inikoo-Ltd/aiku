<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff;

use Illuminate\Support\Arr;
use App\Events\SlackDeskCountsChanged;
use App\Models\Chat\SlackUser;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackChannelMember;
use App\Actions\Chat\Staff\Slack\NotifySlackMentions;
use App\Actions\Chat\Staff\Slack\GetSlackChannelUnreadCounts;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The one unread number of Verba (verba-platforms.md, L17): messages in Verbs, in Verba and Slack, plus messages that
 * mention the person in V·Desks and V·Ops. Muted chats add nothing.
 */
final class StaffUnreadNumber
{
    private const int SLACK_SECONDS = 300;

    /**
     * A chat with people, a direct one or a group without a name: every message in it counts.
     */
    public static function countsEveryMessage(StaffConversation $conversation): bool
    {
        return $conversation->context_type === null && !$conversation->isVerbration() && !$conversation->isTeam() && !$conversation->isAlertsFeed();
    }

    /**
     * What each listed conversation (GetStaffConversations) adds to the number. The mentions in the Slack channel of a
     * connected V·Desk are left out: the apps add them with the Slack V·Desks, and would count them twice.
     *
     * @param Collection<int, StaffConversation> $conversations
     * @return array<int, int> conversation id => number
     */
    public static function byConversation(User $user, Collection $conversations): array
    {
        return $conversations->mapWithKeys(function (StaffConversation $conversation) use ($user) {
            $pivot = $conversation->participants->firstWhere('id', $user->id)?->pivot;

            return [$conversation->id => match (true) {
                !$pivot || $pivot->muted_at || $pivot->left_at => 0,
                self::countsEveryMessage($conversation)        => (int) $conversation->unread_count,
                default                                        => (int) $conversation->mention_count,
            }];
        })->all();
    }

    public static function of(User $user): int
    {
        return self::inVerba($user) + Cache::remember(self::slackKey($user->id), self::SLACK_SECONDS, fn () => self::inSlack($user));
    }

    /**
     * The Slack part is kept for a few minutes, so a message to a large group does not work it out again for everyone.
     * Whatever changes it for one person calls this: reading, marking unread, muting, a new direct message or mention.
     */
    public static function forgetSlack(int $userId): void
    {
        Cache::forget(self::slackKey($userId));
    }

    /**
     * A Slack message that mentions people, or everyone in its channel, changes their number whether or not they are notified.
     */
    public static function forgetSlackFor(SlackMessage $message): void
    {
        if (!$message->trashed() && !$message->wasRecentlyCreated && !$message->wasChanged('text')) {
            return;
        }
        self::takeBack($message);
        $userIds = NotifySlackMentions::callsEveryone($message->text)
            ? self::everyoneIn($message)
            : self::userIdsOf(NotifySlackMentions::mentionsIn($message->text));
        array_map(self::forgetSlack(...), $userIds);
    }

    /**
     * The people @here and @channel count for in the channel of the message: its members and whoever starred it.
     *
     * @return list<int>
     */
    private static function everyoneIn(SlackMessage $message): array
    {
        $members = self::userIdsOf(SlackChannelMember::where('slack_channel_id', $message->slack_channel_id)->pluck('slack_user_id')->all());
        $starred = User::where('status', true)->whereJsonContains('settings->desk_starred', 'slack-'.$message->slack_channel_id)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique([...$members, ...$starred]));
    }

    /**
     * @param list<string> $slackIds
     * @return list<int>
     */
    private static function userIdsOf(array $slackIds): array
    {
        return $slackIds === [] ? [] : SlackUser::whereIn('slack_id', $slackIds)->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * A message that was deleted, or edited so that it no longer mentions someone or everyone, stops counting for the people it was for:
     * their open apps ask for their numbers again (verba-platforms.md L28).
     */
    private static function takeBack(SlackMessage $message): void
    {
        $channel = $message->channel;
        if (!$channel || $channel->direct_type || ($message->wasRecentlyCreated && !$message->trashed())) {
            return;
        }
        $slackIds = $message->trashed()
            ? NotifySlackMentions::mentionsIn($message->text)
            : array_values(array_diff(NotifySlackMentions::mentionsBefore($message), NotifySlackMentions::mentionsIn($message->text)));
        $userIds  = self::userIdsOf($slackIds);
        $calledEveryone = $message->trashed()
            ? NotifySlackMentions::callsEveryone($message->text)
            : NotifySlackMentions::callsEveryone(NotifySlackMentions::textBefore($message)) && !NotifySlackMentions::callsEveryone($message->text);
        if ($calledEveryone) {
            $userIds = [...$userIds, ...self::everyoneIn($message)];
        }
        if ($message->trashed() && !$channel->is_private) {
            $userIds = [...$userIds, ...NotifySlackMentions::answeredUserIds($message)];
        }
        array_map(self::forgetSlack(...), $userIds);
        SlackDeskCountsChanged::tell($message, $userIds);
    }

    /**
     * The public V·Desks where @here and @channel count for the person: the ones they are in or starred (Louis, 21 Dec 2026).
     * A message for the person alone, a mention or a reply in their thread, counts in every public V·Desk (Louis, 29 Dec 2026,
     * verba-platforms.md L28). Archived ones never count.
     *
     * @return list<int>
     */
    public static function countedPublicDeskIds(User $user): array
    {
        $starred = collect((array) (Arr::get($user->settings, 'desk_starred') ?? []))
            ->filter(fn ($key) => is_string($key) && str_starts_with($key, 'slack-'))
            ->map(fn (string $key) => (int) substr($key, 6));

        return SlackChannelMember::whereIn('slack_user_id', SlackChannel::linkedSlackIds($user))->pluck('slack_channel_id')
            ->merge($starred)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * The public V·Desks the person is in: with their own Slack account, or in the V·Desk connected to it.
     *
     * @return list<int>
     */
    public static function joinedPublicDeskIds(User $user): array
    {
        return SlackChannelMember::whereIn('slack_user_id', SlackChannel::linkedSlackIds($user))->pluck('slack_channel_id')
            ->merge(StaffConversation::whereNotNull('slack_channel_id')
                ->whereHas('participants', fn ($query) => $query->where('users.id', $user->id)->whereNull('staff_conversation_participants.left_at'))
                ->pluck('slack_channel_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private static function slackKey(int $userId): string
    {
        return 'staff-unread-number-slack:'.$userId;
    }

    /**
     * The Slack channels of the V·Desks the person muted, through their connected Verba conversation or from the desk itself: their mentions count nowhere.
     *
     * @return list<int>
     */
    public static function mutedDeskIds(User $user): array
    {
        return StaffConversation::whereNotNull('slack_channel_id')
            ->whereHas('participants', fn ($query) => $query->where('users.id', $user->id)->whereNotNull('staff_conversation_participants.muted_at'))
            ->pluck('slack_channel_id')->map(fn ($id) => (int) $id)
            ->merge(self::mutedDeskIdsOf($user))->unique()->values()->all();
    }

    /**
     * The V·Desks the person muted from the desk itself, kept in their settings.
     *
     * @return list<int>
     */
    public static function mutedDeskIdsOf(User $user): array
    {
        return collect((array) (Arr::get($user->settings, 'desk_muted') ?? []))
            ->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * What the person muted, as every app must show it: their muted V·Desks and Slack chats, where a Slack chat with a
     * colleague follows the Verba chat with the same person when there is one, also an archived one (verba-platforms.md L21).
     *
     * @return list<int>
     */
    public static function mutedChannelIds(User $user): array
    {
        $muted   = self::mutedDeskIdsOf($user);
        $directs = self::directMutes($user);
        if ($muted === [] && $directs->filter()->isEmpty()) {
            return [];
        }
        $paired = collect(StaffConversationResource::slackDirectMap($user))->intersectByKeys($directs);

        return collect($muted)->diff($paired)->merge($paired->filter(fn (int $channelId, int $userId) => $directs[$userId]))->unique()->values()->all();
    }

    /**
     * A Verba chat started with someone whose Slack chat is muted starts muted, so the mute does not get lost.
     */
    public static function carryMuteTo(StaffConversation $conversation): void
    {
        $people = $conversation->participants()->get();
        foreach ($people as $person) {
            $other     = $people->firstWhere('id', '<>', $person->id);
            $muted     = self::mutedDeskIdsOf($person);
            $channelId = $other && $muted !== [] ? StaffConversationResource::slackDirectMap($person)[$other->id] ?? null : null;
            if ($channelId && in_array((int) $channelId, $muted, true)) {
                $conversation->participants()->updateExistingPivot($person->id, ['muted_at' => now()]);
            }
        }
    }

    /**
     * Muting or unmuting a Slack chat whose Verba half is archived changes that half too. A listed Verba chat has its own mute.
     *
     * @param list<int> $before
     */
    public static function applyToArchivedDirects(User $user, array $before): void
    {
        $after   = self::mutedDeskIdsOf($user);
        $changed = array_merge(array_diff($before, $after), array_diff($after, $before));
        if ($changed === []) {
            return;
        }
        foreach (array_intersect(StaffConversationResource::slackDirectMap($user), $changed) as $otherId => $channelId) {
            StaffConversation::where('dm_key', StaffConversation::dmKey([$user->id, $otherId]))->first()
                ?->participants()->wherePivotNotNull('archived_at')->updateExistingPivot($user->id, ['muted_at' => in_array((int) $channelId, $after, true) ? now() : null]);
        }
    }

    /**
     * @return Collection<int, bool> colleague => whether the person muted their Verba chat
     */
    private static function directMutes(User $user): Collection
    {
        return DB::table('staff_conversation_participants as me')
            ->join('staff_conversations as chat', 'chat.id', '=', 'me.staff_conversation_id')
            ->join('staff_conversation_participants as other', 'other.staff_conversation_id', '=', 'chat.id')
            ->where('me.user_id', $user->id)->where('other.user_id', '<>', $user->id)->where('chat.type', 'dm')
            ->get(['other.user_id', 'me.muted_at'])
            ->mapWithKeys(fn (object $row) => [(int) $row->user_id => $row->muted_at !== null]);
    }

    private static function inVerba(User $user): int
    {
        return StaffMessage::query()
            ->join('staff_conversation_participants as me', fn ($join) => $join
                ->on('me.staff_conversation_id', '=', 'staff_messages.staff_conversation_id')
                ->where('me.user_id', $user->id))
            ->join('staff_conversations as chat', 'chat.id', '=', 'staff_messages.staff_conversation_id')
            ->whereNull('me.left_at')
            ->whereNull('me.archived_at')
            ->whereNull('me.muted_at')
            ->notWrittenBy($user->id)
            ->where(fn ($query) => $query->whereNull('staff_messages.staff_call_id')->orWhereIn('staff_messages.body', StaffCall::MISSED_ENTRY_MARKERS))
            ->whereRaw('staff_messages.created_at > coalesce(me.last_read_at, ?)', ['1970-01-01'])
            ->where(fn ($query) => $query
                ->where(fn ($people) => $people->whereNull('chat.context_type')->whereNull('chat.team_job_position_codes')->whereRaw('chat.is_alerts_feed is not true')
                    ->where(fn ($kind) => $kind->where('chat.type', '<>', 'group')->orWhereNull('chat.name')->orWhereRaw("trim(chat.name) = ''")))
                ->orWhereRaw('staff_messages.mentions @> ?', [json_encode([$user->id])]))
            ->count();
    }

    private static function inSlack(User $user): int
    {
        $directs = SlackChannel::directVisibleTo($user)->where('is_archived', false)->whereNotIn('id', self::mutedChannelIds($user))->pluck('id')->all();
        $desks   = SlackChannel::visibleTo($user)->where('is_archived', false)->pluck('id')
            ->merge(SlackChannel::privateVisibleTo($user)->where('is_archived', false)->pluck('id'))
            ->unique()->diff(self::mutedDeskIds($user))->values()->all();
        $counts  = GetSlackChannelUnreadCounts::make()->handle($user, [...$directs, ...$desks]);

        return collect($directs)->sum(fn ($id) => $counts[$id]['count'] ?? 0) + collect($desks)->sum(fn ($id) => $counts[$id]['mentions'] ?? 0);
    }
}
