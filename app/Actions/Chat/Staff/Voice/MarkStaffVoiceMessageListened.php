<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Voice;

use App\Events\StaffMessageSent;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Http\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The "listened" tick: the first time someone other than the author plays a voice message. Ids and times only.
 */
class MarkStaffVoiceMessageListened
{
    use AsAction;

    public function handle(StaffMessage $message, User $listener): bool
    {
        if ($message->user_id === $listener->id || !$message->markListenedBy($listener)) {
            return false;
        }

        StaffMessageSent::dispatch($message->refresh(), 'staff-message-updated');

        return true;
    }

    public function asController(StaffMessage $staffMessage, ActionRequest $request): Response
    {
        abort_unless($staffMessage->isVoice() && ShowStaffVoiceMessageAudio::mayHear($staffMessage, $request->user()), 404);

        $this->handle($staffMessage, $request->user());

        return response()->noContent();
    }
}
