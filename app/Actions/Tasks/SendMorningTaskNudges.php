<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Tasks;

use App\Actions\Chat\Staff\SendStaffBotMessage;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * One quiet Verba message from Aiku at 8:00 on a working day in each person's time zone, with at most MAX_TASKS open tasks
 * that need them most: overdue, due today, theirs and quiet for QUIET_HOURS, then for supervisors the oldest task
 * their department has not taken. Nothing to say, no message. It replaces one notification per quiet or unclaimed task (HELP-5256).
 */
class SendMorningTaskNudges
{
    use AsAction;

    public const int MAX_TASKS = 3;

    public const int MORNING_HOUR = 8;

    public const int QUIET_HOURS = 48;

    private const int OVERDUE = 0;

    private const int DUE_TODAY = 1;

    private const int QUIET = 2;

    private const int UNCLAIMED = 3;

    public string $commandSignature = 'staff-tasks:morning-nudge';

    public function handle(): int
    {
        $sent = 0;

        foreach ($this->tasksByPerson() as $userId => $items) {
            $user = User::find($userId);
            if (! $user || ! $user->status || $user->is_bot) {
                continue;
            }

            $local = now()->setTimezone($user->timezone_name);
            if (! $local->isWeekday() || $local->hour !== self::MORNING_HOUR) {
                continue;
            }

            if (! Cache::add('staff-tasks:morning-nudge:'.$user->id.':'.$local->toDateString(), true, now()->addDay())) {
                continue;
            }

            if (SendStaffBotMessage::run($user, __('Good morning, these tasks need you:', [], $this->locale($user)), $this->body($user, $items, $local))) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * @return array<int, Collection<int, array{task: StaffTask, kind: int, since: Carbon}>>
     */
    private function tasksByPerson(): array
    {
        $today       = now()->startOfDay();
        $quietCutoff = now()->subHours(self::QUIET_HOURS);
        $supervisors = [];
        $byPerson    = [];

        StaffTask::query()->open()->with(['conversation', 'requester', 'collaborators'])->cursor()
            ->each(function (StaffTask $task) use ($today, $quietCutoff, &$supervisors, &$byPerson) {
                if ($task->assignee_id) {
                    $item = match (true) {
                        $task->due_at && $task->due_at->lt($today) => ['kind' => self::OVERDUE, 'since' => $task->due_at],
                        $task->due_at && $task->due_at->isSameDay($today) => ['kind' => self::DUE_TODAY, 'since' => $task->due_at],
                        ($lastMessageAt = $task->conversation?->last_message_at ?? $task->created_at)->lt($quietCutoff) => ['kind' => self::QUIET, 'since' => $lastMessageAt],
                        default => null,
                    };

                    if ($item) {
                        foreach ($task->collaborators->pluck('id')->push($task->assignee_id)->unique() as $userId) {
                            $byPerson[$userId][] = ['task' => $task] + $item;
                        }
                    }

                    return;
                }

                if (! $task->department || ! $task->requester || $task->created_at->gt(now()->subDay())) {
                    return;
                }

                $organisationId = $task->data['organisation_id'] ?? null;
                $key            = $task->department.':'.($organisationId ?? 'requester-'.$task->requester_id);
                $supervisors[$key] ??= StaffTask::departmentReminderSupervisors($task->requester, $task->department, $organisationId)->pluck('id')->all();

                foreach ($supervisors[$key] as $userId) {
                    $byPerson[$userId][] = ['task' => $task, 'kind' => self::UNCLAIMED, 'since' => $task->created_at];
                }
            });

        return array_map(
            fn (array $items) => collect($items)->unique(fn (array $item) => $item['task']->id)->sortBy(fn (array $item) => [$item['kind'], $item['since']->getTimestamp()])->values(),
            $byPerson
        );
    }

    /**
     * @param Collection<int, array{task: StaffTask, kind: int, since: Carbon}> $items
     */
    private function body(User $user, Collection $items, Carbon $local): string
    {
        $locale = $this->locale($user);

        $lines = $items->take(self::MAX_TASKS)->map(function (array $item) use ($locale, $local) {
            $label = str_replace(['[', ']'], ['(', ')'], $item['task']->reference.' · '.Str::limit($item['task']->subject, 60));
            $days  = max(1, (int) $item['since']->copy()->setTimezone($local->timezone)->startOfDay()->diffInDays($local->copy()->startOfDay()));

            $reason = match ($item['kind']) {
                self::OVERDUE => trans_choice('overdue :count day|overdue :count days', $days, [], $locale),
                self::DUE_TODAY => __('due today', [], $locale),
                self::QUIET => trans_choice('quiet for :count day|quiet for :count days', $days, [], $locale),
                default => trans_choice('nobody has taken it for :count day|nobody has taken it for :count days', $days, [], $locale),
            };

            return '• ['.$label.']('.route('grp.tasks.show', $item['task']->reference).') · '.$reason;
        });

        if ($items->count() > self::MAX_TASKS) {
            $lines->push(__('And :count more in [your tasks](:url)', ['count' => $items->count() - self::MAX_TASKS, 'url' => route('grp.tasks.index')], $locale));
        }

        return $lines->implode("\n");
    }

    private function locale(User $user): ?string
    {
        return $user->language?->code;
    }

    public function asCommand(Command $command): int
    {
        $command->info($this->handle().' morning task nudges sent');

        return 0;
    }
}
