<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Records;

use App\Actions\Chat\Staff\Json\SearchSlackMessages;
use App\Actions\Chat\Staff\Scheduled\StoreStaffMessageReminder;
use App\Actions\Chat\Staff\Slack\FormatSlackMessages;
use App\Actions\Chat\Staff\Slack\GetSlackChannelMessages;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;

/**
 * The only answers to: may this person copy this message into a ticket or task, what does it say, who wrote it and
 * where does it open (INI-464).
 */
class StaffMessageSource
{
    public static function find(string $source, int $id): SlackMessage|StaffMessage|null
    {
        return $source === 'slack' ? SlackMessage::find($id) : StaffMessage::find($id);
    }

    public static function mayCopy(User $user, SlackMessage|StaffMessage|null $message): bool
    {
        if (!StoreStaffMessageReminder::mayRemind($user, $message)) {
            return false;
        }

        if ($message instanceof StaffMessage) {
            return !$message->staff_call_id && $message->conversation->canBeWrittenToBy($user);
        }

        return !in_array($message->subtype, GetSlackChannelMessages::SYSTEM_SUBTYPES, true)
            && !($message->channel->direct_type !== null && $message->data === null);
    }

    /**
     * Every Verba chat, private Slack channel and DM: its words are for its members, so copying them out is confirmed
     * first and never reaches Slack.
     */
    public static function isPrivate(SlackMessage|StaffMessage $message): bool
    {
        return $message instanceof StaffMessage || !$message->channel->is_public;
    }

    public static function author(SlackMessage|StaffMessage $message): ?User
    {
        if ($message instanceof StaffMessage) {
            return $message->user;
        }

        return GetSlackChannelMessages::isBotMessage($message) ? null : $message->user ?? $message->slackUser?->user;
    }

    public static function authorName(SlackMessage|StaffMessage $message): string
    {
        $slackUser = $message instanceof SlackMessage ? $message->slackUser : null;

        return self::author($message)?->chatName() ?? ($slackUser?->display_name ?: $slackUser?->real_name ?: $slackUser?->name ?: __('Unknown person'));
    }

    public static function text(SlackMessage|StaffMessage $message): string
    {
        return trim($message instanceof StaffMessage
            ? \App\Actions\Chat\Staff\Text\StaffMessageText::forOldApps($message)
            : FormatSlackMessages::plainText(FormatSlackMessages::make()->handle([$message])[$message->id] ?? []));
    }

    public static function url(SlackMessage|StaffMessage $message): string
    {
        if ($message instanceof SlackMessage) {
            return SearchSlackMessages::messageUrl($message);
        }

        $conversation = $message->conversation;

        return route($conversation->isVerbration() ? 'grp.chat.staff.groups.show' : 'grp.chat.staff.show', ['staffConversation' => $conversation->ulid, 'message' => $message->id]);
    }

    /**
     * The message's whole thread, oldest first, without what this person may not copy.
     *
     * @return Collection<int, SlackMessage|StaffMessage>
     */
    public static function thread(User $user, SlackMessage|StaffMessage $message): Collection
    {
        if ($message instanceof StaffMessage) {
            $rootId  = $message->parent_id ?? $message->id;
            $thread  = StaffMessage::where('staff_conversation_id', $message->staff_conversation_id)
                ->where(fn ($query) => $query->whereKey($rootId)->orWhere('parent_id', $rootId))->orderBy('id')->get();
        } else {
            $rootTs = $message->thread_ts ?? $message->ts;
            $thread = SlackMessage::where('slack_channel_id', $message->slack_channel_id)
                ->where(fn ($query) => $query->where('ts', $rootTs)->orWhere('thread_ts', $rootTs))->orderBy('ts')->get();
        }

        $relation = $message instanceof StaffMessage ? 'conversation' : 'channel';
        $thread->each->setRelation($relation, $message->{$relation});

        return $thread->filter(fn (SlackMessage|StaffMessage $reply) => self::mayCopy($user, $reply))->values();
    }
}
