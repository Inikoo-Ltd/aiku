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
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Where each staff app stands: its last GitHub build, the version staff have, the oldest version still allowed,
 * and the last change made to its code, so Devops can follow Pika for Android, Pika for iPhone and Verba Desktop on one page.
 */
class GetStaffAppsStatus
{
    use AsAction;

    public const int GITHUB_CACHE_SECONDS = 120;

    /**
     * @return array<int, array{key: string, label: string, platform: string, folder: string, build: array|null, has_build_workflow: bool, live_version: string|null, minimum_version: string|null, last_change: array|null, whats_new: array|null}>
     */
    public function handle(?Group $group = null): array
    {
        $mobile = app(GetMobileAppVersion::class)->handle();

        return collect(StaffAppEnum::cases())
            ->map(fn (StaffAppEnum $app) => [
                'key'                => $app->value,
                'label'              => StaffAppEnum::labels()[$app->value],
                'platform'           => $app->platform(),
                'folder'             => $app->folder(),
                'has_build_workflow' => $app->buildWorkflow() !== null,
                'build'              => $app->buildWorkflow() ? $this->lastBuild($app->buildWorkflow()) : null,
                ...$this->versionsOf($app, $mobile, $group),
                'last_change'        => $this->lastChange($app->folder()),
                'whats_new'          => $app === StaffAppEnum::VERBA_DESKTOP ? (VerbaDesktopReleases::whatsNew()[0] ?? null) : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @param array<string, array{minimum_version_code: int, latest_version_code: int, latest_version_name: string, update_url: string|null}> $mobile
     * @return array{live_version: string|null, minimum_version: string|null}
     */
    protected function versionsOf(StaffAppEnum $app, array $mobile, ?Group $group = null): array
    {
        if ($platform = $app->mobilePlatform()) {
            $versions = $mobile[$platform];

            return [
                'live_version'    => $versions['latest_version_name'].' ('.$versions['latest_version_code'].')',
                'minimum_version' => __('Build :code', ['code' => $versions['minimum_version_code']]),
            ];
        }

        return [
            'live_version'    => VerbaDesktopReleases::latest()['version'] ?? null,
            'minimum_version' => VerbaDesktopReleases::minimumVersion($group),
        ];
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

        return Cache::remember($cacheKey, self::GITHUB_CACHE_SECONDS, function () use ($repo, $path, $query, $shape) {
            try {
                $response = $this->github()->get("https://api.github.com/repos/$repo/$path", $query);

                return $response->successful() ? $shape((array) $response->json()) : null;
            } catch (Throwable) {
                return null;
            }
        });
    }

    protected function github(): PendingRequest
    {
        $request = Http::connectTimeout(5)->timeout(15)->acceptJson();

        return config('services.github.token') ? $request->withToken(config('services.github.token')) : $request;
    }
}
