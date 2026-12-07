<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffMessageSent;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Pins in Verba (INI-479), as in Slack: anyone who may write in the conversation pins or unpins any message there, and
 * everyone in it sees the change at once. Calls and deleted messages are never pinned.
 */
class ToggleStaffMessagePin
{
    use AsAction;

    /**
     * @return array{message_id: int, is_pinned: bool, pinned_count: int}
     */
    public function handle(StaffMessage $message, User $user, bool $pinned): array
    {
        if (!$message->conversation->canBeWrittenToBy($user) || $message->staff_call_id || $message->trashed()) {
            throw ValidationException::withMessages(['pinned' => __('This message cannot be pinned here')]);
        }
        $message->update($pinned ? ['pinned_at' => $message->pinned_at ?? now(), 'pinned_by_user_id' => $message->pinned_by_user_id ?? $user->id] : ['pinned_at' => null, 'pinned_by_user_id' => null]);
        StaffMessageSent::dispatch($message->refresh(), 'staff-message-updated');

        return [
            'message_id'   => $message->id,
            'is_pinned'    => $message->pinned_at !== null,
            'pinned_count' => $message->conversation->messages()->whereNotNull('pinned_at')->count(),
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffMessage')->isReadableBy($request->user());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['pinned' => ['required', 'boolean']];
    }

    /**
     * @return array{message_id: int, is_pinned: bool, pinned_count: int}
     */
    public function asController(StaffMessage $staffMessage, ActionRequest $request): array
    {
        return $this->handle($staffMessage, $request->user(), (bool) $request->validated('pinned'));
    }
}
