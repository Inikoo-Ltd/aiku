<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team\Referendum;

use App\Actions\Chat\Staff\Team\SyncStaffTeamMembers;
use App\Actions\Helpers\Media\SaveModelImage;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffTeamReferendum;
use App\Models\Chat\StaffTeamReferendumOption;
use App\Models\SysAdmin\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait WithStaffTeamReferendum
{
    public const int MAX_OPTIONS_PER_PERSON = 2;

    public const int MAX_OPTIONS = 12;

    public const int MIN_INDEPENDENT_MEMBERS = 2;

    /**
     * Who may vote: every member on the name and the crest; on independence only the members the regional team would
     * take in, so an organisation decides alone whether it leaves.
     *
     * @return array<int, int>
     */
    public static function voterIds(StaffConversation $team, ?int $organisationId): array
    {
        $memberIds = $team->activeParticipants()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        if ($organisationId === null) {
            return $memberIds;
        }

        return array_values(array_intersect($memberIds, SyncStaffTeamMembers::holderIdsFor($team->group_id, $team->team_job_position_codes ?? [], [$organisationId])));
    }

    /**
     * @return array<string, mixed>
     */
    protected function optionRules(string $kind): array
    {
        return match ($kind) {
            StaffTeamReferendum::NAME   => ['name' => ['required', 'string', 'max:64']],
            StaffTeamReferendum::CREST  => [
                'crest'          => ['required', 'array'],
                'crest.colour'   => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'crest.icon'     => ['nullable', Rule::in(StaffConversation::TEAM_CREST_ICONS)],
                'crest.initials' => ['nullable', 'string', 'max:3'],
                'logo'           => ['nullable', 'image', 'max:2048'],
            ],
            default => ['region' => ['required', 'string', 'max:12']],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function addOption(StaffTeamReferendum $referendum, User $user, array $data): StaffTeamReferendumOption
    {
        $options = $referendum->options()->where('is_keep', false)->get();
        if ($options->count() >= self::MAX_OPTIONS || $options->where('user_id', $user->id)->count() >= self::MAX_OPTIONS_PER_PERSON) {
            throw ValidationException::withMessages(['option' => __('No more options can be added')]);
        }

        $label = match ($referendum->kind) {
            StaffTeamReferendum::NAME         => trim($data['name']),
            StaffTeamReferendum::INDEPENDENCE => trim($data['region']),
            default                           => null,
        };
        $field = $referendum->kind === StaffTeamReferendum::NAME ? 'name' : 'region';
        if ($label !== null && $options->contains(fn (StaffTeamReferendumOption $option) => mb_strtolower((string) $option->{$field}) === mb_strtolower($label))) {
            throw ValidationException::withMessages([$field => __('This option is already on the ballot')]);
        }

        $option = $referendum->options()->create([
            'group_id' => $referendum->group_id,
            'user_id'  => $user->id,
            'name'     => $referendum->kind === StaffTeamReferendum::NAME ? $label : null,
            'region'   => $referendum->kind === StaffTeamReferendum::INDEPENDENCE ? $label : null,
            'crest'    => $referendum->kind === StaffTeamReferendum::CREST
                ? array_filter(Arr::only($data['crest'], ['colour', 'icon', 'initials']), fn ($value) => $value !== null && $value !== '')
                : null,
        ]);

        $logo = $data['logo'] ?? null;
        if ($referendum->kind === StaffTeamReferendum::CREST && $logo instanceof UploadedFile) {
            SaveModelImage::run($option, [
                'path'         => $logo->getPathname(),
                'originalName' => $logo->getClientOriginalName(),
                'extension'    => $logo->getClientOriginalExtension(),
            ]);
        }

        return $option;
    }
}
