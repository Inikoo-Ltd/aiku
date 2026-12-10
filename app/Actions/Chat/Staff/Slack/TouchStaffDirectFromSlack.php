<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Chat\Staff\StoreStaffConversation;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A new message in the Slack DM of two people who both read their Slack DMs in Verba moves their Verba DM, which shows
 * that Slack DM, to the top of their chats (INI-730): it is made if it did not exist yet and its last message time
 * becomes the Slack message's, so the side bar, the chat tabs and the phones list it like any other chat.
 */
class TouchStaffDirectFromSlack
{
    use AsAction;

    public function handle(SlackChannel $channel, SlackMessage $message): ?StaffConversation
    {
        if ($channel->direct_type !== 'im') {
            return null;
        }

        $people = User::whereIn('id', SlackUser::whereIn('slack_id', $channel->members()->select('slack_user_id'))->whereNotNull('user_id')->select('user_id'))
            ->where('status', true)->get();
        if ($people->count() !== 2 || $people->contains(fn (User $person) => SlackChannel::privateReader($person) === null)) {
            return null;
        }

        $author       = $people->firstWhere('id', $message->user_id) ?? $people->first();
        $conversation = StoreStaffConversation::make()->handle($author, ['user_ids' => $people->pluck('id')->all()]);

        StaffConversation::whereKey($conversation->id)
            ->where(fn ($query) => $query->whereNull('last_message_at')->orWhere('last_message_at', '<', $message->sent_at))
            ->update(['last_message_at' => $message->sent_at]);

        return $conversation;
    }
}
