<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Meeting;

use App\Actions\Chat\Staff\Call\StaffCallRoom;
use App\Models\Chat\StaffCall;
use App\Models\SysAdmin\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MuteStaffMeetingParticipant
{
    use AsAction;

    /**
     * The host turns someone's microphone off; they are told who did it and can turn it back on themselves.
     */
    public function handle(StaffCall $call, User $host, string $identity): void
    {
        $person = StaffMeetingHost::personIn($call, $identity);
        abort_if($person === null || ($person instanceof User && $person->id === $host->id), 404);
        if (!StaffCallRoom::muteSources($call, $identity, ['microphone'])) {
            throw $this->refused();
        }
        StaffCallRoom::tell($call, $identity, ['kind' => 'muted', 'by' => $host->chatName()]);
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

    private function refused(): ValidationException
    {
        return ValidationException::withMessages(['call' => __('That did not work. Try again.')]);
    }
}
