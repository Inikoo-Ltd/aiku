<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells one person's open apps that a Slack message is for them, with the words of the push and never the message itself:
 * the push stays away while aiku is in front, and a private channel's live message does not say who it mentions.
 */
class BroadcastSlackNotice implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;
    use InteractsWithSockets;

    /**
     * @param array{title: string, body: string, url: string, tag: string} $words
     * @param string|null $conversationUlid the person's Verba chat of a V·Desk connected to Slack
     * @param string|null $threadTs the thread of a reply, which is on screen only while that thread is open
     * @param bool $isReply an answer in the person's thread that does not mention them
     */
    public function __construct(public int $userId, public int $channelId, public string $ts, public string $kind, public bool $isDirect, public bool $isPrivate, public array $words, public ?string $conversationUlid = null, public ?string $threadTs = null, public bool $isReply = false)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('grp.personal.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'slack-notice';
    }

    /**
     * @return array{channel_id: int, conversation_ulid: string|null, ts: string, kind: string, is_direct: bool, is_private: bool, in_thread: bool, thread_ts: string|null, is_reply: bool, title: string, body: string, url: string, tag: string}
     */
    public function broadcastWith(): array
    {
        return [
            'channel_id' => $this->channelId,
            'conversation_ulid' => $this->conversationUlid,
            'ts'         => $this->ts,
            'kind'       => $this->kind,
            'is_direct'  => $this->isDirect,
            'is_private' => $this->isPrivate,
            'in_thread'  => $this->threadTs !== null,
            'thread_ts'  => $this->threadTs,
            'is_reply'   => $this->isReply,
            'title'      => $this->words['title'],
            'body'       => $this->words['body'],
            'url'        => $this->words['url'],
            'tag'        => $this->words['tag'],
        ];
    }
}
