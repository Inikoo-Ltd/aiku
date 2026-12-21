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
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

class PushStaffCallInvite
{
    use AsAction;

    public string $jobQueue = 'default';

    /**
     * The phone side of being rung into a meeting: the same ring and missed call a direct call sends, opening the meeting.
     *
     * @param array<int, int> $userIds
     */
    public function handle(int $callId, array $userIds, string $kind): void
    {
        $call = StaffCall::with(['meeting', 'startedBy'])->find($callId);
        if (!$call?->meeting || ($kind === PushStaffCall::RING && $call->ended_at !== null)) {
            return;
        }

        $users = User::whereIn('id', $userIds)->where('status', true)->whereHas('pushSubscriptions')->get()
            ->filter(fn (User $user) => PushStaffMessage::choicesOf($user)[PushStaffMessage::DIRECT] && ($kind === PushStaffCall::OVER || !$user->isFocusing()));

        foreach ($users as $user) {
            $invite = $call->invites()->with('invitedBy')->where('user_id', $user->id)->first();
            $locale = $user->language?->code ?: 'en';
            $by     = $invite?->invitedBy ?? $call->startedBy;
            $caller = \App\Actions\Chat\Staff\SetStaffNickname::nameFor($user, $by->id, $by->chatName());
            $title  = $call->meeting->title;

            rescue(fn () => SendUserPushNotification::run($user, [
                'title'         => $kind === PushStaffCall::RING
                    ? ($title ? __(':name is calling you into :meeting', ['name' => $caller, 'meeting' => $title], $locale) : __(':name is calling you into a meeting', ['name' => $caller], $locale))
                    : $caller,
                'body'          => match ($kind) {
                    PushStaffCall::RING => __('Tap to join', [], $locale),
                    PushStaffCall::OVER => __('Call declined', [], $locale),
                    default             => __('Missed call', [], $locale),
                },
                'url'           => $call->meeting->url(),
                'tag'           => 'staff-call-'.$call->ulid,
                'kind'          => $kind,
                'skip_in_front' => $kind !== PushStaffCall::OVER,
            ], ['TTL' => match ($kind) {
                PushStaffCall::RING => StaffCall::RING_SECONDS,
                PushStaffCall::OVER => 60,
                default             => PushStaffCall::MISSED_TTL_SECONDS,
            }, 'urgency' => 'high']));
        }
    }
}
