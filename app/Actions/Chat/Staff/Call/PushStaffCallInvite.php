<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-20h-20m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call;

use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffCallInvite;
use App\Models\SysAdmin\User;
use App\Notifications\VerbaPushNotification;
use Lorisleiva\Actions\Concerns\AsAction;

class PushStaffCallInvite
{
    use AsAction;

    public string $jobQueue = 'default';

    /**
     * Takes the ring off the devices of the people still being called into the call: the one who joined it elsewhere, or
     * everyone once it ended.
     */
    public static function stopRinging(StaffCall $call, ?User $joined = null): void
    {
        $userIds = $call->invites()->get()
            ->filter(fn (StaffCallInvite $invite) => $invite->isRinging() && (!$joined || $invite->user_id === $joined->id))
            ->pluck('user_id')->all();
        if ($userIds !== []) {
            self::dispatch($call->id, $userIds, PushStaffCall::OVER)->afterCommit();
        }
    }

    /**
     * The push side of being rung into a meeting, to browsers and to the Verba apps: the same ring and missed call a direct call sends, opening the meeting.
     *
     * @param array<int, int> $userIds
     */
    public function handle(int $callId, array $userIds, string $kind): void
    {
        $call = StaffCall::with(['meeting', 'startedBy'])->find($callId);
        if (!$call?->meeting || ($kind === PushStaffCall::RING && $call->ended_at !== null)) {
            return;
        }

        $users = User::whereIn('id', $userIds)->where('status', true)->where(fn ($query) => $query->whereHas('pushSubscriptions')->orWhereHas('fcmTokens'))->get()
            ->filter(fn (User $user) => PushStaffMessage::choicesOf($user)[PushStaffMessage::DIRECT] && ($kind === PushStaffCall::OVER || !$user->isFocusing()));

        foreach ($users as $user) {
            $invite = $call->invites()->with('invitedBy')->where('user_id', $user->id)->first();
            $locale = $user->language?->code ?: 'en';
            $by     = $invite?->invitedBy ?? $call->startedBy;
            $caller = \App\Actions\Chat\Staff\SetStaffNickname::nameFor($user, $by->id, $by->chatName());
            $title  = $call->meeting->title;

            $payload = [
                'title'         => $kind === PushStaffCall::RING
                    ? ($title ? __(':name is calling you into :meeting', ['name' => $caller, 'meeting' => $title], $locale) : __(':name is calling you into a meeting', ['name' => $caller], $locale))
                    : $caller,
                'body'          => match ($kind) {
                    PushStaffCall::RING => __('Tap to join', [], $locale),
                    PushStaffCall::OVER => $invite?->declined_at ? __('Call declined', [], $locale) : ($call->ended_at ? __('Call ended', [], $locale) : __('Call answered', [], $locale)),
                    default             => __('Missed call', [], $locale),
                },
                'url'           => $call->meeting->url(),
                'tag'           => 'staff-call-'.$call->ulid,
                'kind'          => $kind,
                'skip_in_front' => $kind !== PushStaffCall::OVER,
            ];
            $ttl = match ($kind) {
                PushStaffCall::RING => StaffCall::RING_SECONDS,
                PushStaffCall::OVER => 60,
                default             => PushStaffCall::MISSED_TTL_SECONDS,
            };
            rescue(fn () => SendUserPushNotification::run($user, $payload, ['TTL' => $ttl, 'urgency' => 'high']));
            rescue(fn () => $user->notify(self::toApp($call, $payload, $kind, $ttl)));
        }
    }

    /**
     * @param array{title: string, body: string, tag: string} $payload
     */
    public static function toApp(StaffCall $call, array $payload, string $kind, int $ttlSeconds): VerbaPushNotification
    {
        return new VerbaPushNotification($payload['title'], $payload['body'], $payload['tag'], [
            'type'         => 'verba_call',
            'kind'         => $kind,
            'call_id'      => $call->id,
            'call'         => $call->ulid,
            'conversation' => $call->conversation?->ulid,
            'is_video'     => $call->kind === StaffCall::KIND_VIDEO ? '1' : '0',
            'is_meeting'   => '1',
            'meeting_code' => $call->meeting?->code,
            'caller_id'    => $call->started_by_user_id,
        ], isCall: true, ttlSeconds: $ttlSeconds);
    }
}
