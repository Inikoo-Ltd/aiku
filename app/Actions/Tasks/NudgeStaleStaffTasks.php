<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Sep 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Tasks;

use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use App\Notifications\StaffTaskNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Open tasks whose thread has been quiet for 48 hours get one nudge, then another every 48 hours, at most
 * MAX_NUDGES while the thread stays quiet: the assignee if there is one, otherwise the supervisors of the
 * department the task was sent to who hold that position as their job, only within their working hours.
 * A new message in the thread starts the count again.
 * No SLA configuration by design, one clock for everything.
 */
class NudgeStaleStaffTasks
{
    use AsAction;

    public const int MAX_NUDGES = 3;

    public string $commandSignature = 'staff-tasks:nudge {--hours=48 : hours of silence before a nudge}';

    public function handle(int $hours = 48): int
    {
        $cutoff = now()->subHours($hours);
        $nudged = 0;

        StaffTask::query()->open()
            ->whereHas('conversation', fn ($query) => $query->where('last_message_at', '<', $cutoff))
            ->where(fn ($query) => $query->whereNull('data->nudged_at')->orWhere('data->nudged_at', '<', $cutoff->toIso8601String()))
            ->with(['assignee', 'requester', 'conversation'])
            ->cursor()
            ->each(function (StaffTask $task) use ($hours, &$nudged) {
                $nudgesWhileQuiet = $this->nudgesWhileQuiet($task);
                if ($nudgesWhileQuiet >= self::MAX_NUDGES) {
                    return;
                }

                $recipients = $task->assignee
                    ? collect([$task->assignee])
                    : ($task->department ? StaffTask::departmentReminderSupervisors($task->requester, $task->department, $task->data['organisation_id'] ?? null) : collect());
                $recipients = $recipients->filter(fn (User $recipient) => StaffTask::isWithinReminderHours($recipient))->values();

                if ($recipients->isEmpty()) {
                    return;
                }

                $title = $task->assignee
                    ? __(':reference is still open', ['reference' => $task->reference])
                    : __('Nobody has picked up :reference', ['reference' => $task->reference]);

                Notification::send($recipients, new StaffTaskNotification($task, $title, __(':subject, quiet for :hours hours', ['subject' => $task->subject, 'hours' => $hours])));
                $task->update(['data' => array_merge($task->data, ['nudged_at' => now()->toIso8601String(), 'nudges' => $nudgesWhileQuiet + 1])]);
                $nudged++;
            });

        return $nudged;
    }

    private function nudgesWhileQuiet(StaffTask $task): int
    {
        $lastNudgedAt = $task->data['nudged_at'] ?? null;
        if (! $lastNudgedAt || $task->conversation?->last_message_at?->gt(Carbon::parse($lastNudgedAt))) {
            return 0;
        }

        return (int) ($task->data['nudges'] ?? 1);
    }

    public function asCommand(Command $command): int
    {
        $command->info($this->handle((int) $command->option('hours')).' tasks nudged');

        return 0;
    }
}
