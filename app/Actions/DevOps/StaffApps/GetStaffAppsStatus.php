<?php

/*
 * Author Louis Perez
 * Created on 07-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\DevOps\StaffApps;

use App\Models\SysAdmin\Group;
use App\Actions\Api\Group\Auth\GetMobileAppVersion;
use App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases;
use App\Enums\DevOps\StaffAppEnum;
use App\Models\DevOps\StaffAppDevice;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Where each staff app stands, split into mobile (Pika, Hiru, Verba) and desktop (Verba): live or in development,
 * its last GitHub build, the version staff have, the oldest version still allowed, the last change made to its code,
 * and per platform who uses it, on which device, system, version and IP.
 */
class GetStaffAppsStatus
{
    use AsAction;

    public const int GITHUB_CACHE_SECONDS = 120;

    public const int ACTIVE_DAYS = 30;

    public const int WEEK_DAYS = 7;

    public const int SHOWN_DAYS = 90;

    public const int SHOWN_DEVICES = 50;

    /** @var array<string, array{0: string, 1: array<string, mixed>, 2: callable}>|null GitHub reads not cached yet, gathered on a first pass */
    private ?array $pendingGitHub = null;

    /** @var array<string, array|null> */
    private array $fetchedGitHub = [];

    /**
     * The GitHub reads the page needs are fetched together when none is cached: one after the other they
     * kept a visit waiting about 3.5 seconds.
     *
     * @return array{mobile: array<int, array<string, mixed>>, desktop: array<int, array<string, mixed>>}
     */
    public function handle(?Group $group = null): array
    {
        $this->pendingGitHub = [];
        $status              = $this->status($group);
        $pending             = $this->pendingGitHub;
        $this->pendingGitHub = null;

        if ($pending === []) {
            return $status;
        }

        $this->fetchGitHub($pending);

        return $this->status($group);
    }

    /**
     * @return array{mobile: array<int, array<string, mixed>>, desktop: array<int, array<string, mixed>>}
     */
    protected function status(?Group $group): array
    {
        $mobile  = app(GetMobileAppVersion::class)->handle(StaffAppEnum::PIKA->appCode());
        $devices = StaffAppDevice::query()
            ->with('user:id,username,contact_name')
            ->when($group, fn ($query) => $query->where('group_id', $group->id))
            ->where('last_seen_at', '>=', now()->subDays(self::SHOWN_DAYS))
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (StaffAppDevice $device) => $device->app.':'.$device->platform);
        $modules = collect(StaffAppEnum::cases())->map(fn (StaffAppEnum $app) => $this->module($app, $mobile, $devices, $group));

        return [
            'mobile'  => $modules->where('kind', 'mobile')->values()->all(),
            'desktop' => $modules->where('kind', 'desktop')->values()->all(),
        ];
    }

    /**
     * @param array<string, array{minimum_version_code: int, latest_version_code: int, latest_version_name: string, update_url: string|null}> $mobile
     * @param Collection<string, Collection<int, StaffAppDevice>> $devices
     * @return array<string, mixed>
     */
    protected function module(StaffAppEnum $app, array $mobile, Collection $devices, ?Group $group): array
    {
        $isDesktop = $app === StaffAppEnum::VERBA_DESKTOP;
        $release   = $isDesktop ? VerbaDesktopReleases::latest() : null;
        $live      = $release['version'] ?? null;
        $minimum   = $isDesktop ? VerbaDesktopReleases::minimumVersion($group) : null;

        return [
            'key'                => $app->value,
            'label'              => StaffAppEnum::labels()[$app->value],
            'description'        => $app->description(),
            'kind'               => $app->kind(),
            'status'             => $app->isLive() ? 'live' : 'in_development',
            'has_build_workflow' => $app->buildWorkflow() !== null,
            'build'              => $app->buildWorkflow() ? $this->lastBuild($app->buildWorkflow()) : null,
            'live_version'       => $live,
            'released_at'        => $release['pub_date'] ?? null,
            'minimum_version'    => $minimum,
            'lowest_version'     => $isDesktop ? VerbaDesktopReleases::minimumVersion() : null,
            'version_choices'    => $isDesktop ? $this->desktopVersionChoices($live) : [],
            'whats_new'          => $isDesktop ? (VerbaDesktopReleases::whatsNew()[0] ?? null) : null,
            'last_change'        => $isDesktop ? $this->lastChange((string) $app->folder('windows')) : null,
            'folder_url'         => $isDesktop ? $this->folderUrl($app->folder('windows')) : null,
            'platforms'          => collect($app->platforms())->map(function (string $platform) use ($app, $mobile, $devices, $isDesktop, $release, $live, $minimum) {
                $versions = $this->platformVersions($app, $platform, $mobile, $release);
                $judge    = $isDesktop
                    ? fn (?string $version) => $this->desktopVersionStatus($version, $live, $minimum)
                    : fn (?string $version) => $this->mobileVersionStatus($version, $app === StaffAppEnum::PIKA ? ($mobile[$platform] ?? null) : null);

                return [
                    'key'            => $platform,
                    'label'          => StaffAppEnum::PLATFORM_LABELS[$platform],
                    'folder'         => $app->folder($platform),
                    'folder_url'     => $this->folderUrl($app->folder($platform)),
                    ...$versions,
                    'distribution'   => $app->distribution($platform),
                    'identifier'     => $app->identifier($platform),
                    'minimum_system' => $app->minimumSystem($platform),
                    'last_change'    => !$isDesktop && $app->folder($platform) ? $this->lastChange($app->folder($platform)) : null,
                    'userbase'       => $this->userbase($devices->get($app->appCode().':'.$platform, collect()), $judge),
                ];
            })->values()->all(),
        ];
    }

    /**
     * @param array<string, array{minimum_version_code: int, latest_version_code: int, latest_version_name: string, update_url: string|null}> $mobile
     * @param array<string, mixed>|null $release
     * @return array{availability: string, live_version: string|null, released_at: string|null, minimum_version: string|null, file: string|null}
     */
    protected function platformVersions(StaffAppEnum $app, string $platform, array $mobile, ?array $release): array
    {
        if ($platform === 'web_app') {
            return ['availability' => 'retired', 'live_version' => null, 'released_at' => null, 'minimum_version' => null, 'file' => null];
        }
        if ($app === StaffAppEnum::VERBA_DESKTOP) {
            $files = collect(StaffAppEnum::desktopDownloads($platform))->map(fn (string $download) => VerbaDesktopReleases::platform($download))->filter()->first();

            return [
                'availability'    => $files ? 'released' : 'not_released',
                'live_version'    => $files ? ($release['version'] ?? null) : null,
                'released_at'     => $files ? ($release['pub_date'] ?? null) : null,
                'minimum_version' => null,
                'file'            => $files ? basename((string) $files['installer']) : null,
            ];
        }

        if ($app !== StaffAppEnum::PIKA || !isset($mobile[$platform])) {
            return ['availability' => 'not_started', 'live_version' => null, 'released_at' => null, 'minimum_version' => null, 'file' => null];
        }

        $versions = $mobile[$platform];

        return [
            'availability'    => $app->isLive() ? 'released' : 'not_released',
            'live_version'    => $versions['latest_version_name'].' ('.$versions['latest_version_code'].')',
            'released_at'     => null,
            'minimum_version' => __('Build :code', ['code' => $versions['minimum_version_code']]),
            'file'            => null,
        ];
    }

    protected function desktopVersionStatus(?string $version, ?string $live, ?string $minimum): string
    {
        if (!$version || !preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            return 'unknown';
        }
        if ($minimum && version_compare($version, $minimum, '<')) {
            return 'blocked';
        }

        return !$live || version_compare($version, $live, '>=') ? 'latest' : 'outdated';
    }

    /**
     * @param array{minimum_version_code: int, latest_version_code: int}|null $versions
     */
    protected function mobileVersionStatus(?string $version, ?array $versions): string
    {
        if (!$version || !$versions || !preg_match('/\((\d+)\)\s*$/', $version, $parts)) {
            return 'unknown';
        }
        $code = (int) $parts[1];
        if ($code < $versions['minimum_version_code']) {
            return 'blocked';
        }

        return $code >= $versions['latest_version_code'] ? 'latest' : 'outdated';
    }

    /**
     * Who uses the app on one platform: people seen in the last ACTIVE_DAYS and WEEK_DAYS, their devices, how many
     * run each version and whether it is the latest, and the devices seen in the last SHOWN_DAYS, most recent first.
     *
     * @param Collection<int, StaffAppDevice> $devices
     * @param callable(string|null): string $judge
     * @return array<string, mixed>
     */
    protected function userbase(Collection $devices, callable $judge): array
    {
        $month  = $devices->filter(fn (StaffAppDevice $device) => $device->last_seen_at->gte(now()->subDays(self::ACTIVE_DAYS)));
        $week   = $devices->filter(fn (StaffAppDevice $device) => $device->last_seen_at->gte(now()->subDays(self::WEEK_DAYS)));
        $latest = $month->groupBy('user_id')->map(fn (Collection $userDevices) => $userDevices->first());

        return [
            'people'           => $latest->count(),
            'people_this_week' => $week->pluck('user_id')->unique()->count(),
            'devices'          => $month->count(),
            'on_latest'        => $latest->filter(fn (StaffAppDevice $device) => $judge($device->app_version) === 'latest')->count(),
            'versions'         => $latest
                ->groupBy(fn (StaffAppDevice $device) => $device->app_version ?? '')
                ->map(fn (Collection $group, string $version) => ['version' => $version === '' ? null : $version, 'people' => $group->count(), 'status' => $judge($version === '' ? null : $version)])
                ->sortByDesc('people')
                ->values()
                ->all(),
            'list'             => $devices->take(self::SHOWN_DEVICES)->map(fn (StaffAppDevice $device) => [
                'user_id'        => $device->user_id,
                'user'           => $device->user?->contact_name ?: ($device->user?->username ?? '-'),
                'device'         => $device->device_name,
                'os'             => $device->os,
                'version'        => $device->app_version,
                'version_status' => $judge($device->app_version),
                'ip'             => $device->ip_address,
                'first_seen_at'  => $device->first_seen_at->toIso8601String(),
                'last_seen_at'   => $device->last_seen_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    protected function folderUrl(?string $folder): ?string
    {
        $repo = config('services.github.repo');

        return $folder && $repo ? "https://github.com/$repo/tree/main/$folder" : null;
    }

    /**
     * The versions that can be made the oldest allowed: each one released by a build that passed, up to the live one,
     * newest first, with its What's new.
     *
     * @return array<int, array{version: string, built_at: string|null, whats_new: array|null}>
     */
    protected function desktopVersionChoices(?string $live): array
    {
        $workflow = StaffAppEnum::VERBA_DESKTOP->buildWorkflow();
        if (!$live || !$workflow) {
            return [];
        }

        $builtAt = $this->fromGitHub("staff-apps:passed-builds:$workflow", "actions/workflows/$workflow/runs", ['status' => 'success', 'per_page' => 100], function (array $data) {
            return collect(Arr::get($data, 'workflow_runs', []))
                ->filter(fn (mixed $run) => is_array($run) && Arr::get($run, 'conclusion') === 'success')
                ->mapWithKeys(function (array $run) {
                    $matched = preg_match('/^verba-desktop-v(\d+\.\d+\.\d+)$/', (string) Arr::get($run, 'head_branch', ''), $parts);

                    return $matched === 1 ? [$parts[1] => Arr::get($run, 'updated_at') ?? Arr::get($run, 'created_at')] : [];
                })
                ->all();
        }) ?? [];

        $whatsNew = collect(VerbaDesktopReleases::whatsNew())->keyBy('version');

        return collect($builtAt)
            ->filter(fn (?string $at, string $version) => version_compare($version, $live, '<='))
            ->map(fn (?string $at, string $version) => ['version' => $version, 'built_at' => $at, 'whats_new' => $whatsNew->get($version)])
            ->sortByDesc(fn (array $choice) => $choice['version'], SORT_NATURAL)
            ->values()
            ->all();
    }

    /**
     * @return array{status: string, conclusion: string|null, title: string|null, branch: string|null, url: string|null, run_number: int|null, at: string|null}|null
     */
    protected function lastBuild(string $workflow): ?array
    {
        return $this->fromGitHub("staff-apps:build:$workflow", "actions/workflows/$workflow/runs", ['per_page' => 1], function (array $data) {
            $run = Arr::get($data, 'workflow_runs.0');
            if (!is_array($run)) {
                return null;
            }

            return [
                'status'     => (string) Arr::get($run, 'status', 'unknown'),
                'conclusion' => Arr::get($run, 'conclusion'),
                'title'      => Arr::get($run, 'display_title'),
                'branch'     => Arr::get($run, 'head_branch'),
                'url'        => Arr::get($run, 'html_url'),
                'run_number' => Arr::get($run, 'run_number'),
                'at'         => Arr::get($run, 'updated_at') ?? Arr::get($run, 'created_at'),
            ];
        });
    }

    /**
     * @return array{message: string, author: string|null, url: string|null, sha: string, at: string|null}|null
     */
    protected function lastChange(string $folder): ?array
    {
        return $this->fromGitHub("staff-apps:change:$folder", 'commits', ['path' => $folder, 'per_page' => 1], function (array $data) {
            $commit = $data[0] ?? null;
            if (!is_array($commit)) {
                return null;
            }

            return [
                'message' => Str::of((string) Arr::get($commit, 'commit.message', ''))->before("\n")->trim()->limit(160)->toString(),
                'author'  => Arr::get($commit, 'commit.author.name'),
                'url'     => Arr::get($commit, 'html_url'),
                'sha'     => Str::limit((string) Arr::get($commit, 'sha', ''), 7, ''),
                'at'      => Arr::get($commit, 'commit.author.date'),
            ];
        });
    }

    /**
     * @param array<string, mixed> $query
     * @param callable(array): (array|null) $shape
     */
    protected function fromGitHub(string $cacheKey, string $path, array $query, callable $shape): ?array
    {
        $repo = config('services.github.repo');
        if (!$repo) {
            return null;
        }

        if (array_key_exists($cacheKey, $this->fetchedGitHub)) {
            return $this->fetchedGitHub[$cacheKey];
        }

        if ($this->pendingGitHub !== null) {
            $cached = Cache::get($cacheKey);
            if ($cached === null) {
                $this->pendingGitHub[$cacheKey] = [$path, $query, $shape];
            }

            return $cached;
        }

        return Cache::remember($cacheKey, self::GITHUB_CACHE_SECONDS, function () use ($repo, $path, $query, $shape) {
            try {
                $response = $this->github()->get("https://api.github.com/repos/$repo/$path", $query);

                return $response->successful() ? $shape((array) $response->json()) : null;
            } catch (Throwable) {
                return null;
            }
        });
    }

    /**
     * @param array<string, array{0: string, 1: array<string, mixed>, 2: callable}> $pending
     */
    protected function fetchGitHub(array $pending): void
    {
        $repo      = config('services.github.repo');
        $responses = Http::pool(fn (Pool $pool) => collect($pending)
            ->map(fn (array $read, string $cacheKey) => $this->github($pool->as($cacheKey))->get("https://api.github.com/repos/$repo/$read[0]", $read[1]))
            ->all());

        foreach ($pending as $cacheKey => [, , $shape]) {
            $response = $responses[$cacheKey] ?? null;
            try {
                $value = $response instanceof Response && $response->successful() ? $shape((array) $response->json()) : null;
            } catch (Throwable) {
                $value = null;
            }

            $this->fetchedGitHub[$cacheKey] = $value;
            Cache::put($cacheKey, $value, self::GITHUB_CACHE_SECONDS);
        }
    }

    protected function github(?PendingRequest $request = null): PendingRequest
    {
        $request = ($request ?? Http::createPendingRequest())->connectTimeout(5)->timeout(15)->acceptJson();

        return config('services.github.token') ? $request->withToken(config('services.github.token')) : $request;
    }
}
