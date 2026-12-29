<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Actions\Chat\Staff\Json\SearchSlackMessages;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Events\SlackDeskCountsChanged;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use App\Notifications\SlackMentionNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Ramsey\Uuid\Uuid;

/**
 * Tells the aiku users a live Slack message mentions (<@U…>), once per person and message, only if they chose a channel
 * for it on their profile and may see the channel. Called from StoreSlackMessage::handle (webhook events) right after the
 * store, so a new message counts only when this store created it, and an edit only for people the replaced wording did
 * not mention. PushSlackPublicMentions sends the short push of Verba's own mention choice. History syncs call store() and never reach here. <!here>, <!channel> and user groups are not followed.
 */
class NotifySlackMentions
{
    use AsAction;

    public const array SUBTYPES = [null, 'thread_broadcast', 'file_share', 'me_message'];

    public function handle(SlackMessage $message): void
    {
        StaffUnreadNumber::forgetSlackFor($message);
        if (!in_array($message->subtype, self::SUBTYPES, true)) {
            return;
        }

        $mentioned    = $this->newlyMentioned($message);
        $replyUserIds = $message->wasRecentlyCreated ? self::answeredUserIds($message) : [];
        if ($mentioned === [] && $replyUserIds === []) {
            return;
        }
        $channel      = $message->channel;
        $mentionedIds = self::linkedUsers($mentioned)->pluck('id')->all();
        if ($message->wasRecentlyCreated) {
            rescue(fn () => MarkSlackChannelRead::startBefore($message, [...$mentionedIds, ...$replyUserIds]), report: false);
        }
        array_map(StaffUnreadNumber::forgetSlack(...), $replyUserIds);
        SlackDeskCountsChanged::tell($message, array_values(array_diff([...$mentionedIds, ...$replyUserIds], [$message->user_id])));
        PushSlackPublicMentions::dispatch($message->id, array_values(array_diff($mentioned, [(string) $message->slack_user_id])), $replyUserIds)->delay(PushStaffMessage::WAIT_SECONDS);

        if ($mentioned === []) {
            return;
        }
        $users   = self::linkedUsers(array_diff($mentioned, [(string) $message->slack_user_id]))
            ->reject(fn (User $user) => $user->id === $message->user_id)
            ->filter(fn (User $user) => UserNotificationEnum::SLACK_MENTION->channelsFor($user) !== [] && $channel->isVisibleTo($user) && !in_array($channel->id, StaffUnreadNumber::mutedDeskIds($user), true));
        if ($users->isEmpty()) {
            return;
        }

        $title = __(':name mentioned you in #:channel', ['name' => $this->authorName($message), 'channel' => $channel->name]);
        $body  = $this->excerpt($message);
        $url   = SearchSlackMessages::messageUrl($message);

        foreach ($users as $user) {
            rescue(fn () => $this->notify($user, $message, $title, $body, $url));
        }
    }

    /**
     * NotifyUserOnChosenChannels with a fixed notification id, so a message notifies each person once.
     */
    private function notify(User $user, SlackMessage $message, string $title, string $body, string $url): void
    {
        $id = Uuid::uuid5(Uuid::NAMESPACE_URL, 'aiku:slack-mention/'.$message->id.'/'.$user->id)->toString();
        if (DatabaseNotification::whereKey($id)->exists()) {
            return;
        }

        $channels               = UserNotificationEnum::SLACK_MENTION->deliverTo($user);
        $notification           = new SlackMentionNotification($message, $title, $body, $url);
        $notification->id       = $id;
        $notification->byEmail  = in_array('email', $channels, true) && (bool) $user->notificationEmail();
        $user->notify($notification);

        if (in_array('browser', $channels, true) && $user->pushSubscriptions()->exists()) {
            SendUserPushNotification::dispatch($user, ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => UserNotificationEnum::SLACK_MENTION->value.'-'.$message->id]);
        }
    }

    /**
     * Whose thread a new message answers: everyone else who wrote in that thread, as in a Slack group chat (verba-platforms.md L1).
     *
     * @return list<int>
     */
    public static function answeredUserIds(SlackMessage $message): array
    {
        if ($message->thread_ts === null || $message->thread_ts === $message->ts) {
            return [];
        }
        $writers = SlackMessage::where('slack_channel_id', $message->slack_channel_id)
            ->where(fn ($query) => $query->where('ts', $message->thread_ts)->orWhere('thread_ts', $message->thread_ts))
            ->whereKeyNot($message->id)
            ->toBase()->distinct()->get(['user_id', 'slack_user_id']);
        $slackIds = $writers->pluck('slack_user_id')->filter()->reject(fn (string $slackId) => $slackId === $message->slack_user_id)->unique()->values()->all();

        return self::linkedUsers($slackIds)->pluck('id')->merge($writers->pluck('user_id')->filter())
            ->map(fn ($id) => (int) $id)->unique()->reject(fn (int $id) => $id === $message->user_id)->values()->all();
    }

    public static function escapeForSlack(string $text): string
    {
        return strtr($text, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;']);
    }

    /**
     * @return list<string>
     */
    public function newlyMentioned(SlackMessage $message): array
    {
        if ($message->wasRecentlyCreated) {
            return self::mentionsIn($message->text);
        }
        if (!$message->wasChanged('text')) {
            return [];
        }

        return array_values(array_diff(self::mentionsIn($message->text), self::mentionsBefore($message)));
    }

    /**
     * Whom a message mentioned before its last edit.
     *
     * @return list<string>
     */
    public static function mentionsBefore(SlackMessage $message): array
    {
        return self::mentionsIn(self::textBefore($message));
    }

    public static function textBefore(SlackMessage $message): ?string
    {
        return $message->versions()->reorder('id', 'desc')->value('text');
    }

    public static function callsEveryone(?string $text): bool
    {
        return str_contains((string) $text, '<!channel>') || str_contains((string) $text, '<!here>');
    }

    /**
     * @return list<string>
     */
    public static function mentionsIn(?string $text): array
    {
        preg_match_all('/<@([UW][A-Z0-9]+)(?:\|[^>]*)?>/', (string) $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @param  array<int, string>  $slackIds
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function linkedUsers(array $slackIds)
    {
        if ($slackIds === []) {
            return collect();
        }
        return User::where('status', true)
            ->whereExists(fn ($query) => $query->from('slack_users')
                ->whereColumn('slack_users.user_id', 'users.id')
                ->whereIn('slack_users.slack_id', $slackIds)
                ->where('slack_users.is_bot', false)
                ->where('slack_users.is_deleted', false)
                ->where(fn ($link) => $link->whereNotNull('slack_users.link_confirmed_at')->orWhereRaw('lower(slack_users.email) = lower(users.email)'))
                ->whereRaw("coalesce((slack_users.data->>'is_restricted')::boolean, false) = false"))
            ->orderBy('id')
            ->get();
    }

    public function authorName(SlackMessage $message): string
    {
        $slackUser = $message->slack_user_id ? SlackUser::where('slack_id', $message->slack_user_id)->first(['display_name', 'real_name', 'name']) : null;

        return $message->user?->chatName()
            ?? ($slackUser?->display_name ?: $slackUser?->real_name ?: $slackUser?->name)
            ?? __('Someone');
    }

    private function excerpt(SlackMessage $message): string
    {
        $nodes = FormatSlackMessages::make()->handle(collect([$message]));

        return Str::limit(Str::squish(RefreshSlackMessageSearch::readableText($nodes[$message->id] ?? [], $message->data ?? [])), 140);
    }
}
