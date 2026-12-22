<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-12h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Meeting;

use App\Actions\Chat\Staff\Call\StaffCallRoom;
use App\Events\StaffCallUpdated;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffMeetingGuest;
use App\Models\SysAdmin\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MuteStaffMeetingParticipant
{
    use AsAction;

    /**
     * The host mutes someone, and the mute holds: the call server no longer lets them publish a microphone, so they cannot
     * unmute until the host lets them speak again. Letting them speak gives the microphone back but leaves it off; they
     * turn it on themselves. They are told who did it either way.
     */
    public function handle(StaffCall $call, User $host, string $identity, bool $muted = true): void
    {
        $person = StaffMeetingHost::personIn($call, $identity);
        abort_if($person === null || ($person instanceof User && $person->id === $host->id), 404);
        if (!$this->apply($call, $host, $person, $identity, $muted)) {
            throw ValidationException::withMessages(['call' => __('That did not work. Try again.')]);
        }
        StaffCallUpdated::dispatch($call->refresh()->unsetRelation('users'));
    }

    public function apply(StaffCall $call, User $host, User|StaffMeetingGuest $person, string $identity, bool $muted): bool
    {
        $wasMuted = StaffMeetingHost::blocksOf($call, $person)['mic'];
        StaffMeetingHost::setBlock($call, $person, 'mic_blocked_at', $muted);
        $isDone = StaffCallRoom::allowSources($call, $identity, StaffMeetingHost::sourcesOf($call, $person))
            && (!$muted || StaffCallRoom::muteSources($call, $identity, ['microphone']));
        if (!$isDone) {
            StaffMeetingHost::setBlock($call, $person, 'mic_blocked_at', $wasMuted);

            return false;
        }
        StaffCallRoom::tell($call, $identity, ['kind' => $muted ? 'muted' : 'unmuted', 'by' => $host->chatName()]);

        return true;
    }

    public function authorize(ActionRequest $request): bool
    {
        abort_unless(StaffCall::isEnabled(), 404);

        return StaffMeetingHost::isHost($request->route('staffCall'), $request->user());
    }

    public function rules(): array
    {
        return ['identity' => ['required', 'string', 'max:64'], 'muted' => ['sometimes', 'boolean']];
    }

    /**
     * @return array{call: array<string, mixed>}
     */
    public function asController(StaffCall $staffCall, ActionRequest $request): array
    {
        $this->handle($staffCall, $request->user(), $request->validated('identity'), (bool) $request->validated('muted', true));

        return ['call' => $staffCall->refresh()->toBroadcast()];
    }
}
