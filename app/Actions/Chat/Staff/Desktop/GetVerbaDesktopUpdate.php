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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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

    public const string UPDATE_PROBLEM_HEADER = 'X-Verba-Update-Problem';

    public const string APP_LOCATION_HEADER = 'X-Verba-App-Location';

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
        $this->recordUpdateProblem($request);
        $this->recordMacAppOutsideApplications($request);
        $update = $this->handle($request->validated('target'), $request->validated('arch'), $request->validated('current'), $request->user()?->group);

        return $update ? response()->json($update) : response()->noContent();
    }

    /**
     * When installing an update failed, the app sends the updater's own error, the bundle's location and the version
     * it tried on its next check, since the window never shows it. It is logged so a failing machine can be found.
     */
    private function recordUpdateProblem(ActionRequest $request): void
    {
        $problem = trim((string) $request->header(self::UPDATE_PROBLEM_HEADER));
        if ($problem === '') {
            return;
        }

        Log::warning('Verba Desktop update could not be installed', [
            'user_id' => $request->user()?->id,
            'target'  => $request->validated('target'),
            'arch'    => $request->validated('arch'),
            'current' => $request->validated('current'),
            'problem' => Str::limit($problem, 500, ''),
        ]);
    }

    /**
     * Every check from 0.2.27 says where the app runs from ("installed ~/Applications/Verba.app", "installer
     * /Volumes/Verba/Verba.app"). A Mac copy outside an Applications folder is logged, since one opened from its disk
     * image or from the read-only copy macOS makes of a download can never install an update (HELP-5311).
     */
    private function recordMacAppOutsideApplications(ActionRequest $request): void
    {
        $location = trim((string) $request->header(self::APP_LOCATION_HEADER));
        if ($location === '' || $request->validated('target') !== 'darwin') {
            return;
        }

        $path = Str::after($location, ' ');
        if (str_starts_with($location, 'installed ') && (str_starts_with($path, '/Applications/') || str_starts_with($path, '~/Applications/'))) {
            return;
        }

        Log::warning('Verba Desktop runs outside Applications on a Mac', [
            'user_id'  => $request->user()?->id,
            'arch'     => $request->validated('arch'),
            'current'  => $request->validated('current'),
            'location' => Str::limit($location, 300, ''),
        ]);
    }
}
