<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 26 Nov 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Events\SlackDirectMessageChanged;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The private path (INI-431/564): a message event of a Slack private channel brought by the aiku bot or by a member's opted-in
 * connection, while one of them is still in it (SyncSlackPrivateChannels::isBroughtLive). StoreSlackMessage::handle
 * keeps refusing every group, im and mpim event, so the public path is never a way in. DMs and group DMs never come here.
 * Its files are copied (by ids, served to members only, INI-441), its members are told by ids only (INI-636) and mentioned
 * members get a wordless push (NotifySlackPrivateMentions, INI-723); nothing else leaves the row: no broadcast on the
 * group's Slack channel, no NotifySlackMentions and no Home stories.
 */
class StoreSlackPrivateMessage
{
    use AsAction;

    /**
     * @param  array<string, mixed>  $event
     */
    public function handle(array $event): ?SlackMessage
    {
        if (Arr::get($event, 'channel_type') !== 'group' || !is_string($slackChannelId = Arr::get($event, 'channel'))) {
            return null;
        }
        $channel = SlackChannel::keptPrivate()->where('slack_id', $slackChannelId)->first();
        if (!$channel || !SyncSlackPrivateChannels::isBroughtLive($channel)) {
            return null;
        }

        $message = match (Arr::get($event, 'subtype')) {
            'message_deleted' => tap($channel->messages()->where('ts', (string) Arr::get($event, 'deleted_ts'))->first(), fn (?SlackMessage $message) => $message?->delete()),
            'message_changed' => StoreSlackMessage::make()->store($channel, (array) Arr::get($event, 'message', [])),
            default           => StoreSlackMessage::make()->store($channel, $event),
        };
        if ($message) {
            CopySlackMessageFile::dispatchFor($message);
            if (!$message->wasRecentlyCreated || Arr::get($event, 'subtype') !== 'message_changed') {
                rescue(fn () => NotifySlackPrivateMentions::dispatchFor($message), report: false);
            }
            if (!$message->sent_from_aiku && StoreSlackDirectMessage::carriesFileSentFromAiku($event)) {
                $message->forceFill(['sent_from_aiku' => true])->saveQuietly();
            }
            $kind = SlackDirectMessageChanged::kindOf($message);
            SlackDirectMessageChanged::announce($channel, $message, $kind === 'new' && Arr::get($event, 'subtype') === 'message_changed' ? 'changed' : $kind);
        }

        return $message;
    }
}
