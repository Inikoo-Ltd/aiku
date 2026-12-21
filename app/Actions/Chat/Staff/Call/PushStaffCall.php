<?php

/*
 * Author: YudhistiraA <dev@aw-advantage.com>
 * Created: Tue, 01 Dec 2026 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Chat\Staff\Call;

use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Models\Chat\StaffCall;
use App\Models\SysAdmin\User;
use App\Notifications\VerbaPushNotification;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Web push, and staff app push on Android, of a one to one call to the devices of the person called: it rings, then says it was missed, or takes the
 * ring off again once it was answered or declined somewhere else. Sent to those who get direct messages pushed.
 */
class PushStaffCall
{
    use AsAction;

    public const string RING = 'call';

    public const string MISSED = 'missed_call';

    public const string OVER = 'call_over';

    /** Someone started the meeting this person made the link of (verba-platforms.md, C14). */
    public const string MEETING_STARTED = 'meeting_started';

    public const int MISSED_TTL_SECONDS = 86400;

    private const int OVER_TTL_SECONDS = 60;

    public string $jobQueue = 'urgent';

    public int $jobTries = 1;

    public static function queue(StaffCall $call, string $kind): void
    {
        if ($call->staff_conversation_id) {
            self::dispatch($call->id, $kind)->afterCommit();
        }
    }

    public static function queueEnd(StaffCall $call): void
    {
        if ($call->answered_at === null) {
            self::queue($call, in_array($call->outcome, [StaffCall::OUTCOME_MISSED, StaffCall::OUTCOME_CANCELLED], true) ? self::MISSED : self::OVER);
        }
    }

    public function handle(int $callId, string $kind): void
    {
        $call = StaffCall::with(['conversation', 'startedBy'])->find($callId);
        if (!$call?->conversation || ($kind === self::RING && !$this->isRinging($call))) {
            return;
        }

        $ttl = match ($kind) {
            self::RING => max(1, StaffCall::RING_SECONDS - (int) $call->started_at->diffInSeconds(now())),
            self::OVER => self::OVER_TTL_SECONDS,
            default    => self::MISSED_TTL_SECONDS,
        };

        foreach ($this->recipients($call, $kind) as $user) {
            $payload = $this->payload($call, $user, $kind);
            rescue(fn () => SendUserPushNotification::run($user, $payload, ['TTL' => $ttl, 'urgency' => 'high']));
            rescue(fn () => $user->notify(new VerbaPushNotification($payload['title'], $payload['body'], $payload['tag'], [
                'type'         => 'verba_call',
                'kind'         => $kind,
                'call_id'      => $call->id,
                'call'         => $call->ulid,
                'conversation' => $call->conversation->ulid,
                'is_video'     => $call->kind === StaffCall::KIND_VIDEO ? '1' : '0',
                'caller_id'    => $call->started_by_user_id,
            ], isCall: true, ttlSeconds: $ttl)));
        }
    }

    public function isRinging(StaffCall $call): bool
    {
        return $call->ended_at === null && $call->answered_at === null && $call->started_at->diffInSeconds(now()) < StaffCall::RING_SECONDS;
    }

    /**
     * Taking a ring off the screen never waits for do not disturb to end: it makes no sound and leaves nothing behind.
     *
     * @return Collection<int, User>
     */
    public function recipients(StaffCall $call, string $kind): Collection
    {
        return $call->conversation->activeParticipants()
            ->where('users.status', true)
            ->where('users.id', '!=', $call->started_by_user_id)
            ->where(fn ($query) => $query->whereHas('pushSubscriptions')->orWhereHas('fcmTokens'))
            ->get()
            ->filter(fn (User $user) => StaffCall::userMayCallIn($call->conversation, $user)
                && PushStaffMessage::choicesOf($user)[PushStaffMessage::DIRECT]
                && ($kind === self::OVER || !$user->isFocusing()))
            ->values();
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string, kind: string, skip_in_front: bool}
     */
    public function payload(StaffCall $call, User $user, string $kind): array
    {
        $locale = $user->language?->code ?: 'en';
        $caller = \App\Actions\Chat\Staff\SetStaffNickname::nameFor($user, $call->started_by_user_id, $call->startedBy->chatName());

        return [
            'title'         => $kind === self::RING ? __(':name is calling you', ['name' => $caller], $locale) : $caller,
            'body'          => match (true) {
                $kind === self::MISSED                => __('Missed call', [], $locale),
                $kind === self::OVER                  => $call->answered_at ? __('Call answered', [], $locale) : __('Call declined', [], $locale),
                $call->kind === StaffCall::KIND_VIDEO => __('Video call, tap to answer', [], $locale),
                default                               => __('Tap to answer', [], $locale),
            },
            'url'           => route('grp.chat.staff.show', $call->conversation->ulid),
            'tag'           => 'staff-call-'.$call->ulid,
            'kind'          => $kind,
            'skip_in_front' => $kind !== self::OVER,
        ];
    }
}
