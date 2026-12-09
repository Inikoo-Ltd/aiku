<?php

/*
 * Author Louis Perez
 * Created on 08-12-2026-17h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Events;

use App\Models\SysAdmin\Group;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Told to everyone active in the group, so every open Verba Desktop checks for an update at once instead of at its
 * next check, and one older than the new oldest version allowed is made to update straight away.
 */
class VerbaDesktopMinimumVersionChanged implements ShouldBroadcast, ShouldRescue
{
    use Dispatchable;

    public function __construct(public Group $group, public string $version)
    {
    }

    public function broadcastOn(): array
    {
        return $this->group->users()->where('status', true)->pluck('id')
            ->map(fn (int $userId) => new PrivateChannel('grp.personal.'.$userId))
            ->all();
    }

    public function broadcastAs(): string
    {
        return 'verba-desktop-minimum-version';
    }

    public function broadcastWith(): array
    {
        return ['minimum_version' => $this->version];
    }
}
