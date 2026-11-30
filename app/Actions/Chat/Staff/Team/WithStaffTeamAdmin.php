<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Actions\Helpers\Media\SaveModelImage;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
            'job_position_codes'      => [$required, 'array', 'min:1'],
            'job_position_codes.*'    => ['string', Rule::exists('job_positions', 'code')->where('group_id', $user->group_id)],
            'organisation_ids'        => ['sometimes', 'nullable', 'array'],
            'organisation_ids.*'      => ['integer', 'between:1,32767', Rule::exists('organisations', 'id')->where('group_id', $user->group_id)->where('type', OrganisationTypeEnum::SHOP->value)],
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
            $team->team_job_position_codes = array_values(array_unique($modelData['job_position_codes']));
        }
        if (array_key_exists('organisation_ids', $modelData)) {
            $team->team_organisation_ids = filled($modelData['organisation_ids']) ? array_values(array_unique(array_map('intval', $modelData['organisation_ids']))) : null;
        }
        if (array_key_exists('crest', $modelData)) {
            $team->crest = array_filter([...($team->crest ?? []), ...Arr::only($modelData['crest'], ['colour', 'icon', 'initials'])], fn ($value) => $value !== null && $value !== '');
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
