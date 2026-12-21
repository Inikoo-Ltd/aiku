<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff;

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

    private static function slackKey(int $userId): string
    {
        return 'staff-unread-number-slack:'.$userId;
    }

    /**
     * The Slack channels of the connected V·Desks the person muted: their mentions count nowhere.
     *
     * @return list<int>
     */
    public static function mutedDeskIds(User $user): array
    {
        return StaffConversation::whereNotNull('slack_channel_id')
            ->whereHas('participants', fn ($query) => $query->where('users.id', $user->id)->whereNotNull('staff_conversation_participants.muted_at'))
            ->pluck('slack_channel_id')->map(fn ($id) => (int) $id)->values()->all();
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
        $desks   = SlackChannel::readableBy($user)->whereNull('direct_type')->whereNotIn('id', self::mutedDeskIds($user))->pluck('id')->all();
        $counts  = GetSlackChannelUnreadCounts::make()->handle($user, [...$directs, ...$desks]);

        return collect($directs)->sum(fn ($id) => $counts[$id]['count'] ?? 0) + collect($desks)->sum(fn ($id) => $counts[$id]['mentions'] ?? 0);
    }
}
