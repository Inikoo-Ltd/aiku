<?php

/*
 * Author: Eka Yudianta <ekayudinatha@gmail.com>
 * Created: Fri, 18 Dec 2026 10:20:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffConversationMembersChanged;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffConversationEvent;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The creator of an aiku V·Desk chooses whether the other members may invite people and open it (INI-761). Those
 * already in stay either way.
 */
class UpdateStaffConversationSettings
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $creator, bool $membersCanInvite): StaffConversation
    {
        if ($conversation->members_can_invite === $membersCanInvite) {
            return $conversation;
        }
        $conversation->update(['members_can_invite' => $membersCanInvite]);
        StaffConversationEvent::record($conversation, $membersCanInvite ? 'members_invite' : 'creator_invites', $creator);
        StaffConversationMembersChanged::dispatch($conversation, $creator);

        return $conversation;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->isManagedBy($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['members_can_invite' => ['required', 'boolean']];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): StaffConversationResource
    {
        $conversation = $this->handle($staffConversation, $request->user(), $request->boolean('members_can_invite'));
        $conversation->load('participants');

        return new StaffConversationResource($conversation);
    }
}
