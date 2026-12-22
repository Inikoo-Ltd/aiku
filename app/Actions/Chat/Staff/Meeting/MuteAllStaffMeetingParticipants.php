<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-12h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Meeting;

use App\Events\StaffCallUpdated;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffMeetingGuest;
use App\Models\SysAdmin\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MuteAllStaffMeetingParticipants
{
    use AsAction;

    /**
     * The host mutes everyone else in the meeting at once, or lets them all speak again. Each mute holds as a single one
     * does; someone who joins later is not muted.
     */
    public function handle(StaffCall $call, User $host, bool $muted = true): void
    {
        $mute    = MuteStaffMeetingParticipant::make();
        $missed  = 0;
        $people  = $call->presentUsers()->where('users.id', '!=', $host->id)->get();
        $guests  = $call->guests()->where('status', StaffMeetingGuest::STATUS_ADMITTED)->get();
        foreach ([...$people->map(fn (User $person) => [$person, (string) $person->id]), ...$guests->map(fn (StaffMeetingGuest $guest) => [$guest, $guest->identity()])] as [$person, $identity]) {
            if (StaffMeetingHost::blocksOf($call, $person)['mic'] === $muted) {
                continue;
            }
            $missed += $mute->apply($call, $host, $person, $identity, $muted) ? 0 : 1;
        }
        StaffCallUpdated::dispatch($call->refresh()->unsetRelation('users'));
        if ($missed > 0) {
            throw ValidationException::withMessages(['call' => __('Some people could not be muted. Try again.')]);
        }
    }

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        return StaffMeetingHost::isHost($request->route('staffCall'), $request->user());
    }

    public function rules(): array
    {
        return ['muted' => ['sometimes', 'boolean']];
    }

    /**
     * @return array{call: array<string, mixed>}
     */
    public function asController(StaffCall $staffCall, ActionRequest $request): array
    {
        $this->handle($staffCall, $request->user(), (bool) $request->validated('muted', true));

        return ['call' => $staffCall->refresh()->toBroadcast()];
    }
}
