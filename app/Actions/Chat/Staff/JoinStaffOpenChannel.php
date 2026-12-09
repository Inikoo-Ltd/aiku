<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 17:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Http\Resources\Chat\StaffConversationResource;
use App\Events\StaffConversationMembersChanged;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffConversationEvent;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class JoinStaffOpenChannel
{
    use AsAction;

    public function handle(StaffConversation $conversation, User $user): StaffConversation
    {
        $conversation->addParticipants([$user->id]);
        $conversation->participants()->updateExistingPivot($user->id, [
            'last_read_at' => now()->format(StaffConversation::PRECISE_DATE_FORMAT),
            'created_at'   => now()->format(StaffConversation::PRECISE_DATE_FORMAT),
        ]);
        StaffConversationEvent::record($conversation, 'joined', $user);
        StaffConversationMembersChanged::dispatch($conversation, $user);

        return $conversation;
    }

    public function authorize(ActionRequest $request): bool
    {
        $user = $request->user();

        return StaffConversation::mayJoinOpenChannels($user)
            && StaffConversation::openChannelsJoinableBy($user)->whereKey($request->route('staffConversation')->id)->exists();
    }

    public function asController(StaffConversation $staffConversation, ActionRequest $request): StaffConversationResource
    {
        $conversation = $this->handle($staffConversation, $request->user());
        $conversation->load('participants');

        return new StaffConversationResource($conversation);
    }
}
