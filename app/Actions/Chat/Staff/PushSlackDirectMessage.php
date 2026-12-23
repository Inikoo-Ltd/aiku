<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff;

use App\Events\SlackDirectMessageChanged;
use App\Actions\Chat\Staff\Slack\NotifySlackMentions;
use App\Events\BroadcastSlackNotice;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use App\Notifications\VerbaPushNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The push of a message in a Slack direct or group chat (verba-platforms.md, L1; Louis, 21 Dec 2026, amends INI-593): the
 * same one a chat kept in Verba sends, who wrote and never what, to the members who read their Slack chats in Verba. The
 * job carries ids only. A message whose author has not opted in is a gap and is not told about.
 */
class PushSlackDirectMessage
{
    use AsAction;

    public const int LATE_MINUTES = 10;

    public string $jobQueue = 'default';

    public int $jobTries = 1;

    public function handle(int $messageId, ?int $conversationId = null): void
    {
        $message = SlackMessage::find($messageId);
        $channel = $message ? SlackChannel::keptDirect()->find($message->slack_channel_id) : null;
        if (!$channel || $message->data === null || $message->sent_at->lt(now()->subMinutes(self::LATE_MINUTES)) || !Cache::add('slack-direct-push:'.$message->id, true, now()->addDay())) {
            return;
        }

        $threadTs     = SlackDirectMessageChanged::isThreadReply($message) ? (string) $message->thread_ts : null;
        $inThread     = $threadTs && $channel->direct_type !== 'im' ? $this->peopleOfThread($message) : null;
        $conversation = $conversationId ? StaffConversation::with('participants')->find($conversationId) : null;
        $readUpTo     = DB::table('slack_channel_reads')->where('slack_channel_id', $channel->id)->pluck('last_read_ts', 'user_id');

        User::whereIn('id', SlackUser::whereIn('slack_id', $channel->members()->select('slack_user_id'))->whereNotNull('user_id')->select('user_id'))
            ->where('status', true)
            ->get()
            ->reject(fn (User $user) => $user->id === $message->user_id
                || in_array((string) $message->slack_user_id, SlackChannel::linkedSlackIds($user), true)
                || $user->isFocusing()
                || $conversation?->participants->firstWhere('id', $user->id)?->pivot->muted_at
                || (!$threadTs && strcmp((string) ($readUpTo[$user->id] ?? ''), (string) $message->ts) >= 0)
                || ($inThread !== null && array_intersect($inThread, SlackChannel::linkedSlackIds($user)) === [])
                || !$channel->isDirectVisibleTo($user)
                || in_array($channel->id, StaffUnreadNumber::mutedChannelIds($user), true))
            ->each(function (User $user) use ($message, $channel, $conversation, $threadTs) {
                StaffUnreadNumber::forgetSlack($user->id);
                if ($kind = $this->kindFor($message, $channel, $user)) {
                    $payload = $this->payload($message, $channel, $conversation, $user, $kind);
                    rescue(fn () => SendUserPushNotification::run($user, $payload), report: false);
                    if (!$conversation || $threadTs) {
                        BroadcastSlackNotice::dispatch($user->id, $channel->id, (string) $message->ts, $kind, true, true, $payload, $conversation?->ulid, $threadTs);
                    }
                    if (!$user->fcmTokens()->exists()) {
                        return;
                    }
                    rescue(fn () => $user->notify(new VerbaPushNotification($payload['title'], $payload['body'], $payload['tag'], [
                        'type'          => 'verba',
                        'kind'          => $kind,
                        'conversation'  => $conversation?->ulid,
                        'slack_channel' => $channel->id,
                        'in_thread'     => $threadTs ? '1' : null,
                        'thread_ts'     => $threadTs,
                        'is_ops'        => '0',
                        'unread'        => $payload['unread'],
                    ])), report: false);
                }
            });
    }

    /**
     * The Verba chat of a one-to-one Slack chat, if the two have one: a reply in a thread never makes it.
     */
    public static function chatOf(SlackChannel $channel): ?StaffConversation
    {
        if ($channel->direct_type !== 'im') {
            return null;
        }
        $people = SlackUser::whereIn('slack_id', $channel->members()->select('slack_user_id'))->whereNotNull('user_id')->pluck('user_id')->unique()->values()->all();

        return count($people) === 2
            ? StaffConversation::where('type', 'dm')->whereNull('context_type')->has('participants', '=', 2)
                ->whereHas('participants', fn ($query) => $query->where('users.id', $people[0]))
                ->whereHas('participants', fn ($query) => $query->where('users.id', $people[1]))->first()
            : null;
    }

    /**
     * Who a reply in a thread of a group chat is for: everyone who wrote in that thread, and whoever the reply mentions.
     *
     * @return list<string>
     */
    private function peopleOfThread(SlackMessage $message): array
    {
        return SlackMessage::where('slack_channel_id', $message->slack_channel_id)
            ->where(fn ($query) => $query->where('ts', $message->thread_ts)->orWhere('thread_ts', $message->thread_ts))
            ->whereNotNull('slack_user_id')->distinct()->pluck('slack_user_id')
            ->merge(NotifySlackMentions::mentionsIn($message->text))->unique()->values()->all();
    }

    private function kindFor(SlackMessage $message, SlackChannel $channel, User $user): ?string
    {
        $choices     = PushStaffMessage::choicesOf($user);
        $isMentioned = collect(SlackChannel::linkedSlackIds($user))->contains(fn (string $slackId) => str_contains((string) $message->text, '<@'.$slackId));
        if ($isMentioned && $choices[PushStaffMessage::MENTION]) {
            return PushStaffMessage::MENTION;
        }
        $kind = $channel->direct_type === 'im' ? PushStaffMessage::DIRECT : PushStaffMessage::GROUP;

        return $choices[$kind] ? $kind : null;
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string, skip_in_front: bool, unread: int}
     */
    private function payload(SlackMessage $message, SlackChannel $channel, ?StaffConversation $conversation, User $user, string $kind): array
    {
        $author = $message->user;
        $name   = $author
            ? SetStaffNickname::nameFor($user, $author->id, $author->chatName())
            : (SlackUser::where('slack_id', $message->slack_user_id)->value('real_name') ?: 'Slack');

        return [
            ...PushStaffMessage::words($user, $kind, $name),
            'url'           => $conversation ? route('grp.chat.staff.show', ['staffConversation' => $conversation->ulid]) : route('grp.chat.staff.direct.slack.show', ['slackChannel' => $channel->id]),
            'tag'           => $conversation ? 'staff-'.$conversation->ulid : 'slack-direct-'.$channel->id,
            'skip_in_front' => true,
            'unread'        => StaffUnreadNumber::of($user),
        ];
    }
}
