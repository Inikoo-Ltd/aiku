<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Events\SlackDirectMessageChanged;
use App\Models\Chat\SlackMessage;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the members of a private channel that a message changed (INI-636). A channel can have many members and each is
 * checked, so it runs on the queue, with the message id only: queueing the event itself would put the message in its payload.
 */
class AnnounceSlackPrivateMessage
{
    use AsAction;

    public string $jobQueue = 'urgent';

    public int $jobTries = 1;

    public function handle(int $messageId, string $kind): void
    {
        $message = SlackMessage::withTrashed()->find($messageId);
        if ($message?->channel) {
            rescue(fn () => SlackDirectMessageChanged::dispatch($message->channel, $message, $kind), report: false);
        }
    }
}
