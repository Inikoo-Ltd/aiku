<?php

/*
 * Author Louis Perez
 * Created on 29-12-2026-14h-00m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
 */

namespace App\Events;

use App\Models\Chat\SlackMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells the open apps of these people that a public V·Desk holds something for them alone, a mention or a reply in their
 * thread, so they ask for their numbers again (verba-platforms.md L28). Sent whatever they chose to be notified of.
 */
class SlackDeskCountsChanged implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    private const int CHANNELS_PER_EVENT = 100;

    /**
     * @param list<int> $userIds
     */
    public function __construct(public array $userIds, public int $channelId, public string $ts)
    {
    }

    /**
     * @param list<int> $userIds
     */
    public static function tell(SlackMessage $message, array $userIds): void
    {
        foreach (array_chunk(array_values(array_unique($userIds)), self::CHANNELS_PER_EVENT) as $some) {
            self::dispatch($some, (int) $message->slack_channel_id, (string) $message->ts);
        }
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (int $userId) => new PrivateChannel('grp.personal.'.$userId), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'slack-desk-counts';
    }

    /**
     * @return array{channel_id: int, ts: string}
     */
    public function broadcastWith(): array
    {
        return ['channel_id' => $this->channelId, 'ts' => $this->ts];
    }
}
