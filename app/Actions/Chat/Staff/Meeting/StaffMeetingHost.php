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
                if ($host !== null) {
                    self::freeHost($call, (int) $host);
                }
            }
        });
    }

    /**
     * A host can never be muted or kept from sharing by an earlier host: whoever becomes host gets both back.
     */
    public static function freeHost(StaffCall $call, int $userId): void
    {
        $changed = DB::table('staff_call_participants')->where('staff_call_id', $call->id)->where('user_id', $userId)
            ->where(fn ($query) => $query->whereNotNull('mic_blocked_at')->orWhereNotNull('screen_share_blocked_at'))
            ->update(['mic_blocked_at' => null, 'screen_share_blocked_at' => null, 'updated_at' => now()]);
        if ($changed) {
            \App\Actions\Chat\Staff\Call\StaffCallRoom::allowSources($call, (string) $userId, \App\Actions\Chat\Staff\Call\StaffCallRoom::ALL_SOURCES);
        }
    }

    /**
     * What the host has taken from someone: their microphone and their screen share.
     *
     * @return array{mic: bool, screen: bool}
     */
    public static function blocksOf(StaffCall $call, User|StaffMeetingGuest $person): array
    {
        $row = $person instanceof StaffMeetingGuest
            ? $person->refresh()
            : DB::table('staff_call_participants')->where('staff_call_id', $call->id)->where('user_id', $person->id)->first(['mic_blocked_at', 'screen_share_blocked_at']);

        return ['mic' => $row?->mic_blocked_at !== null, 'screen' => $row?->screen_share_blocked_at !== null];
    }

    public static function setBlock(StaffCall $call, User|StaffMeetingGuest $person, string $column, bool $isBlocked): void
    {
        $value = $isBlocked ? now() : null;
        if ($person instanceof StaffMeetingGuest) {
            StaffMeetingGuest::whereKey($person->id)->update([$column => $value, 'updated_at' => now()]);

            return;
        }
        DB::table('staff_call_participants')->where('staff_call_id', $call->id)->where('user_id', $person->id)->update([$column => $value, 'updated_at' => now()]);
    }

    /**
     * @return list<string>
     */
    public static function sourcesOf(StaffCall $call, User|StaffMeetingGuest $person): array
    {
        $blocks = self::blocksOf($call, $person);

        return \App\Actions\Chat\Staff\Call\StaffCallRoom::sourcesFor($blocks['mic'], $blocks['screen']);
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
