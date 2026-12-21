<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-20h-15m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call;

use App\Events\StaffCallUpdated;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffCallInvite;
use Lorisleiva\Actions\Concerns\AsAction;

class ExpireStaffCallInvites
{
    use AsAction;

    public string $jobQueue = 'default';

    /**
     * Invites that rang out without the person joining become missed calls: the rings stop and their phones say so.
     */
    public function handle(int $callId): void
    {
        $call = StaffCall::find($callId);
        if (!$call) {
            return;
        }

        $present = $call->users()->wherePivotNull('left_at')->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $expired = StaffCallInvite::where('staff_call_id', $call->id)
            ->whereNull('declined_at')
            ->whereNull('missed_at')
            ->where('rung_at', '<=', now()->subSeconds(StaffCall::RING_SECONDS))
            ->get()
            ->reject(fn (StaffCallInvite $invite) => in_array($invite->user_id, $present, true));

        if ($expired->isEmpty()) {
            return;
        }

        StaffCallInvite::whereIn('id', $expired->pluck('id'))->update(['missed_at' => now(), 'updated_at' => now()]);
        StaffCallUpdated::dispatch($call);
        PushStaffCallInvite::dispatch($call->id, $expired->pluck('user_id')->all(), PushStaffCall::MISSED);
    }
}
