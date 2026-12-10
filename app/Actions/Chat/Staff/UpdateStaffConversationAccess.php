<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 11:30:00 Malaysia Time, Kuala Lumpur, Malaysia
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
 * A V·Desk is private unless a member opens it (INI-703): open, anyone in aiku can find and join it; private again, only
 * invited people get in and those already in stay. Same V·Desks and same people as inviting.
 */
class UpdateStaffConversationAccess
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $actor, bool $isOpen): StaffConversation
    {
        if ((bool) $conversation->is_open === $isOpen) {
            return $conversation;
        }
        $conversation->update(['is_open' => $isOpen]);
        StaffConversationEvent::record($conversation, $isOpen ? 'opened' : 'made_private', $actor);
        StaffConversationMembersChanged::dispatch($conversation, $actor);

        return $conversation;
    }

    public function authorize(ActionRequest $request): bool
    {
        return AddStaffConversationMembers::allows($request->route('staffConversation'), $request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['is_open' => ['required', 'boolean']];
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): StaffConversationResource
    {
        $conversation = $this->handle($staffConversation, $request->user(), $request->boolean('is_open'));
        $conversation->load('participants');

        return new StaffConversationResource($conversation);
    }
}
