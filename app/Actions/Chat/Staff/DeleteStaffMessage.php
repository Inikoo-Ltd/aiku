<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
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
 * HELP-5179: the author deletes their own message. As every delete in Verba it only hides it (INI-427): it goes away
 * for everyone at once and the row stays for the retention period.
 */
class DeleteStaffMessage
{
    use AsAction;

    public function handle(StaffMessage $message, User $user): void
    {
        if (!$message->isChangeableBy($user)) {
            throw ValidationException::withMessages(['message' => __('This message cannot be deleted')]);
        }

        $message->update(['pinned_at' => null, 'pinned_by_user_id' => null]);
        $message->delete();

        StaffMessageSent::dispatch($message, 'staff-message-deleted');
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffMessage')->isChangeableBy($request->user());
    }

    public function asController(StaffMessage $staffMessage, ActionRequest $request): \Illuminate\Http\Response
    {
        $this->handle($staffMessage, $request->user());

        return response()->noContent();
    }
}
