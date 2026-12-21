<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff;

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

        $conversation = $conversationId ? StaffConversation::with('participants')->find($conversationId) : null;
        $readUpTo     = DB::table('slack_channel_reads')->where('slack_channel_id', $channel->id)->pluck('last_read_ts', 'user_id');

        User::whereIn('id', SlackUser::whereIn('slack_id', $channel->members()->select('slack_user_id'))->whereNotNull('user_id')->select('user_id'))
            ->where('status', true)
            ->get()
            ->reject(fn (User $user) => $user->id === $message->user_id
                || in_array((string) $message->slack_user_id, SlackChannel::linkedSlackIds($user), true)
                || $user->isFocusing()
                || $conversation?->participants->firstWhere('id', $user->id)?->pivot->muted_at
                || strcmp((string) ($readUpTo[$user->id] ?? ''), (string) $message->ts) >= 0
                || !$channel->isDirectVisibleTo($user))
            ->each(function (User $user) use ($message, $channel, $conversation) {
                StaffUnreadNumber::forgetSlack($user->id);
                if ($kind = $this->kindFor($message, $channel, $user)) {
                    $payload = $this->payload($message, $channel, $conversation, $user, $kind);
                    rescue(fn () => SendUserPushNotification::run($user, $payload), report: false);
                    if (!$conversation) {
                        BroadcastSlackNotice::dispatch($user->id, $channel->id, (string) $message->ts, $kind, true, true, $payload);
                    }
                    if (!$user->fcmTokens()->exists()) {
                        return;
                    }
                    rescue(fn () => $user->notify(new VerbaPushNotification($payload['title'], $payload['body'], $payload['tag'], [
                        'type'          => 'verba',
                        'kind'          => $kind,
                        'conversation'  => $conversation?->ulid,
                        'slack_channel' => $channel->id,
                        'is_ops'        => '0',
                        'unread'        => $payload['unread'],
                    ])), report: false);
                }
            });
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
