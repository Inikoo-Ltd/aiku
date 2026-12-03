<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use App\Notifications\AikuMessageNotification;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Some hours after a message written as Aiku (aa), emails the person when they still have not read it, for those who were
 * not in aiku to see the modal. Once only, and never with the words of the message.
 */
class EmailUnreadAikuMessage
{
    use AsAction;

    public const int AFTER_HOURS = 3;

    public function handle(int $messageId, int $userId): bool
    {
        $user    = User::find($userId);
        $message = StaffMessage::with('conversation')->find($messageId);
        if (!$user || !$message || !$user->status || !$user->notificationEmail()
            || !GetUnreadAikuMessage::unread($user)->whereKey($message->id)->exists()) {
            return false;
        }

        $user->notify(new AikuMessageNotification($message));

        return true;
    }
}
