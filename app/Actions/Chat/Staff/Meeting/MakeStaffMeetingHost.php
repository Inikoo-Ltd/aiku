<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Meeting;

use App\Events\StaffCallUpdated;
use App\Models\Chat\StaffCall;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MakeStaffMeetingHost
{
    use AsAction;

    /**
     * The host hands the role to a colleague in the meeting. Guests cannot be host.
     */
    public function handle(StaffCall $call, int $userId): void
    {
        abort_unless($call->presentUsers()->where('users.id', $userId)->exists(), 404);
        DB::table('staff_calls')->where('id', $call->id)->update(['host_user_id' => $userId]);
        StaffMeetingHost::freeHost($call, $userId);
        StaffCallUpdated::dispatch($call->refresh());
    }

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        return StaffMeetingHost::isHost($request->route('staffCall'), $request->user());
    }

    public function rules(): array
    {
        return ['user_id' => ['required', 'integer']];
    }

    /**
     * @return array{call: array<string, mixed>}
     */
    public function asController(StaffCall $staffCall, ActionRequest $request): array
    {
        $this->handle($staffCall, (int) $request->validated('user_id'));

        return ['call' => $staffCall->refresh()->toBroadcast()];
    }
}
