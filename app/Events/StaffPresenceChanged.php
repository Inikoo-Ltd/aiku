<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Events;

use App\Actions\Chat\Staff\Presence\StaffPresence;
use App\Models\SysAdmin\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Told only to the person themselves, so their other tabs and devices go quiet or stop being quiet at once.
 */
class StaffPresenceChanged implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(public User $user)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('grp.personal.'.$this->user->id)];
    }

    public function broadcastAs(): string
    {
        return 'my-presence';
    }

    public function broadcastWith(): array
    {
        return StaffPresence::mine($this->user);
    }
}
