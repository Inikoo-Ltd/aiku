<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Events;

use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Someone joined, left or was invited to a V·Desk (INI-479), or it was opened or made private (INI-703): everyone in it, and the person who left, get the new member list and the
 * joined/left lines at once instead of on the next reload.
 */
class StaffConversationMembersChanged implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public StaffConversation $conversation, public User $user)
    {
    }

    public function broadcastOn(): array
    {
        return $this->conversation->participants()
            ->where(fn ($query) => $query->whereNull('staff_conversation_participants.left_at')->orWhere('users.id', $this->user->id))
            ->pluck('users.id')
            ->map(fn (int $userId) => new PrivateChannel('grp.personal.'.$userId))
            ->all();
    }

    public function broadcastAs(): string
    {
        return 'staff-conversation-members';
    }

    /**
     * @return array{conversation_ulid: string, is_open: bool, participants: mixed, member_events: list<array<string, mixed>>}
     */
    public function broadcastWith(): array
    {
        $conversation = $this->conversation->fresh('participants');
        $resource     = (new StaffConversationResource($conversation))->toArray(request());

        return [
            'conversation_ulid' => $conversation->ulid,
            'is_open'           => (bool) $conversation->is_open,
            'participants'      => $resource['participants'],
            'member_events'     => $resource['member_events'],
        ];
    }
}
