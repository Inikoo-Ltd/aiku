<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Meeting;

use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffMeetingGuest;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;

/**
 * A meeting has one host, the only person who may mute others, remove them, lock the meeting and stop someone's screen
 * share. The person who made the meeting is host whenever they are in it; otherwise the host stays who it was, and when
 * the host leaves it passes to whoever has been in the call longest. Ordinary calls have no host.
 */
class StaffMeetingHost
{
    public static function isHost(StaffCall $call, User $user): bool
    {
        self::settle($call);

        return $call->staff_meeting_id !== null && $call->ended_at === null && $call->host_user_id === $user->id
            && $call->presentUsers()->where('users.id', $user->id)->exists();
    }

    public static function settle(StaffCall $call, ?User $joined = null): void
    {
        if ($call->staff_meeting_id === null || $call->ended_at !== null) {
            return;
        }
        DB::transaction(function () use ($call, $joined) {
            $locked = StaffCall::whereKey($call->id)->lockForUpdate()->first(['id', 'host_user_id']);
            if (!$locked) {
                return;
            }
            $call->host_user_id = $locked->host_user_id;
            $present = $call->presentUsers()->orderByPivot('joined_at')->pluck('users.id');
            $maker   = $call->meeting?->created_by_user_id;
            $host    = match (true) {
                $joined !== null && $joined->id === $maker                       => $joined->id,
                $call->host_user_id !== null && $present->contains($call->host_user_id) => $call->host_user_id,
                $maker !== null && $present->contains($maker)                    => $maker,
                default                                                          => $present->first(),
            };
            if ($host !== $call->host_user_id) {
                DB::table('staff_calls')->where('id', $call->id)->update(['host_user_id' => $host]);
                $call->host_user_id = $host;
            }
        });
    }

    /**
     * The person behind an identity in the room: a colleague in the call, or a guest let in.
     */
    public static function personIn(StaffCall $call, string $identity): User|StaffMeetingGuest|null
    {
        if (ctype_digit($identity)) {
            return $call->presentUsers()->where('users.id', (int) $identity)->first();
        }
        if (str_starts_with($identity, StaffMeetingGuest::IDENTITY_PREFIX)) {
            return $call->guests()->where('status', StaffMeetingGuest::STATUS_ADMITTED)
                ->where('ulid', substr($identity, strlen(StaffMeetingGuest::IDENTITY_PREFIX)))->first();
        }

        return null;
    }
}
