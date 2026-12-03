<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-15h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Events;

use App\Actions\Chat\Staff\Activity\GetVerbaActivity;
use App\Models\Chat\StaffCallRecording;
use App\Models\SysAdmin\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class BroadcastCallSummariesUpdate implements ShouldBroadcastNow, ShouldRescue, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public int $userId, public int $unreadSummaries, public int $activityUnread)
    {
    }

    public static function dispatchFor(User $user): void
    {
        self::dispatch($user->id, StaffCallRecording::unreadCountFor($user), GetVerbaActivity::make()->unreadCount($user));
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('grp.personal.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'call-summaries-update';
    }

    /**
     * @return array{call_summaries_unread: int, activity_unread: int}
     */
    public function broadcastWith(): array
    {
        return ['call_summaries_unread' => $this->unreadSummaries, 'activity_unread' => $this->activityUnread];
    }
}
