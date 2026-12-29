<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffConversationMembersChanged;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffConversationEvent;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Leaving a V·Desk (INI-479): the person keeps the messages up to then, as anyone who left does. An open one they can
 * join again; a private aiku one (INI-703) only when invited again. A V·Team remembers who left, so its sync does not put
 * them back; they join it again themselves.
 */
class LeaveStaffOpenChannel
{
    use AsAction;

    /**
     * Leaving also takes the chat out of the person's own list; messages sent after that do not bring it back.
     */
    public function handle(StaffConversation $conversation, User $user): void
    {
        $conversation->removeParticipants([$user->id]);
        StaffConversationEvent::record($conversation, 'left', $user);
        $conversation->participants()->updateExistingPivot($user->id, ['archived_at' => now(), ...($conversation->isTeam() ? ['stayed_out_at' => now()] : [])]);
        StaffConversationMembersChanged::dispatch($conversation, $user);
    }

    public function authorize(ActionRequest $request): bool
    {
        $conversation = $request->route('staffConversation');

        return $conversation->mayBeLeftBy($request->user()) && $conversation->isActiveParticipant($request->user());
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
