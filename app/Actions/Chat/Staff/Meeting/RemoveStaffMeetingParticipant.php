<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Meeting;

use App\Actions\Chat\Staff\Call\RemoveFromLiveKitRoom;
use App\Actions\Chat\Staff\Call\StaffCallRoom;
use App\Events\StaffCallUpdated;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffMeetingGuest;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class RemoveStaffMeetingParticipant
{
    use AsAction;

    /**
     * The host takes someone out of the meeting. A colleague cannot join this call again; a guest is removed as when
     * turned away, so they cannot knock on this call again either.
     */
    public function handle(StaffCall $call, User $host, string $identity): void
    {
        $person = StaffMeetingHost::personIn($call, $identity);
        abort_if($person === null || ($person instanceof User && $person->id === $host->id), 404);
        StaffCallRoom::tell($call, $identity, ['kind' => 'removed', 'by' => $host->chatName()]);
        if ($person instanceof StaffMeetingGuest) {
            DecideStaffMeetingGuest::make()->handle($call, $person, $host, 'remove');

            return;
        }
        $now = now();
        DB::table('staff_call_participants')->where('staff_call_id', $call->id)->where('user_id', $person->id)
            ->update(['removed_at' => $now, 'left_at' => $now, 'updated_at' => $now]);
        RemoveFromLiveKitRoom::dispatch($call, $identity);
        $call->refresh()->unsetRelation('users');
        StaffMeetingHost::settle($call);
        StaffCallUpdated::dispatch($call);
    }

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        return StaffMeetingHost::isHost($request->route('staffCall'), $request->user());
    }

    public function rules(): array
    {
        return ['identity' => ['required', 'string', 'max:64']];
    }

    /**
     * @return array{call: array<string, mixed>}
     */
    public function asController(StaffCall $staffCall, ActionRequest $request): array
    {
        $this->handle($staffCall, $request->user(), $request->validated('identity'));

        return ['call' => $staffCall->refresh()->toBroadcast()];
    }
}
