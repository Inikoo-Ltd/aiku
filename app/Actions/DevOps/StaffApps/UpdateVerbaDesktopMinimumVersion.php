<?php

/*
 * Author Louis Perez
 * Created on 08-12-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\DevOps\StaffApps;

use App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases;
use App\Actions\Traits\WithSettingsHistory;
use App\Events\VerbaDesktopMinimumVersionChanged;
use App\Models\SysAdmin\Group;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateVerbaDesktopMinimumVersion
{
    use AsAction;
    use WithSettingsHistory;

    public const string SETTING = 'staff_apps.verba_desktop.minimum_version';

    /**
     * Forces every Verba Desktop of the group older than this version to update before it can be used again. It can
     * never be set above the version that is live, so nobody is told to update to a version that does not exist.
     */
    public function handle(Group $group, string $version): Group
    {
        $live = VerbaDesktopReleases::latest()['version'] ?? null;
        if ($live && version_compare($version, $live, '>')) {
            throw ValidationException::withMessages(['version' => __('The oldest version allowed cannot be newer than the live version :version.', ['version' => $live])]);
        }

        $settings = $group->settings ?? [];
        data_set($settings, self::SETTING, $version);
        $this->updateSettings($group, $settings);

        VerbaDesktopMinimumVersionChanged::dispatch($group, $version);

        return $group;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->hasGroupAccess();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['version' => ['required', 'string', 'regex:/^\d+\.\d+\.\d+$/']];
    }

    public function asController(ActionRequest $request): RedirectResponse
    {
        $this->handle($request->user()->group, $request->validated('version'));

        return back();
    }
}
