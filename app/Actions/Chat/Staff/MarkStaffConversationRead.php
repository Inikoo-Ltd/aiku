<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffConversationRead;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MarkStaffConversationRead
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $user): void
    {
        $readAt     = now();
        $mine       = $conversation->participants()->whereKey($user->id)->first()?->pivot;
        $lastReadAt = $mine?->last_read_at;
        $hadUnread  = $conversation->messages()->notWrittenBy($user->id)->whereRaw('created_at > coalesce(?::timestamptz, ?)', [$lastReadAt, '1970-01-01'])->exists();

        $conversation->participants()->updateExistingPivot($user->id, [
            'last_read_at'      => $readAt->format(StaffConversation::PRECISE_DATE_FORMAT),
            'last_delivered_at' => $readAt->format(StaffConversation::PRECISE_DATE_FORMAT),
            ...($mine?->left_at ? [] : ['archived_at' => null]),
        ]);

        StaffConversationRead::dispatch($conversation, $user, $readAt->toIso8601ZuluString('microsecond'), $hadUnread);
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->hasParticipant($request->user());
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        $this->handle($staffConversation, $request->user());

        return ['ok' => true];
    }
}
