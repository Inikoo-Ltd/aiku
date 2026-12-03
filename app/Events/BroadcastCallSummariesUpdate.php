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

    /**
     * @param array{call_ulid: string, title: string, failed: bool}|null $newSummary
     */
    public function __construct(public int $userId, public int $unreadSummaries, public int $activityUnread, public ?array $newSummary = null)
    {
    }

    public static function dispatchFor(User $user, ?StaffCallRecording $ready = null): void
    {
        self::dispatch($user->id, StaffCallRecording::unreadCountFor($user), GetVerbaActivity::make()->unreadCount($user), $ready ? self::describe($ready, $user) : null);
    }

    /**
     * @return array{call_ulid: string, title: string, failed: bool}
     */
    private static function describe(StaffCallRecording $recording, User $user): array
    {
        $call  = $recording->call;
        $other = $call->conversation?->type === 'dm' ? $call->conversation->participants()->where('users.id', '!=', $user->id)->first() : null;

        return [
            'call_ulid' => $call->ulid,
            'title'     => $other?->chatName() ?? $call->conversation?->name ?? $call->meeting?->title ?? __('Meeting'),
            'failed'    => $recording->status === StaffCallRecording::STATUS_FAILED,
        ];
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
     * @return array{call_summaries_unread: int, activity_unread: int, new_summary: array{call_ulid: string, title: string, failed: bool}|null}
     */
    public function broadcastWith(): array
    {
        return ['call_summaries_unread' => $this->unreadSummaries, 'activity_unread' => $this->activityUnread, 'new_summary' => $this->newSummary];
    }
}
