<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 27 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use App\Actions\Tasks\GetAikuAssistant;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Writes a notification as a Verba direct message from the Aiku assistant to one person.
 * SendStaffMessage strips tags, so a typed < would take the rest of the message, link included, with it.
 */
class SendStaffBotMessage
{
    use AsAction;

    public function handle(User $recipient, string $title, string $body, string $url = '', bool $isImportant = false): ?StaffMessage
    {
        if ($recipient->is_bot || !$recipient->status || $recipient->username === GetAikuAssistant::USERNAME) {
            return null;
        }

        $bot = GetAikuAssistant::run($recipient->group_id);

        $message = SendStaffMessage::run(
            StoreStaffConversation::run($bot, ['user_ids' => [$recipient->id]]),
            $bot,
            ['body' => preg_replace('/<(?=\S)/', '< ', implode("\n", array_filter([$title, $body, $url]))), 'is_important' => $isImportant]
        );

        if ($isImportant) {
            EmailUnreadAikuMessage::dispatch($message->id, $recipient->id)->delay(now()->addHours(EmailUnreadAikuMessage::AFTER_HOURS));
        }

        return $message;
    }
}
