<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Meeting;

use App\Actions\Chat\Staff\Call\PushStaffCall;
use App\Actions\Chat\Staff\Call\PushStaffCallInvite;
use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\SetStaffNickname;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Models\Chat\StaffCall;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells whoever made a meeting link that someone else opened it and is waiting in the call (verba-platforms.md, C14).
 */
class PushStaffMeetingStarted
{
    use AsAction;

    private const int TTL_SECONDS = 600;

    public string $jobQueue = 'default';

    public int $jobTries = 1;

    public function handle(int $callId): void
    {
        $call  = StaffCall::with(['meeting', 'startedBy'])->find($callId);
        $owner = $call?->meeting ? User::find($call->meeting->created_by_user_id) : null;
        if (!$owner?->status || $call->ended_at || $owner->id === $call->started_by_user_id || $owner->isFocusing()
            || !PushStaffMessage::choicesOf($owner)[PushStaffMessage::DIRECT]
            || $call->presentUsers()->where('users.id', $owner->id)->exists()) {
            return;
        }

        $locale  = $owner->language?->code ?: 'en';
        $payload = [
            'title'         => __(':name started your meeting', ['name' => SetStaffNickname::nameFor($owner, $call->started_by_user_id, $call->startedBy->chatName())], $locale),
            'body'          => $call->meeting->title ?: __('Tap to join', [], $locale),
            'url'           => $call->meeting->url(),
            'tag'           => 'staff-meeting-'.$call->ulid,
            'kind'          => PushStaffCall::MEETING_STARTED,
            'skip_in_front' => true,
        ];
        rescue(fn () => SendUserPushNotification::run($owner, $payload, ['TTL' => self::TTL_SECONDS, 'urgency' => 'high']));
        rescue(fn () => $owner->notify(PushStaffCallInvite::toApp($call, $payload, PushStaffCall::MEETING_STARTED, self::TTL_SECONDS)));
    }
}
