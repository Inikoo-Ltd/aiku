<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentWorkSession;

use App\Models\Fulfilment\FulfilmentWorkSession;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Nobody stops a fulfilment work session when the person goes home. One whose person clocked out a while ago (longer
 * than a lunch) and is not back ends at that clock-out, which is right, so nothing is flagged. One still running long
 * after any shift, by somebody who never clocked out, ends at the best moment known (their last clock-out, else the
 * end of their shift that day, else its own start) and is marked left_running_at for a supervisor to set the real end.
 * Hours only ever count time on the clock, so a session closed late adds nothing.
 */
class StopFulfilmentWorkSessionsLeftRunning
{
    use AsAction;

    public string $commandSignature = 'fulfilment:stop_work_sessions_left_running';
    public string $commandDescription = 'End fulfilment work sessions still running after the person clocked out, and flag those left running with no clock-out';

    public const int CLOCKED_OUT_FOR_MINUTES = 120;
    public const int LEFT_RUNNING_AFTER_HOURS = 16;

    /**
     * @return array{closed: int, flagged: int}
     */
    public function handle(): array
    {
        $result = ['closed' => 0, 'flagged' => 0];

        $sessions = FulfilmentWorkSession::running()->with('employee')->get();

        foreach ($sessions as $session) {
            $trackers = DB::table('time_trackers')
                ->where('subject_type', 'Employee')
                ->where('subject_id', $session->employee_id)
                ->whereNull('deleted_at')
                ->where('starts_at', '>=', $session->started_at->copy()->subDay());

            $isClockedIn = (clone $trackers)->whereNull('ends_at')->exists();
            $lastOut     = (clone $trackers)->where('ends_at', '>', $session->started_at)->max('ends_at');
            $lastOut     = $lastOut ? Carbon::parse($lastOut, 'UTC')->setTimezone(config('app.timezone')) : null;
            $leftRunning = $session->started_at->lessThanOrEqualTo(now()->subHours(self::LEFT_RUNNING_AFTER_HOURS));

            if (!$leftRunning && ($isClockedIn || !$lastOut || $lastOut->greaterThan(now()->subMinutes(self::CLOCKED_OUT_FOR_MINUTES)))) {
                continue;
            }

            $endedAt = $lastOut ?? $this->shiftEnd($session) ?? $session->started_at;

            $closed = FulfilmentWorkSession::whereKey($session->id)->running()->update([
                'ended_at'        => $endedAt,
                'left_running_at' => $leftRunning ? now() : null,
            ]);

            if ($closed) {
                $result[$leftRunning ? 'flagged' : 'closed']++;
            }
        }

        return $result;
    }

    private function shiftEnd(FulfilmentWorkSession $session): ?Carbon
    {
        $window = $session->employee->shiftWindowOn($session->started_at);
        if (!$window) {
            return null;
        }

        $shiftEnd = $window[1]->copy()->setTimezone(config('app.timezone'));

        return $shiftEnd->greaterThan($session->started_at) && $shiftEnd->lessThanOrEqualTo(now()) ? $shiftEnd : null;
    }

    public function asCommand(Command $command): int
    {
        $result = $this->handle();
        $command->info("Closed {$result['closed']}, flagged {$result['flagged']}");

        return 0;
    }
}
