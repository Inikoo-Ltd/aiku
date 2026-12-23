<?php

/*
 * Author: Louis Perez <https://github.com/louis-perez>
 * Created: Fri, 11 Dec 2026 14:00:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Inikoo LTD
 */

namespace App\Events;

use App\Actions\UI\Profile\UpdateProfile;
use App\Models\SysAdmin\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Arr;

/**
 * Told only to the person themselves when their starred chats, muted V·Desks or chat categories change, so Verba on the web and on
 * their other devices rearrange their lists at once.
 */
class StaffChatCategoriesChanged implements ShouldBroadcastNow, ShouldRescue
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
        return 'my-chat-lists';
    }

    /**
     * @return array{starred: list<string>, muted: list<int>, categories: list<array{id: string, section: string, name: string, items: list<string>}>}
     */
    public function broadcastWith(): array
    {
        return [
            'starred'    => array_values((array) (Arr::get($this->user->settings, 'desk_starred') ?? [])),
            'muted'      => \App\Actions\Chat\Staff\StaffUnreadNumber::mutedChannelIds($this->user),
            'categories' => UpdateProfile::chatCategoriesOf($this->user),
        ];
    }
}
