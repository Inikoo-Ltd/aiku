<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Events;

use App\Actions\Chat\Staff\Slack\MarkSlackChannelRead;
use App\Actions\Chat\Staff\Slack\AnnounceSlackPrivateMessage;
use App\Actions\Chat\Staff\Slack\GetSlackChannelMessages;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A message of a Slack DM, group DM (INI-593) or private channel (INI-636) arrived, changed or was deleted. Ids only, never words, to each member's own
 * channel (grp.slack-direct.{user}); the screen reads the message again through readableBy.
 */
class SlackDirectMessageChanged implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(public SlackChannel $channel, public SlackMessage $message, public string $kind)
    {
    }

    public function broadcastOn(): array
    {
        $userIds = SlackUser::whereIn('slack_id', $this->channel->membersInVerba()->select('slack_user_id'))->whereNotNull('user_id')->pluck('user_id')->unique();

        return User::whereIn('id', $userIds)->get()
            ->filter(fn (User $user) => $this->channel->direct_type ? SlackChannel::privateReader($user) !== null : $this->channel->isPrivateVisibleTo($user))
            ->map(fn (User $user) => new PrivateChannel('grp.slack-direct.'.$user->id))
            ->values()->all();
    }

    public function broadcastWhen(): bool
    {
        return SlackChannel::whereKey($this->channel->id)
            ->where(fn ($query) => $query->where(fn ($direct) => $direct->keptDirect())->orWhere(fn ($private) => $private->keptPrivate()))
            ->exists();
    }

    public function broadcastAs(): string
    {
        return 'slack-message';
    }

    /**
     * @return array{channel_id: int, is_direct: bool, kind: string, ts: string, user_id: int|null, at: float, in_thread: bool, message: null, parent: null, reactors: array<string, never>}
     */
    public function broadcastWith(): array
    {
        return ['channel_id' => $this->channel->id, 'is_direct' => $this->channel->direct_type !== null, 'kind' => $this->kind, 'ts' => $this->message->ts, 'user_id' => $this->message->user_id, 'at' => microtime(true), 'in_thread' => self::isThreadReply($this->message), 'message' => null, 'parent' => null, 'reactors' => []];
    }

    /**
     * A reply only its thread shows: it is told to the people in that thread and never adds to unread counts.
     */
    public static function isThreadReply(SlackMessage $message): bool
    {
        return $message->thread_ts !== null && $message->thread_ts !== $message->ts && $message->subtype !== 'thread_broadcast';
    }

    /**
     * Only a newly stored message the channel itself shows is new, so thread replies and joins never add to unread counts.
     */
    public static function kindOf(SlackMessage $message): string
    {
        if ($message->trashed()) {
            return 'deleted';
        }
        $isInStream = ($message->thread_ts === null || $message->thread_ts === $message->ts || $message->subtype === 'thread_broadcast')
            && !in_array($message->subtype, GetSlackChannelMessages::SYSTEM_SUBTYPES, true);

        return $message->wasRecentlyCreated && $isInStream ? 'new' : 'changed';
    }

    /**
     * A private channel can have many members and each is checked, so that runs on the queue, which gets ids only: never
     * queue this event itself, its payload would hold the message.
     */
    public static function announce(SlackChannel $channel, SlackMessage $message, string $kind): void
    {
        if ($kind === 'new' && self::kindOf($message) === 'new') {
            rescue(fn () => MarkSlackChannelRead::startBefore($message), report: false);
        }
        if ($channel->direct_type === null) {
            rescue(fn () => AnnounceSlackPrivateMessage::dispatch($message->id, $kind), report: false);

            return;
        }
        if ($kind === 'new' && self::kindOf($message) === 'new') {
            $conversation = rescue(fn () => \App\Actions\Chat\Staff\Slack\TouchStaffDirectFromSlack::run($channel, $message));
            rescue(fn () => \App\Actions\Chat\Staff\PushSlackDirectMessage::dispatch($message->id, $conversation?->id)->delay(\App\Actions\Chat\Staff\PushStaffMessage::WAIT_SECONDS));
        } elseif ($kind === 'new' && $message->wasRecentlyCreated && self::isThreadReply($message)) {
            rescue(fn () => \App\Actions\Chat\Staff\PushSlackDirectMessage::dispatch($message->id, \App\Actions\Chat\Staff\PushSlackDirectMessage::chatOf($channel)?->id)->delay(\App\Actions\Chat\Staff\PushStaffMessage::WAIT_SECONDS));
        }
        rescue(fn () => self::dispatch($channel, $message, $kind), report: false);
    }
}
