<?php

/*
 * Author Louis Perez
 * Created on 07-12-2026-11h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Desktop;

use App\Actions\DevOps\StaffApps\RecordStaffAppDevice;
use App\Models\SysAdmin\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * What Verba Desktop's updater asks on start and every few hours: is there a newer release for this platform? No
 * content when there is none; otherwise the version, its notes and date, a short link to the update file and the
 * updater signature the app checks against the public key it was built with. The answer is in the shape Tauri's
 * updater expects.
 */
class GetVerbaDesktopUpdate
{
    use AsController;

    public function rules(): array
    {
        return [
            'target'  => ['required', 'string', Rule::in(['windows', 'darwin', 'linux'])],
            'arch'    => ['required', 'string', Rule::in(['x86_64', 'aarch64'])],
            'current' => ['required', 'string', 'regex:/^\d+\.\d+\.\d+$/'],
        ];
    }

    /**
     * is_required tells the app the version it runs is older than VERBA_DESKTOP_MIN_VERSION, so it must not let the update wait.
     *
     * @return array{version: string, notes: string, pub_date: string|null, url: string, signature: string, is_required: bool}|null
     */
    public function handle(string $target, string $arch, string $current, ?Group $group = null): ?array
    {
        $release = VerbaDesktopReleases::latest();
        $files   = VerbaDesktopReleases::platform($target.'-'.$arch);
        if (!$release || !$files || !version_compare($release['version'], $current, '>')) {
            return null;
        }

        return [
            'version'   => $release['version'],
            'notes'     => (string) ($release['notes'] ?? ''),
            'pub_date'  => $release['pub_date'] ?? null,
            'url'       => route('grp.api.mobile.verba.staff.desktop.update_file', ['platform' => $target.'-'.$arch]),
            'signature'   => $files['signature'],
            'is_required' => version_compare($current, VerbaDesktopReleases::minimumVersion($group), '<'),
        ];
    }

    public function asController(ActionRequest $request): JsonResponse|Response
    {
        RecordStaffAppDevice::fromRequest(
            $request,
            appVersion: $request->validated('current'),
            platform: ['windows' => 'windows', 'darwin' => 'macos', 'linux' => 'linux'][$request->validated('target')] ?? null,
            isThrottled: false
        );
        $update = $this->handle($request->validated('target'), $request->validated('arch'), $request->validated('current'), $request->user()?->group);

        return $update ? response()->json($update) : response()->noContent();
    }
}
