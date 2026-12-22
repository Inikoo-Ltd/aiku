<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff;

use Illuminate\Support\Arr;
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
        $isForEveryone = str_contains((string) $message->text, '<!channel>') || str_contains((string) $message->text, '<!here>');
        $slackIds      = $isForEveryone
            ? SlackChannelMember::where('slack_channel_id', $message->slack_channel_id)->pluck('slack_user_id')->all()
            : NotifySlackMentions::mentionsIn($message->text);
        if ($slackIds !== []) {
            SlackUser::whereIn('slack_id', $slackIds)->whereNotNull('user_id')->pluck('user_id')->each(fn ($id) => self::forgetSlack((int) $id));
        }
        if ($isForEveryone) {
            User::where('status', true)->whereJsonContains('settings->desk_starred', 'slack-'.$message->slack_channel_id)->pluck('id')->each(fn ($id) => self::forgetSlack((int) $id));
        }
    }

    /**
     * The public V·Desks whose mentions count for the person: the ones they are in or starred (Louis, 21 Dec 2026). Archived ones never count.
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
        $muted   = StaffConversation::where('type', 'dm')->whereHas('participants', fn ($query) => $query->where('users.id', $user->id)->whereNotNull('staff_conversation_participants.muted_at'))
            ->with('participants:id')->get()->flatMap(fn (StaffConversation $conversation) => $conversation->participants->pluck('id'))->unique()->all();
        $silent  = array_values(array_intersect_key(StaffConversationResource::slackDirectMap($user), array_flip($muted)));
        $directs = SlackChannel::directVisibleTo($user)->where('is_archived', false)->whereNotIn('id', $silent)->pluck('id')->all();
        $desks   = SlackChannel::visibleTo($user)->whereIn('id', self::countedPublicDeskIds($user))->where('is_archived', false)->pluck('id')
            ->merge(SlackChannel::privateVisibleTo($user)->where('is_archived', false)->pluck('id'))
            ->unique()->diff(self::mutedDeskIds($user))->values()->all();
        $counts  = GetSlackChannelUnreadCounts::make()->handle($user, [...$directs, ...$desks]);

        return collect($directs)->sum(fn ($id) => $counts[$id]['count'] ?? 0) + collect($desks)->sum(fn ($id) => $counts[$id]['mentions'] ?? 0);
    }
}
