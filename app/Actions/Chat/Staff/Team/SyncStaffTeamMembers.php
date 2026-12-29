<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Actions\Chat\Staff\Alert\SyncStaffAlertsFeedMembers;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Chat\StaffConversation;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A V·Team's members are exactly the active users it takes in (holderIds): holders of its job positions, people of its
 * HR departments, everyone when it is for everyone, and people a Verba admin put in by hand, in its organisations when
 * it is regional. Run every few minutes and whenever a team changes, so a new job position or department, or leaving
 * the company, moves people in and out without anyone acting. Someone who left by hand stays out (stayed_out_at) until
 * they join again, an admin picks them by hand, or the team stops and starts taking them in.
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
        if ($team->team_archived_at) {
            return self::applyMembers($team, []);
        }
        $holderIds = self::holderIds($team);
        $stayedOut = $team->participants()->newPivotStatement()->where('staff_conversation_id', $team->id)->whereNotNull('stayed_out_at');
        (clone $stayedOut)->whereNotIn('user_id', $holderIds)->update(['stayed_out_at' => null]);

        return self::applyMembers($team, array_values(array_diff($holderIds, $stayedOut->pluck('user_id')->all())));
    }

    /**
     * Makes exactly these people the conversation's members: newcomers start with everything before them read, and
     * people taken out keep the history up to then.
     *
     * @param  array<int, int>  $holderIds
     * @return array{added: int, removed: int}
     */
    public static function applyMembers(StaffConversation $team, array $holderIds): array
    {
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
     * Everyone the team takes in: job position holders, people of its HR departments, everyone when it is for
     * everyone, and the people an admin put in by hand. Given organisations replace the team's own, so a team room
     * and an independence vote group people exactly as a regional team would take them in; hand-picked people belong
     * to no organisation and count only for the team itself.
     *
     * @param  array<int, int>|null  $organisationIds
     * @return array<int, int>
     */
    public static function holderIds(StaffConversation $team, ?array $organisationIds = null): array
    {
        $organisations = $organisationIds ?? $team->team_organisation_ids;

        $ids = [
            ...self::holderIdsFor($team->group_id, $team->team_job_position_codes ?? [], $organisations),
            ...self::departmentHolderIds($team->group_id, $team->team_departments ?? [], $organisations),
            ...($team->team_everyone ? self::everyoneIds($team->group_id, $organisations) : []),
            ...($organisationIds === null ? self::activeUserIds($team->group_id, $team->team_user_ids ?? []) : []),
        ];

        return array_values(array_unique($ids));
    }

    /**
     * Active users employed in one of the HR departments (employees.department), in the team's organisations or in any
     * organisation a team may pick when it is group-wide. Departments come from HR, not from job positions, which are
     * handed out for access and say little about where someone works.
     *
     * @param  array<int, string>  $departments
     * @param  array<int, int>|null  $organisationIds
     * @return array<int, int>
     */
    public static function departmentHolderIds(int $groupId, array $departments, ?array $organisationIds): array
    {
        return $departments === [] ? [] : self::employeeUserIds($groupId, $organisationIds, $departments);
    }

    /**
     * Every active staff member employed in the organisations, or in any organisation a team may pick when there are
     * none (HELP-4934: a site's -general holds that site's staff, not everyone allowed into it).
     *
     * @param  array<int, int>|null  $organisationIds
     * @return array<int, int>
     */
    public static function everyoneIds(int $groupId, ?array $organisationIds): array
    {
        return self::employeeUserIds($groupId, $organisationIds);
    }

    /**
     * Active users working (not left) in the team's organisations, of the given departments or of any. Being allowed
     * into an organisation is not working there, so access alone never puts anyone in a site's team.
     *
     * @param  array<int, string>|null  $departments
     * @return array<int, int>
     */
    private static function employeeUserIds(int $groupId, ?array $organisationIds, ?array $departments = null): array
    {
        $teamOrganisationIds = self::teamOrganisationIds($groupId);
        $organisationIds     = $organisationIds === null ? $teamOrganisationIds : array_values(array_intersect($organisationIds, $teamOrganisationIds));

        return DB::table('users')
            ->where('group_id', $groupId)
            ->where('status', true)
            ->whereIn('id', DB::table('user_has_models')
                ->join('employees', 'employees.id', '=', 'user_has_models.model_id')
                ->where('user_has_models.model_type', 'Employee')
                ->where('user_has_models.status', true)
                ->whereIn('employees.organisation_id', $organisationIds)
                ->where('employees.state', '!=', EmployeeStateEnum::LEFT->value)
                ->when($departments !== null, fn ($query) => $query->whereIn('employees.department', $departments))
                ->select('user_has_models.user_id'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    private static function activeUserIds(int $groupId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return DB::table('users')->where('group_id', $groupId)->where('status', true)->whereIn('id', $userIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  array<int, int>  $organisationIds
     */
    private static function inOrganisations(array $organisationIds): Builder
    {
        return DB::table('user_has_models')
            ->join('employees', 'employees.id', '=', 'user_has_models.model_id')
            ->where('user_has_models.model_type', 'Employee')
            ->where('user_has_models.status', true)
            ->whereIn('employees.organisation_id', $organisationIds)
            ->where('employees.state', '!=', EmployeeStateEnum::LEFT->value)
            ->select('user_has_models.user_id')
            ->union(DB::table('user_has_authorised_models')->where('model_type', 'Organisation')->whereIn('model_id', $organisationIds)->select('user_id'));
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
            $organisationIds = array_values(array_intersect($organisationIds, self::teamOrganisationIds($groupId)));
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
            $inTheirOrganisations = self::inOrganisations($organisationIds);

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

    /**
     * Organisations an admin may pick for a V·Team: the shops and the digital agency (AW Advantage), whose staff are
     * Verba staff too. Group-wide teams still take only the shops.
     *
     * @return array<int, int>
     */
    public static function teamOrganisationIds(int $groupId): array
    {
        return DB::table('organisations')->where('group_id', $groupId)
            ->whereIn('type', [OrganisationTypeEnum::SHOP->value, OrganisationTypeEnum::DIGITAL_AGENCY->value])
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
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

        StaffConversation::where('is_alerts_feed', true)->each(fn (StaffConversation $feed) => SyncStaffAlertsFeedMembers::run($feed));

        return 0;
    }
}
