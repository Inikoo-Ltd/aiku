<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Members of a V·Team cannot leave it while they hold the job position, so they can mute it: no sound, pop-up or
 * unread count, mentions included. The messages are still there to read.
 */
class ToggleStaffConversationMute
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $user, bool $isMuted): bool
    {
        $conversation->participants()->updateExistingPivot($user->id, ['muted_at' => $isMuted ? now() : null]);
        \App\Actions\Chat\Staff\StaffUnreadNumber::forgetSlack($user->id);

        return $isMuted;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->isActiveParticipant($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['is_muted' => ['required', 'boolean']];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        return ['is_muted' => $this->handle($staffConversation, $request->user(), $request->boolean('is_muted'))];
    }
}
