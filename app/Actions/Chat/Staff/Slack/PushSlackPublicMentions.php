<?php

/*
 * Author: Louis Perez <https://github.com/louis-perez>
 * Created: Mon, 21 Dec 2026 Western Indonesia Time, Indonesia
 * Copyright (c) 2026, Louis Perez
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Events\BroadcastSlackNotice;
use App\Actions\Chat\Staff\Json\SearchSlackMessages;
use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\SetStaffNickname;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the people @-mentioned in a public Slack V·Desk on their phones and browsers, under Verba's own mention choice
 * (verba-platforms.md, L10): who mentioned them, never the words. A browser that already gets the longer notification of
 * the profile's Slack mention switch gets only that one.
 */
class PushSlackPublicMentions
{
    use AsAction;

    public string $jobQueue = 'default';

    public int $jobTries = 1;

    /**
     * @param array<int, string> $slackIds
     */
    public function handle(int $messageId, array $slackIds): void
    {
        $message = SlackMessage::find($messageId);
        $channel = $message ? SlackChannel::kept()->find($message->slack_channel_id) : null;
        if (!$channel || $slackIds === []) {
            return;
        }

        $author     = $message->user;
        $authorName = NotifySlackMentions::make()->authorName($message);

        NotifySlackMentions::linkedUsers($slackIds)
            ->reject(fn (User $user) => $user->id === $message->user_id
                || in_array((string) $message->slack_user_id, SlackChannel::linkedSlackIds($user), true)
                || $user->isFocusing()
                || !PushStaffMessage::choicesOf($user)[PushStaffMessage::MENTION])
            ->filter(fn (User $user) => $channel->isVisibleTo($user) && !in_array($channel->id, StaffUnreadNumber::mutedDeskIds($user), true) && !NotifySlackPrivateMentions::hasRead($user, $message) && Cache::add('slack-public-mention:'.$message->id.':'.$user->id, true, now()->addWeek()))
            ->each(function (User $user) use ($message, $channel, $author, $authorName) {
                $payload = [
                    ...PushStaffMessage::words($user, PushStaffMessage::MENTION, $author ? SetStaffNickname::nameFor($user, $author->id, $authorName) : $authorName),
                    'url'           => SearchSlackMessages::messageUrl($message),
                    'tag'           => 'slack-mention-'.$message->id,
                    'skip_in_front' => true,
                ];
                $isToldByProfile = in_array('browser', UserNotificationEnum::SLACK_MENTION->deliverTo($user), true) && $user->pushSubscriptions()->exists();
                if (!$isToldByProfile) {
                    rescue(fn () => SendUserPushNotification::run($user, $payload), report: false);
                    BroadcastSlackNotice::dispatch($user->id, $channel->id, (string) $message->ts, PushStaffMessage::MENTION, false, false, $payload, NotifySlackPrivateMentions::connectedChat($user, $message)?->ulid, NotifySlackPrivateMentions::isInThread($message));
                }
                NotifySlackPrivateMentions::pushToApps($user, $message, $payload);
            });
    }
}
