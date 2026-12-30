<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 18 Sep 2023 18:42:14 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Announcement;

use App\Actions\Helpers\Deployment\StoreDeployment;
use App\Actions\Helpers\Snapshot\StoreAnnouncementSnapshot;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithMobileCheck;
use App\Actions\Web\Website\BreakWebsiteIrisCache;
use App\Actions\Web\WebsiteHydrateAnnouncements;
use App\Enums\Announcement\AnnouncementStateEnum;
use App\Enums\Announcement\AnnouncementStatusEnum;
use App\Enums\Helpers\Snapshot\SnapshotStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Helpers\Snapshot;
use App\Models\Web\Announcement;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class PublishAnnouncement extends OrgAction
{
    use WithActionUpdate;
    use WithMobileCheck;

    private Customer|Website $parent;
    private string $scope;
    private Customer $customer;

    public function handle(Announcement $announcement, array $modelData): void
    {
        $from  = Arr::get($modelData, 'schedule_at') ? Carbon::parse(Arr::get($modelData, 'schedule_at')) : now();
        $until = Arr::get($modelData, 'schedule_finish_at') ? Carbon::parse(Arr::get($modelData, 'schedule_finish_at')) : null;

        $clashes = $this->getClashes($announcement, $from, $until);

        if ($clashes->isNotEmpty() and !Arr::get($modelData, 'supersede')) {
            throw ValidationException::withMessages([
                'supersede' => __('This spot is already taken by :names during those dates. Publish again choosing to replace it, or change your dates.', [
                    'names' => $clashes->pluck('name')->join(', ')
                ])
            ]);
        }

        $firstCommit = false;
        if ($announcement->state == AnnouncementStateEnum::IN_PROCESS or $announcement->state == AnnouncementStateEnum::READY) {
            $firstCommit = true;
        }

        $user = request()->user();

        data_set($modelData, 'publisher_id', $user->id);
        data_set($modelData, 'publisher_type', $user->getMorphClass());

        $layout = $announcement->unpublishedSnapshot->layout;

        /** @var Snapshot $snapshot */
        $snapshot = StoreAnnouncementSnapshot::run(
            $announcement,
            [
                'state'          => SnapshotStateEnum::LIVE,
                'published_at'   => now(),
                'layout'         => $layout,
                'first_commit'   => $firstCommit,
                'comment'        => Arr::get($modelData, 'comment'),
                'publisher_id'   => Arr::get($modelData, 'publisher_id'),
                'publisher_type' => Arr::get($modelData, 'publisher_type'),
                ...Arr::only($modelData, ['mobile_checked_at', 'mobile_check_skip_reason']),
            ]
        );

        StoreDeployment::run(
            $announcement,
            [
                'snapshot_id'    => $snapshot->id,
                'publisher_id'   => Arr::get($modelData, 'publisher_id'),
                'publisher_type' => Arr::get($modelData, 'publisher_type'),
            ]
        );

        $compiled_layout = [];
        if (Arr::exists($modelData, 'compiled_layout')) {
            $compiled_layout = [
                'compiled_layout' => Arr::get($modelData, 'compiled_layout'),
            ];
        }

        $updateData = [
            'live_snapshot_id'     => $snapshot->id,
            'fields'               => Arr::get($snapshot->layout, 'fields'),
            'published_fields'     => Arr::get($snapshot->layout, 'fields'),
            'published_message'    => Arr::get($modelData, 'published_message'),
            'container_properties' => Arr::get($modelData, 'container_properties'),
            'text'                 => Arr::get($snapshot->layout, 'text'),
            'published_checksum'   => md5(json_encode($snapshot->layout)),
            'state'                => AnnouncementStateEnum::READY,
            'status'               => AnnouncementStatusEnum::ACTIVE,
            'published_settings'   => Arr::get($snapshot->layout, 'settings'),
            'is_dirty'             => false,
            ...$compiled_layout
        ];

        if ($announcement->state == AnnouncementStateEnum::IN_PROCESS or $announcement->state == AnnouncementStateEnum::READY) {
            $updateData['ready_at'] = now();
            $updateData['live_at']  = now();
        }

        $scheduleAt                = Arr::get($modelData, 'schedule_at');
        $updateData['schedule_at'] = Carbon::parse($scheduleAt);

        if ($scheduleAt) {
            $updateData['live_at'] = Carbon::parse($scheduleAt);
        } else {
            $updateData['schedule_at'] = null;
        }

        $scheduleFinishAt                 = Arr::get($modelData, 'schedule_finish_at');
        $updateData['schedule_finish_at'] = Carbon::parse($scheduleFinishAt);

        if ($scheduleFinishAt) {
            $updateData['closed_at'] = Carbon::parse($scheduleFinishAt);
        } else {
            $updateData['schedule_finish_at'] = null;
            $updateData['closed_at']          = null;
        }

        $this->update($announcement, $updateData);

        ApplyAnnouncementSchedule::dispatch($announcement)->delay($updateData['live_at']);

        if (!blank($updateData['schedule_finish_at'])) {
            ApplyAnnouncementSchedule::dispatch($announcement)->delay($updateData['schedule_finish_at']);
        }

        $this->supersedeClashes($announcement, $from, $updateData['schedule_finish_at']);

        BreakWebsiteIrisCache::run($announcement->website);
        WebsiteHydrateAnnouncements::dispatch($announcement->website_id)->delay(2);
    }

    /**
     * Hands the spot over to the announcement being published: whatever it paused before is let go
     * first, so the clashes are recomputed from scratch, and each one is then taken off the spot
     * only when the new window actually starts, not the moment it is published.
     */
    private function supersedeClashes(Announcement $announcement, Carbon $from, ?Carbon $until): void
    {
        $this->releaseOwnPauses($announcement);

        foreach ($this->getClashes($announcement, $from, $until) as $clash) {
            if ($from->isFuture()) {
                PauseSupersededAnnouncement::dispatch($clash, $announcement->id)->delay($from);
            } else {
                PauseSupersededAnnouncement::run($clash, $announcement->id);
            }

            if ($until) {
                ResumeSupersededAnnouncement::dispatch($clash, $announcement->id)->delay($until);
            }
        }
    }

    private function releaseOwnPauses(Announcement $announcement): void
    {
        foreach ($announcement->pausedAnnouncements as $paused) {
            $this->update($paused, [
                'status'                    => AnnouncementStatusEnum::ACTIVE,
                'paused_by_announcement_id' => null,
                'paused_until'              => null,
            ]);
        }
    }

    /**
     * @return Collection<int, Announcement>
     */
    public function getClashes(Announcement $announcement, Carbon $from, ?Carbon $until): Collection
    {
        return Announcement::clashingWith($announcement->website_id, $announcement->getPosition(), $from, $until)
            ->where('id', '!=', $announcement->id)
            ->get();
    }

    public function authorize(ActionRequest $request): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code'                 => ['sometimes', 'string', 'nullable'],
            'schedule_at'          => ['sometimes', 'date', 'nullable'],
            'schedule_finish_at'   => ['sometimes', 'date', 'nullable'],
            'published_message'    => ['sometimes', 'string'],
            'fields'               => ['sometimes', 'array'],
            'container_properties' => ['sometimes', 'array'],
            'compiled_layout'      => ['sometimes', 'string', 'nullable'],
            'text'                 => ['sometimes', 'string'],
            'supersede'            => ['sometimes', 'boolean']
        ];
    }

    public function asController(Shop $shop, Website $website, Announcement $announcement, ActionRequest $request): void
    {
        $this->scope  = 'website';
        $this->parent = $website;
        $this->initialisation($website->organisation, $request);

        $mobileCheck = $this->validateMobileCheck(
            $request,
            $announcement->website->shop,
            false,
            $this->draftChecksum($announcement->unpublishedSnapshot)
        );

        $this->handle($announcement, [...$this->validatedData, ...$mobileCheck]);
    }
}
