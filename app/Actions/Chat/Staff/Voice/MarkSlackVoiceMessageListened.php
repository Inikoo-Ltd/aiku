<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Voice;

use App\Events\SlackChannelMessageChanged;
use App\Events\SlackDirectMessageChanged;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackVoiceListen;
use App\Models\SysAdmin\User;
use Illuminate\Http\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The "listened" tick on a Verba voice message sent to Slack: the first time someone other than its author plays it
 * in Verba. Readers of the channel only; ids and time only.
 */
class MarkSlackVoiceMessageListened
{
    use AsAction;

    public function handle(SlackMessage $message, User $listener): bool
    {
        if (($message->user_id ?? $message->slackUser?->user_id) === $listener->id) {
            return false;
        }

        $added = SlackVoiceListen::insertOrIgnore(['slack_message_id' => $message->id, 'user_id' => $listener->id, 'listened_at' => now()]) > 0;
        if ($added) {
            $channel = $message->channel;
            if ($channel->direct_type !== null) {
                SlackDirectMessageChanged::announce($channel, $message, 'changed');
            } else {
                rescue(fn () => SlackChannelMessageChanged::dispatch($channel, $message, 'changed'), report: false);
            }
        }

        return $added;
    }

    public function asController(SlackMessage $slackMessage, ActionRequest $request): Response
    {
        $channel = $slackMessage->channel;
        abort_unless($channel && $slackMessage->isVoice() && $channel->isReadableBy($request->user()), 404);

        $this->handle($slackMessage, $request->user());

        return response()->noContent();
    }
}
