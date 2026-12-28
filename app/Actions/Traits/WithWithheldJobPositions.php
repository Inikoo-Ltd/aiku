<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 30 Sept 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\JobPosition;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;

/**
 * Positions an editor may neither give nor take away, which stay as they were whatever the form sends. Privileged
 * positions (JobPosition::scopePrivileged) are given only by access administrators (User::canGiveAccess), whoever
 * else can edit users or employees. And agent managers run their agent without being its Organisation Administrator,
 * so they may not give that position either (HELP-3457); whoever already administers the organisation still can.
 * Without an editor (commands, jobs, seeders) nothing is withheld: an action that takes positions from a file or
 * another person's request must name its editor or drop the privileged ones itself.
 */
trait WithWithheldJobPositions
{
    /**
     * @return array<int>
     */
    protected function withheldJobPositionIds(Organisation $organisation, ?User $editor): array
    {
        if (!$editor) {
            return [];
        }

        $withheld = $editor->canGiveAccess() ? [] : $organisation->jobPositions()->privileged()->pluck('job_positions.id')->all();

        if ($organisation->type === OrganisationTypeEnum::AGENT && !$editor->authTo('org-admin.'.$organisation->id)) {
            $withheld = [...$withheld, ...$organisation->jobPositions()->where('code', 'org-admin')->pluck('id')->all()];
        }

        return array_values(array_unique($withheld));
    }

    /**
     * @return Collection<int, JobPosition>
     */
    protected function assignableJobPositions(Organisation $organisation, ?User $editor): Collection
    {
        return $organisation->jobPositions()
            ->whereNotIn('id', $this->withheldJobPositionIds($organisation, $editor))
            ->get();
    }

    /**
     * @param  array<int, array<string, array<int>>>  $jobPositions  scopes keyed by job position id
     * @param  Employee|User|null  $holder  whose positions they are: an employee's, or the ones a user holds directly
     *
     * @return array<int, array<string, array<int>>>
     */
    protected function keepWithheldJobPositionsAsTheyWere(array $jobPositions, Organisation $organisation, ?User $editor, Employee|User|null $holder = null): array
    {
        foreach ($this->withheldJobPositionIds($organisation, $editor) as $jobPositionId) {
            unset($jobPositions[$jobPositionId]);

            $held           = $holder instanceof User ? $holder->pseudoJobPositions() : $holder?->jobPositions();
            $heldJobPosition = $held?->where('job_positions.id', $jobPositionId)->first();
            if ($heldJobPosition) {
                $scopes                       = $heldJobPosition->pivot->scopes;
                $jobPositions[$jobPositionId] = is_string($scopes) ? json_decode($scopes, true) : ($scopes ?? []);
            }
        }

        return $jobPositions;
    }
}
