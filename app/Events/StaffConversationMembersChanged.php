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
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Someone joined, left, was invited or removed (INI-479, INI-761), or a V·Desk was opened, made private, had its invite rule or photo changed (INI-703, INI-761): everyone in it, and the person who left, get the new member list and the
 * joined/left lines at once instead of on the next reload.
 */
class StaffConversationMembersChanged implements ShouldBroadcastNow, ShouldRescue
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
     * @return array{conversation_ulid: string, is_open: bool, participants: mixed, member_events: list<array<string, mixed>>, creator_id: int|null, members_can_invite: bool|null, image: mixed}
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
            'creator_id'        => $resource['creator_id'],
            'members_can_invite' => $resource['members_can_invite'],
            'image'             => $resource['image'],
        ];
    }
}
