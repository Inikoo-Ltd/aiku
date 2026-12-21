<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Events\SlackDirectMessageChanged;
use Illuminate\Support\Facades\DB;
use App\Models\Chat\StaffConversation;
use App\Events\BroadcastSlackNotice;
use App\Actions\Chat\Staff\Json\SearchSlackMessages;
use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\SysAdmin\User;
use App\Notifications\VerbaPushNotification;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the members of a private Slack channel who are @-mentioned in it (INI-723), the way Verba tells about its own
 * mentions: a push to browsers and the Verba apps with no words and no channel name, under the person's Verba mention choice, and the Activity row.
 * Whoever is not a member at the moment of sending (privateVisibleTo, no role bypass) gets nothing. The mentioned people
 * are worked out inline, where the store still knows what is new; the job carries the message id and Slack ids only.
 */
class NotifySlackPrivateMentions
{
    use AsAction;

    public string $jobQueue = 'urgent';

    public int $jobTries = 1;

    public static function dispatchFor(SlackMessage $message): void
    {
        StaffUnreadNumber::forgetSlackFor($message);
        if ($message->trashed() || !in_array($message->subtype, NotifySlackMentions::SUBTYPES, true)) {
            return;
        }
        $slackIds = array_values(array_diff(NotifySlackMentions::make()->newlyMentioned($message), [(string) $message->slack_user_id]));
        if ($slackIds !== []) {
            self::dispatch($message->id, $slackIds)->delay(PushStaffMessage::WAIT_SECONDS);
        }
    }

    /**
     * @param  array<int, string>  $slackIds
     */
    public function handle(int $messageId, array $slackIds): void
    {
        $message = SlackMessage::find($messageId);
        $channel = $message ? SlackChannel::keptPrivate()->find($message->slack_channel_id) : null;
        if (!$channel || $slackIds === []) {
            return;
        }

        NotifySlackMentions::linkedUsers(array_values(array_filter($slackIds, 'is_string')))
            ->reject(fn (User $user) => $user->id === $message->user_id
                || in_array((string) $message->slack_user_id, SlackChannel::linkedSlackIds($user), true)
                || $user->isFocusing()
                || !PushStaffMessage::choicesOf($user)[PushStaffMessage::MENTION])
            ->filter(fn (User $user) => $channel->isPrivateVisibleTo($user) && !in_array($channel->id, StaffUnreadNumber::mutedDeskIds($user), true) && !self::hasRead($user, $message))
            ->each(function (User $user) use ($message, $channel) {
                $key = 'slack-private-mention:'.$message->id.':'.$user->id;
                if (Cache::add($key, true, now()->addWeek())) {
                    $payload = $this->payload($message, $user);
                    rescue(fn () => SendUserPushNotification::run($user, $payload), fn () => Cache::forget($key), false);
                    BroadcastSlackNotice::dispatch($user->id, $channel->id, (string) $message->ts, PushStaffMessage::MENTION, false, true, $payload, self::connectedChat($user, $message)?->ulid, self::threadOf($message));
                    self::pushToApps($user, $message, $payload);
                }
            });
    }

    /**
     * Someone who already has the message on screen is not told about it; a mention added to an older message always counts as new.
     * The read position says nothing about a reply in a thread.
     */
    public static function hasRead(User $user, SlackMessage $message): bool
    {
        if (self::threadOf($message)) {
            return false;
        }
        $readUpTo = DB::table('slack_channel_reads')->where('user_id', $user->id)->where('slack_channel_id', $message->slack_channel_id)->value('last_read_ts');

        return $readUpTo !== null && strcmp((string) $readUpTo, (string) $message->ts) >= 0 && !$message->versions()->exists();
    }

    public static function threadOf(SlackMessage $message): ?string
    {
        return SlackDirectMessageChanged::isThreadReply($message) ? (string) $message->thread_ts : null;
    }

    public static function connectedChat(User $user, SlackMessage $message): ?StaffConversation
    {
        return StaffConversation::where('slack_channel_id', $message->slack_channel_id)
            ->whereHas('activeParticipants', fn ($query) => $query->where('users.id', $user->id))
            ->first();
    }

    /**
     * A V·Desk connected to Slack opens as its Verba chat, and each V·Desk keeps one notification that the app takes away once it is read.
     *
     * @param array{title: string, body: string, tag: string} $payload
     */
    public static function pushToApps(User $user, SlackMessage $message, array $payload): void
    {
        if (!$user->fcmTokens()->exists()) {
            return;
        }
        $conversation = self::connectedChat($user, $message);
        rescue(fn () => $user->notify(new VerbaPushNotification($payload['title'], $payload['body'], 'slack-mention-'.$message->slack_channel_id, [
            'type'          => 'verba',
            'kind'          => PushStaffMessage::MENTION,
            'conversation'  => $conversation?->ulid,
            'slack_channel' => $message->slack_channel_id,
            'in_thread'     => self::threadOf($message) ? '1' : '0',
            'thread_ts'     => self::threadOf($message),
            'is_ops'        => '0',
            'unread'        => StaffUnreadNumber::of($user),
        ])), report: false);
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string, skip_in_front: bool}
     */
    private function payload(SlackMessage $message, User $user): array
    {
        $locale = $user->language?->code ?: 'en';

        return [
            'title'         => __('You were mentioned in a private channel', [], $locale),
            'body'          => __('Open Verba to read it', [], $locale),
            'url'           => SearchSlackMessages::messageUrl($message),
            'tag'           => 'slack-private-mention-'.$message->id,
            'skip_in_front' => true,
        ];
    }
}
