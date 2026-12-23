<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-19h-20m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class BroadcastSlackChannelRead implements ShouldBroadcastNow, ShouldRescue, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    /**
     * @param array<int, int>|null $channelIds null when every channel was read at once
     */
    public function __construct(public int $userId, public ?array $channelIds, public ?string $ts = null, public bool $isArchived = false)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('grp.personal.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'slack-channel-read';
    }

    /**
     * @return array{channel_ids: array<int, int>|null, ts: string|null, is_archived: bool}
     */
    public function broadcastWith(): array
    {
        return ['channel_ids' => $this->channelIds, 'ts' => $this->ts, 'is_archived' => $this->isArchived];
    }
}
