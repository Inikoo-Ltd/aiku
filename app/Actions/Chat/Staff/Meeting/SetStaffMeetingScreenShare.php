<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Meeting;

use App\Actions\Chat\Staff\Call\StaffCallRoom;
use App\Events\StaffCallUpdated;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffMeetingGuest;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class SetStaffMeetingScreenShare
{
    use AsAction;

    /**
     * The host stops someone's screen share and keeps them from sharing again, or lets them share again. The call server
     * changes what they may publish at once, and their app is told who did it.
     */
    public function handle(StaffCall $call, User $host, string $identity, bool $allowed): void
    {
        $person = StaffMeetingHost::personIn($call, $identity);
        abort_if($person === null || ($person instanceof User && $person->id === $host->id), 404);
        $sources = $allowed ? StaffCallRoom::ALL_SOURCES : StaffCallRoom::WITHOUT_SCREEN;
        if (!StaffCallRoom::allowSources($call, $identity, $sources) || (!$allowed && !StaffCallRoom::muteSources($call, $identity, ['screen_share', 'screen_share_audio']))) {
            throw $this->refused();
        }
        $blockedAt = $allowed ? null : now();
        if ($person instanceof StaffMeetingGuest) {
            $person->update(['screen_share_blocked_at' => $blockedAt]);
        } else {
            DB::table('staff_call_participants')->where('staff_call_id', $call->id)->where('user_id', $person->id)->update(['screen_share_blocked_at' => $blockedAt, 'updated_at' => now()]);
        }
        StaffCallRoom::tell($call, $identity, ['kind' => $allowed ? 'screen_share_allowed' : 'screen_share_stopped', 'by' => $host->chatName()]);
        StaffCallUpdated::dispatch($call->refresh()->unsetRelation('users'));
    }

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        return StaffMeetingHost::isHost($request->route('staffCall'), $request->user());
    }

    public function rules(): array
    {
        return ['identity' => ['required', 'string', 'max:64'], 'allowed' => ['required', 'boolean']];
    }

    /**
     * @return array{call: array<string, mixed>}
     */
    public function asController(StaffCall $staffCall, ActionRequest $request): array
    {
        $this->handle($staffCall, $request->user(), $request->validated('identity'), (bool) $request->validated('allowed'));

        return ['call' => $staffCall->refresh()->toBroadcast()];
    }

    private function refused(): ValidationException
    {
        return ValidationException::withMessages(['call' => __('That did not work. Try again.')]);
    }
}
