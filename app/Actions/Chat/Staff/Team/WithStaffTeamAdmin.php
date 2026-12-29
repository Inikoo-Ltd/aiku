<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Actions\Helpers\Media\SaveModelImage;
use App\Enums\HumanResources\Employee\EmployeeDepartmentEnum;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

trait WithStaffTeamAdmin
{
    public function authorize(ActionRequest $request): bool
    {
        $team = $request->route('staffConversation');

        return $request->user()->authTo(GroupPermissionsEnum::VERBA_ADMIN->value)
            && (!$team || ($team->isTeam() && $team->group_id === $request->user()->group_id));
    }

    /**
     * @return array<string, mixed>
     */
    protected function teamRules(User $user, bool $isNew): array
    {
        $required = $isNew ? 'required' : 'sometimes';

        return [
            'name'                    => [$required, 'string', 'max:64'],
            'job_position_codes'      => ['sometimes', 'nullable', 'array'],
            'job_position_codes.*'    => ['string', Rule::exists('job_positions', 'code')->where('group_id', $user->group_id)],
            'departments'             => ['sometimes', 'nullable', 'array'],
            'departments.*'           => [Rule::enum(EmployeeDepartmentEnum::class)],
            'everyone'                => ['sometimes', 'boolean'],
            'user_ids'                => ['sometimes', 'nullable', 'array'],
            'user_ids.*'              => ['integer', Rule::exists('users', 'id')->where('group_id', $user->group_id)->where('status', true)],
            'add_user_ids'            => ['sometimes', 'nullable', 'array'],
            'add_user_ids.*'          => ['integer', Rule::exists('users', 'id')->where('group_id', $user->group_id)->where('status', true)],
            'remove_user_ids'         => ['sometimes', 'nullable', 'array'],
            'remove_user_ids.*'       => ['integer'],
            'is_project'              => ['sometimes', 'boolean'],
            'organisation_ids'        => ['sometimes', 'nullable', 'array'],
            'organisation_ids.*'      => ['integer', 'between:1,32767', Rule::exists('organisations', 'id')->where('group_id', $user->group_id)->whereIn('type', [OrganisationTypeEnum::SHOP->value, OrganisationTypeEnum::DIGITAL_AGENCY->value])],
            'crest'                   => ['sometimes', 'array'],
            'crest.colour'            => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'crest.icon'              => ['sometimes', 'nullable', Rule::in(StaffConversation::TEAM_CREST_ICONS)],
            'crest.initials'          => ['sometimes', 'nullable', 'string', 'max:3'],
            'logo'                    => ['sometimes', 'nullable', 'image', 'max:2048'],
        ];
    }

    /**
     * @param  array<string, mixed>  $modelData
     */
    protected function fillTeam(StaffConversation $team, array $modelData): void
    {
        if (array_key_exists('name', $modelData)) {
            $team->name = $modelData['name'];
        }
        if (array_key_exists('job_position_codes', $modelData)) {
            $team->team_job_position_codes = array_values(array_unique($modelData['job_position_codes'] ?? []));
        }
        $team->team_job_position_codes ??= [];
        if (array_key_exists('departments', $modelData)) {
            $team->team_departments = filled($modelData['departments']) ? array_values(array_unique($modelData['departments'])) : null;
        }
        if (array_key_exists('everyone', $modelData)) {
            $team->team_everyone = (bool) $modelData['everyone'];
        }
        if (array_key_exists('user_ids', $modelData)) {
            $team->team_user_ids = filled($modelData['user_ids']) ? array_values(array_unique(array_map('intval', $modelData['user_ids']))) : null;
        }
        if (array_key_exists('is_project', $modelData)) {
            $team->team_is_project = (bool) $modelData['is_project'];
        }
        if (array_key_exists('organisation_ids', $modelData)) {
            $team->team_organisation_ids = filled($modelData['organisation_ids']) ? array_values(array_unique(array_map('intval', $modelData['organisation_ids']))) : null;
        }
        if (array_key_exists('crest', $modelData)) {
            $team->crest = array_filter([...($team->crest ?? []), ...Arr::only($modelData['crest'], ['colour', 'icon', 'initials'])], fn ($value) => $value !== null && $value !== '');
        }
    }

    /**
     * A team with no rule would be empty for ever, and the sync would take everyone out of it.
     */
    protected function refuseTeamWithoutMembers(StaffConversation $team): void
    {
        if ($team->team_job_position_codes === [] && empty($team->team_departments) && !$team->team_everyone && empty($team->team_user_ids)) {
            throw ValidationException::withMessages(['job_position_codes' => __('Choose who is in the team: job positions, departments, everyone or people')]);
        }
    }

    /**
     * @param  array<string, mixed>  $modelData
     */
    protected function saveLogo(StaffConversation $team, array $modelData): void
    {
        $logo = $modelData['logo'] ?? null;
        if ($logo instanceof UploadedFile) {
            SaveModelImage::run($team, [
                'path'         => $logo->getPathname(),
                'originalName' => $logo->getClientOriginalName(),
                'extension'    => $logo->getClientOriginalExtension(),
            ]);
        }
    }

    /**
     * Active staff an admin may put in a team by hand.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public static function staffOptions(int $groupId): array
    {
        return User::where('group_id', $groupId)->where('status', true)
            ->whereIn('id', DB::table('user_has_models')->where('model_type', 'Employee')->where('status', true)->select('user_id')
                ->union(DB::table('user_has_pseudo_job_positions')->select('user_id')))
            ->get(['id', 'contact_name', 'username', 'nickname'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->chatName()])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{code: string, name: string}>
     */
    public static function jobPositionOptions(int $groupId): array
    {
        return DB::table('job_positions')
            ->where('group_id', $groupId)
            ->selectRaw('distinct on (code) code, name')
            ->orderBy('code')
            ->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($position) => ['code' => $position->code, 'name' => $position->name])
            ->values()
            ->all();
    }
}
