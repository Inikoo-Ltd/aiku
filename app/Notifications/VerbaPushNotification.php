<?php

/*
 * Author Louis Perez
 * Created on 04-12-2026-10h-20m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Notifications;

use App\Actions\Chat\Staff\Call\PushStaffCall;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Notifications\Notification;

/**
 * A Verba message or call pushed to the staff apps on Android and iPhone, next to the web push of the same event. Like the web
 * push it says who wrote or who calls, never what (INI-472). Android gets data only, so the app always decides: it draws
 * the ring itself and can take it off again, and it drops message pushes on a phone where Verba notifications are off.
 */
class VerbaPushNotification extends Notification
{
    public const string MESSAGE_CHANNEL = 'verba';

    public const string CALL_CHANNEL = 'verba_calls';

    /**
     * @param array<string, scalar|null> $data
     */
    public function __construct(
        public string $title,
        public string $body,
        public string $tag,
        public array $data,
        public bool $isCall = false,
        public ?int $ttlSeconds = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return [FcmChannel::class];
    }

    /**
     * @return array<string, mixed>
     */
    public function toFcm(object $notifiable): array
    {
        $data = array_map(fn (mixed $value) => (string) $value, array_filter(
            ['title' => $this->title, 'body' => $this->body, 'tag' => $this->tag, ...$this->data],
            fn (mixed $value) => $value !== null
        ));

        $android = ['priority' => 'high'];
        if ($this->ttlSeconds !== null) {
            $android['ttl'] = $this->ttlSeconds.'s';
        }

        $message = ['data' => $data + ['channel' => $this->isCall ? self::CALL_CHANNEL : self::MESSAGE_CHANNEL], 'android' => $android];
        $apns    = $this->toApns();

        return $apns ? $message + ['apns' => $apns] : $message;
    }

    /**
     * An iPhone draws a push by itself while Verba is closed, so it gets the words here; Android reads only the data.
     * Taking a ring off the screen has nothing to show there.
     *
     * @return array{headers: array<string, string>, payload: array<string, mixed>}|null
     */
    private function toApns(): ?array
    {
        if ($this->isCall && ($this->data['kind'] ?? null) === PushStaffCall::OVER) {
            return null;
        }

        return [
            'headers' => array_filter([
                'apns-priority'    => '10',
                'apns-push-type'   => 'alert',
                'apns-collapse-id' => substr($this->tag, 0, 64),
                'apns-expiration'  => $this->ttlSeconds !== null ? (string) (now()->timestamp + $this->ttlSeconds) : null,
            ]),
            'payload' => ['aps' => array_filter([
                'alert'     => ['title' => $this->title, 'body' => $this->body],
                'sound'     => 'default',
                'badge'     => isset($this->data['unread']) ? (int) $this->data['unread'] : null,
                'thread-id' => $this->tag,
            ], fn (mixed $value) => $value !== null)],
        ];
    }
}
