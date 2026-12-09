<?php

/*
 * Author Louis Perez
 * Created on 09-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\DevOps\StaffApps;

use App\Actions\Api\Group\Offline\MobileOfflineDeviceHeaders;
use App\Enums\DevOps\StaffAppEnum;
use App\Models\DevOps\StaffAppDevice;
use App\Models\SysAdmin\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Keeps which staff app each person uses, on which device, system, version and IP, for the Devops > Apps userbase.
 * Apps say who they are with X-Aiku-App and X-Aiku-Platform; builds that do not yet are recognised by their sign-in
 * name or HTTP client. A device is written at most once every EVERY_SECONDS, after the answer has gone.
 */
class RecordStaffAppDevice
{
    use AsAction;

    public const int EVERY_SECONDS = 600;

    public const string APP_HEADER = 'X-Aiku-App';

    public const string DEVICE_NAME_HEADER = 'X-Aiku-Device-Name';

    public const string OS_HEADER = 'X-Aiku-Os';

    public const array APPS = ['pika', 'hiru', 'verba'];

    /**
     * @param array{app: string, platform: string, device_key: string, device_name: string|null, os: string|null, app_version: string|null} $device
     */
    public function handle(User $user, array $device, ?string $ipAddress): StaffAppDevice
    {
        $now     = now();
        $details = array_filter([
            'device_name' => $device['device_name'],
            'os'          => $device['os'],
            'app_version' => $device['app_version'],
            'ip_address'  => $ipAddress,
        ], fn (?string $value) => $value !== null && $value !== '');

        $record = StaffAppDevice::firstOrNew([
            'user_id'    => $user->id,
            'app'        => $device['app'],
            'platform'   => $device['platform'],
            'device_key' => $device['device_key'],
        ]);
        $record->fill([
            ...$details,
            'group_id'      => $user->group_id,
            'first_seen_at' => $record->first_seen_at ?? $now,
            'last_seen_at'  => $now,
        ])->save();

        return $record;
    }

    public static function fromRequest(Request $request, ?string $appVersion = null, ?string $platform = null, bool $isThrottled = true): void
    {
        try {
            $user = $request->user();
            if (!$user instanceof User) {
                return;
            }
            $device = self::identify($request, $platform);
            if (!$device) {
                return;
            }
            $device['app_version'] = $appVersion ?? $device['app_version'];
            $throttleKey           = 'staff-app-device:'.$user->id.':'.$device['app'].':'.$device['platform'].':'.$device['device_key'];
            if ($isThrottled && !Cache::add($throttleKey, true, self::EVERY_SECONDS)) {
                return;
            }
            self::run($user, $device, $request->ip());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @return array{app: string, platform: string, device_key: string, device_name: string|null, os: string|null, app_version: string|null}|null
     */
    public static function identify(Request $request, ?string $platform = null): ?array
    {
        $token      = $request->user()?->currentAccessToken();
        $tokenId    = $token instanceof PersonalAccessToken && $token->exists ? (int) $token->getKey() : null;
        $tokenName  = $token instanceof PersonalAccessToken ? Str::after((string) $token->name, 'mobile|') : '';
        $userAgent  = (string) $request->userAgent();
        $app        = strtolower(trim((string) $request->header(self::APP_HEADER)));
        $platform ??= strtolower(trim((string) $request->header(MobileOfflineDeviceHeaders::PLATFORM_HEADER)));

        if (!in_array($app, self::APPS, true) || !isset(StaffAppEnum::PLATFORM_LABELS[$platform])) {
            [$app, $platform] = self::recognise($tokenName, $userAgent, $platform);
        }
        if ($app === null || $platform === null) {
            return null;
        }

        $deviceUuid = strtolower(trim((string) $request->header(MobileOfflineDeviceHeaders::DEVICE_HEADER)));
        $deviceKey  = Str::isUuid($deviceUuid) ? $deviceUuid : ($tokenId ? 'token:'.$tokenId : null);
        if ($deviceKey === null) {
            return null;
        }

        return [
            'app'         => $app,
            'platform'    => $platform,
            'device_key'  => $deviceKey,
            'device_name' => self::clean($request->header(self::DEVICE_NAME_HEADER), 120) ?? self::clean($tokenName, 120),
            'os'          => self::clean($request->header(self::OS_HEADER), 80),
            'app_version' => self::clean($request->header(MobileOfflineDeviceHeaders::APP_VERSION_HEADER), 32),
        ];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private static function recognise(string $tokenName, string $userAgent, ?string $platform): array
    {
        if (str_starts_with($tokenName, 'Verba Desktop')) {
            $hint = $tokenName.' '.$userAgent;
            $desktop = isset(StaffAppEnum::PLATFORM_LABELS[$platform ?? '']) && in_array($platform, ['windows', 'macos', 'linux'], true) ? $platform : match (true) {
                (bool) preg_match('/Mac|Darwin/i', $hint) => 'macos',
                (bool) preg_match('/Win/i', $hint)        => 'windows',
                (bool) preg_match('/Linux|X11/i', $hint)  => 'linux',
                default                                   => null,
            };

            return ['verba', $desktop];
        }
        if (preg_match('/okhttp|Dalvik/i', $userAgent)) {
            return ['pika', 'android'];
        }
        if (preg_match('/CFNetwork|Darwin/i', $userAgent)) {
            return ['pika', 'ios'];
        }

        return [null, null];
    }

    private static function clean(mixed $value, int $length): ?string
    {
        $text = is_string($value) ? trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '') : '';

        return $text === '' ? null : Str::limit($text, $length, '');
    }
}
