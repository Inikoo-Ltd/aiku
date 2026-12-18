<?php

/*
 * Author: Eka Yudianta <ekayudinatha@gmail.com>
 * Created: Fri, 18 Dec 2026 10:10:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffConversationMembersChanged;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffConversationEvent;
use App\Models\SysAdmin\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The creator of an aiku V·Desk takes someone off it (INI-761). They keep the messages up to then, as anyone who left
 * does, and get back in only when invited again.
 */
class RemoveStaffConversationMember
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $remover, User $member): StaffConversation
    {
        if ($member->id === $remover->id || $conversation->isCreatedBy($member)) {
            throw ValidationException::withMessages(['user' => __('The creator of a V·Desk cannot be removed from it.')]);
        }
        if (!$conversation->isActiveParticipant($member)) {
            throw ValidationException::withMessages(['user' => __(':name is not in this V·Desk.', ['name' => $member->chatName()])]);
        }

        $conversation->removeParticipants([$member->id]);
        StaffConversationEvent::record($conversation, 'kicked', $remover, $member);
        StaffConversationMembersChanged::dispatch($conversation, $member);

        return $conversation;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->isManagedBy($request->user());
    }

    public function asController(StaffConversation $staffConversation, User $user, ActionRequest $request): StaffConversationResource
    {
        $conversation = $this->handle($staffConversation, $request->user(), $user);
        $conversation->load('participants');

        return new StaffConversationResource($conversation);
    }
}
