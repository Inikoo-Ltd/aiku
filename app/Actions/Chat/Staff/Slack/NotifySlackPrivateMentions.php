<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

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
        if ($message->trashed() || !in_array($message->subtype, NotifySlackMentions::SUBTYPES, true)) {
            return;
        }
        $slackIds = array_values(array_diff(NotifySlackMentions::make()->newlyMentioned($message), [(string) $message->slack_user_id]));
        if ($slackIds !== []) {
            self::dispatch($message->id, $slackIds);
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
            ->filter(fn (User $user) => $channel->isPrivateVisibleTo($user) && !in_array($channel->id, StaffUnreadNumber::mutedDeskIds($user), true))
            ->each(function (User $user) use ($message) {
                $key = 'slack-private-mention:'.$message->id.':'.$user->id;
                if (Cache::add($key, true, now()->addWeek())) {
                    $payload = $this->payload($message, $user);
                    rescue(fn () => SendUserPushNotification::run($user, $payload), fn () => Cache::forget($key), false);
                    self::pushToApps($user, $message, $payload);
                }
            });
    }

    /**
     * @param array{title: string, body: string, tag: string} $payload
     */
    public static function pushToApps(User $user, SlackMessage $message, array $payload): void
    {
        if (!$user->fcmTokens()->exists()) {
            return;
        }
        StaffUnreadNumber::forgetSlack($user->id);
        rescue(fn () => $user->notify(new VerbaPushNotification($payload['title'], $payload['body'], $payload['tag'], [
            'type'          => 'verba',
            'kind'          => PushStaffMessage::MENTION,
            'slack_channel' => $message->slack_channel_id,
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
