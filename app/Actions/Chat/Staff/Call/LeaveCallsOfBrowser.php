<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call;

use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Logging out leaves the calls this browser is in, also one that runs in another tab. A call on another device goes on.
 */
class LeaveCallsOfBrowser
{
    use AsObject;

    public function handle(User $user, string $sessionId): void
    {
        StaffCall::whereNull('ended_at')
            ->whereHas('presentUsers', fn ($query) => $query->where('users.id', $user->id)->where('staff_call_participants.browser_session', StaffHelpGrant::sessionHash($sessionId)))
            ->get()
            ->each(function (StaffCall $call) use ($user): void {
                LeaveStaffCall::run($call, $user);
                RemoveFromLiveKitRoom::dispatch($call, $user->id);
            });
    }
}
