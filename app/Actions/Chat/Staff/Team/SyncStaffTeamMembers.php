<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Chat\StaffConversation;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A V·Team's members are exactly the active users holding one of its job positions (as an employee or as a
 * pseudo job position) in a shop organisation or at group level, in one of its organisations when it is regional. Run every few minutes and whenever a team
 * changes, so giving or taking a job position, or leaving the company, moves people in and out without anyone acting.
 * A regional team takes organisation job positions of its organisations, and group job positions of people
 * employed in, or authorised for, one of them. First-time members start with the history read, so joining is not a wall of
 * unread messages.
 */
class SyncStaffTeamMembers
{
    use AsAction;

    public string $commandSignature = 'verba:sync-teams';

    public string $commandDescription = 'Put everyone holding a V·Team job position in the V·Team, and take out everyone else';

    /**
     * @return array{added: int, removed: int}
     */
    public function handle(StaffConversation $team): array
    {
        $holderIds = $team->team_archived_at ? [] : self::holderIds($team);

        $activeIds = $team->activeParticipants()->pluck('users.id')->all();

        $toAdd    = array_values(array_diff($holderIds, $activeIds));
        $toRemove = array_values(array_diff($activeIds, $holderIds));

        $firstTimeIds = array_values(array_diff($toAdd, $team->participants()->newPivotStatement()
            ->where('staff_conversation_id', $team->id)
            ->whereIn('user_id', $toAdd)
            ->pluck('user_id')
            ->all()));

        $team->addParticipants($toAdd);
        $team->participants()->newPivotStatement()
            ->where('staff_conversation_id', $team->id)
            ->whereIn('user_id', $firstTimeIds)
            ->update(['last_read_at' => now()->format(StaffConversation::PRECISE_DATE_FORMAT)]);
        $team->removeParticipants($toRemove);

        return ['added' => count($toAdd), 'removed' => count($toRemove)];
    }

    /**
     * @return array<int, int>
     */
    public static function holderIds(StaffConversation $team): array
    {
        return self::holderIdsFor($team->group_id, $team->team_job_position_codes ?? [], $team->team_organisation_ids);
    }

    /**
     * The same rule for any set of organisations, so a team room groups its members, and an independence vote picks
     * its voters, exactly as the regional team would take them in.
     *
     * @param  array<int, string>  $codes
     * @param  array<int, int>|null  $organisationIds
     * @return array<int, int>
     */
    public static function holderIdsFor(int $groupId, array $codes, ?array $organisationIds): array
    {
        if ($codes === []) {
            return [];
        }
        $shopIds = self::shopOrganisationIds($groupId);
        if ($organisationIds !== null) {
            $organisationIds = array_values(array_intersect($organisationIds, $shopIds));
        }

        $positions = fn (bool $groupLevel): Builder => DB::table('job_positions')
            ->where('group_id', $groupId)
            ->whereIn('code', $codes)
            ->when($groupLevel, fn (Builder $query) => $query->whereNull('organisation_id'))
            ->when(!$groupLevel && $organisationIds !== null, fn (Builder $query) => $query->whereIn('organisation_id', $organisationIds))
            ->select('id');

        $holdersOf = fn (Builder $positionIds): Builder => DB::table('user_has_pseudo_job_positions')
            ->whereIn('job_position_id', $positionIds)
            ->select('user_id')
            ->union(
                DB::table('user_has_models')
                    ->where('model_type', 'Employee')
                    ->where('status', true)
                    ->whereIn('model_id', DB::table('employee_has_job_positions')->whereIn('job_position_id', $positionIds)->select('employee_id'))
                    ->whereNotIn('model_id', DB::table('employees')->where('state', EmployeeStateEnum::LEFT->value)->select('id'))
                    ->select('user_id')
            );

        $query = DB::table('users')
            ->where('group_id', $groupId)
            ->where('status', true);

        if ($organisationIds === null) {
            $query->whereIn('id', $holdersOf(DB::table('job_positions')->where('group_id', $groupId)->whereIn('code', $codes)
                ->where(fn (Builder $query) => $query->whereNull('organisation_id')->orWhereIn('organisation_id', $shopIds))
                ->select('id')));
        } else {
            $inTheirOrganisations = DB::table('user_has_models')
                ->join('employees', 'employees.id', '=', 'user_has_models.model_id')
                ->where('user_has_models.model_type', 'Employee')
                ->where('user_has_models.status', true)
                ->whereIn('employees.organisation_id', $organisationIds)
                ->where('employees.state', '!=', EmployeeStateEnum::LEFT->value)
                ->select('user_has_models.user_id')
                ->union(DB::table('user_has_authorised_models')->where('model_type', 'Organisation')->whereIn('model_id', $organisationIds)->select('user_id'));

            $query->where(fn ($query) => $query
                ->whereIn('id', $holdersOf($positions(false)))
                ->orWhere(fn ($query) => $query->whereIn('id', $holdersOf($positions(true)))->whereIn('id', $inTheirOrganisations)));
        }

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * V·Teams are for shop organisations only: agents and agencies use the same job position codes for other work, so
     * mixing them would put people in a team that is not theirs.
     *
     * @return array<int, int>
     */
    public static function shopOrganisationIds(int $groupId): array
    {
        return DB::table('organisations')->where('group_id', $groupId)->where('type', OrganisationTypeEnum::SHOP->value)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        StaffConversation::teams()->each(function (StaffConversation $team) use ($command) {
            $result = $this->handle($team);
            if ($result['added'] || $result['removed']) {
                $command->line("$team->name: +{$result['added']} -{$result['removed']}");
            }
        });

        return 0;
    }
}
