<?php

namespace App\Actions\HumanResources\Clocking;

use App\Actions\HumanResources\Clocking\Traits\DeterminesClockingResult;
use App\Models\HumanResources\Clocking;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;

class RecalculateLateClockings
{
    use AsAction;
    use DeterminesClockingResult;

    public string $commandSignature = 'clocking:recalculate-late {organisation : Organisation slug} {--former-grace=15 : Grace period in minutes the clock-ins were judged with} {--execute : Save the changes. Without this flag, only a count is printed.}';

    public string $commandDescription = 'Mark as late the clock-ins of an organisation employees that a former, longer grace period let through.';

    /**
     * @return array<int, int>
     */
    public function handle(Organisation $organisation, int $formerGracePeriodMinutes, bool $execute = false): array
    {
        $clockingIds = [];

        Clocking::query()
            ->where('subject_type', 'Employee')
            ->where('is_late', false)
            ->whereIn('subject_id', Employee::query()->where('organisation_id', $organisation->id)->select('id'))
            ->whereIn('id', function ($query) {
                $query->select('start_clocking_id')->from('time_trackers')->whereNotNull('start_clocking_id');
            })
            ->with(['subject', 'workSchedule'])
            ->chunkById(500, function ($clockings) use (&$clockingIds, $formerGracePeriodMinutes, $execute) {
                foreach ($clockings as $clocking) {
                    /** @var Employee|null $employee */
                    $employee = $clocking->subject;

                    if (!$employee) {
                        continue;
                    }

                    $isLateNow = $this->calculateLateClocking($employee, $clocking->clocked_at, $clocking->workSchedule);
                    $wasLateWithFormerGrace = $this->calculateLateClocking($employee, $clocking->clocked_at, $clocking->workSchedule, $formerGracePeriodMinutes);

                    if (!$isLateNow || $wasLateWithFormerGrace) {
                        continue;
                    }

                    $clockingIds[] = $clocking->id;

                    if ($execute) {
                        $clocking->is_late = true;
                        $clocking->saveQuietly();
                    }
                }
            });

        return $clockingIds;
    }

    public function asCommand(Command $command): int
    {
        $organisation = Organisation::where('slug', $command->argument('organisation'))->firstOrFail();
        $execute = (bool) $command->option('execute');

        $clockingIds = $this->handle($organisation, (int) $command->option('former-grace'), $execute);

        $command->info(($execute ? 'Marked as late: ' : 'Would mark as late: ').count($clockingIds).' clock-ins');

        return 0;
    }
}
