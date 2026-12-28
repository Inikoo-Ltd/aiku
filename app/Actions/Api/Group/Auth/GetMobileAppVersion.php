<?php

/*
 * Author Louis Perez
 * Created on 18-11-2026-13h-47m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Auth;

use App\Actions\DevOps\StaffApps\RecordStaffAppDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsController;

class GetMobileAppVersion
{
    use AsController;

    public const array PLATFORMS = ['android', 'ios'];

    public const int DEFAULT_VERSION_CODE = 1;

    public const string DEFAULT_VERSION_NAME = '0.1.0';

    /**
     * Pika, Hiru and Verba are released apart, so each may have its own versions and update link per platform. What an
     * app has not been given, and an app that does not say who it is, takes the platform's shared values.
     *
     * @return array<string, array{minimum_version_code: int, latest_version_code: int, latest_version_name: string, update_url: string|null}>
     */
    public function handle(?string $app = null): array
    {
        $versions = config('app.mobile_versions');
        $versions = is_array($versions) ? $versions : [];
        $app      = in_array($app, RecordStaffAppDevice::APPS, true) ? $app : null;

        return collect(self::PLATFORMS)
            ->mapWithKeys(fn (string $platform) => [$platform => $this->platformVersion($this->ownOrShared(Arr::get($versions, $platform), $app))])
            ->all();
    }

    private function ownOrShared(mixed $platformVersion, ?string $app): mixed
    {
        $own = $app && is_array($platformVersion) ? Arr::get($platformVersion, 'apps.'.$app) : null;

        return is_array($own) ? [...$platformVersion, ...array_filter($own, fn (mixed $value) => $value !== null && $value !== '')] : $platformVersion;
    }

    /**
     * @return array{minimum_version_code: int, latest_version_code: int, latest_version_name: string, update_url: string|null}
     */
    private function platformVersion(mixed $platformVersion): array
    {
        $platformVersion = is_array($platformVersion) ? $platformVersion : [];

        return [
            'minimum_version_code' => $this->versionCode(Arr::get($platformVersion, 'minimum_version_code')),
            'latest_version_code'  => $this->versionCode(Arr::get($platformVersion, 'latest_version_code')),
            'latest_version_name'  => $this->versionName(Arr::get($platformVersion, 'latest_version_name')),
            'update_url'           => $this->updateUrl(Arr::get($platformVersion, 'update_url')),
        ];
    }

    private function versionCode(mixed $versionCode): int
    {
        $versionCode = filter_var($versionCode, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $versionCode === false ? self::DEFAULT_VERSION_CODE : $versionCode;
    }

    private function versionName(mixed $versionName): string
    {
        $versionName = is_scalar($versionName) ? trim((string) $versionName) : '';

        return $versionName === '' ? self::DEFAULT_VERSION_NAME : $versionName;
    }

    private function updateUrl(mixed $updateUrl): ?string
    {
        $updateUrl = is_string($updateUrl) ? trim($updateUrl) : '';

        return filter_var($updateUrl, FILTER_VALIDATE_URL) === false ? null : $updateUrl;
    }

    public function asController(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->handle(strtolower(trim((string) $request->header(RecordStaffAppDevice::APP_HEADER))))]);
    }
}
