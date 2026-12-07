<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffConversationMembersChanged;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Leaving an open V·Desk (INI-479): the person keeps the messages up to then, as anyone who left does, and can join
 * again from the V·Desks tab. Invite-only V·Desks, V·Teams and task chats are left by other means, never here.
 */
class LeaveStaffOpenChannel
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $user): void
    {
        $conversation->removeParticipants([$user->id]);
        StaffConversationMembersChanged::dispatch($conversation, $user);
    }

    public function authorize(ActionRequest $request): bool
    {
        $conversation = $request->route('staffConversation');

        return $conversation->is_open && $conversation->isVerbration() && !$conversation->isTeam() && $conversation->isActiveParticipant($request->user());
    }

    /**
     * @return array{ok: true}
     */
    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        $this->handle($staffConversation, $request->user());

        return ['ok' => true];
    }
}
