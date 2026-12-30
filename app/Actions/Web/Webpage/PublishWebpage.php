<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 06 Oct 2023 12:04:50 Malaysia Time, Office, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage;

use App\Actions\Web\WebsiteFeaturedLine\CheckWebsiteHomepageBanners;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Web\WebpageAbTest;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateHasLiveWebpage;
use App\Actions\Helpers\Deployment\StoreDeployment;
use App\Actions\Helpers\Snapshot\StoreWebpageSnapshot;
use App\Actions\Helpers\Snapshot\UpdateSnapshot;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithMobileCheck;
use App\Actions\Web\ModelHasWebBlocks\UpdateModelHasWebBlocks;
use App\Actions\Web\Website\TranslateWebsiteTexts;
use App\Enums\Helpers\Snapshot\SnapshotStateEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Helpers\Snapshot;
use App\Models\SysAdmin\User;
use App\Models\Web\Webpage;
use App\Models\Catalogue\Product;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use OwenIt\Auditing\Resolvers\UserResolver;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use Lorisleiva\Actions\ActionRequest;

class PublishWebpage extends OrgAction
{
    use WithActionUpdate;
    use WithMobileCheck;
    use WithWebEditAuthorisation;

    public function handle(Webpage $webpage, array $modelData): Webpage
    {
        if ($webpage->sub_type == WebpageSubTypeEnum::MAILSHOT) {
            // update unpublish layout
            foreach ($webpage->modelHasWebBlocks as $modelHasWebBlock) {
                UpdateModelHasWebBlocks::make()->action($modelHasWebBlock, ['layout' => Arr::get($modelData, 'layout')]);
            }
        }

        /** @var User $user */
        $user = UserResolver::resolve();

        if ($user) {
            data_set($modelData, 'publisher_type', class_basename($user), overwrite: false);
            data_set($modelData, 'publisher_id', $user->id, overwrite: false);
        }

        $firstCommit = false;
        if ($webpage->state == WebpageStateEnum::IN_PROCESS || $webpage->state == WebpageStateEnum::READY) {
            $firstCommit = true;
        }

        foreach ($webpage->snapshots()->where('state', SnapshotStateEnum::LIVE)->get() as $liveSnapshot) {
            UpdateSnapshot::run($liveSnapshot, [
                'state'           => SnapshotStateEnum::HISTORIC,
                'published_until' => now()
            ]);
        }

        $currentUnpublishedLayout = $webpage->unpublishedSnapshot->layout;

        /** @var Snapshot $snapshot */
        $snapshot = StoreWebpageSnapshot::run(
            $webpage,
            [
                'state'          => SnapshotStateEnum::LIVE,
                'published_at'   => now(),
                'layout'         => $currentUnpublishedLayout,
                'checksum'       => $webpage->unpublishedSnapshot->checksum,
                'first_commit'   => $firstCommit,
                'comment'        => Arr::get($modelData, 'comment'),
                'publisher_id'   => Arr::get($modelData, 'publisher_id'),
                'publisher_type' => Arr::get($modelData, 'publisher_type'),
                ...Arr::only($modelData, ['mobile_checked_at', 'mobile_check_skip_reason']),
            ]
        );

        $deployment = StoreDeployment::run(
            $webpage,
            [
                'snapshot_id'    => $snapshot->id,
                'publisher_id'   => Arr::get($modelData, 'publisher_id'),
                'publisher_type' => Arr::get($modelData, 'publisher_type'),
            ]
        );

        $webpage->stats()->update([
            'last_deployed_at' => $deployment->date
        ]);

        $updateData = [
            'live_snapshot_id'   => $snapshot->id,
            'published_layout'   => $snapshot->layout,
            'published_checksum' => $snapshot->checksum,
            'state'              => WebpageStateEnum::LIVE,
            'is_dirty'           => false,
        ];

        if ($webpage->publish_scheduled_at) {
            $updateData['publish_scheduled_at']         = null;
            $updateData['publish_scheduled_by_user_id'] = null;
        }

        if ($webpage->state == WebpageStateEnum::IN_PROCESS || $webpage->state == WebpageStateEnum::READY) {
            $updateData['live_at'] = now();
        }

        $webpage->update($updateData);
        RecordWebpagePublishHistory::run($webpage, $snapshot);
        if ($webpage->model instanceof Product) {
            ProductHydrateHasLiveWebpage::run($webpage->model);
        }
        UpdateWebpageIsDifferentWhenLoggedIn::run($webpage);
        BreakWebpageCache::run($webpage);

        $testedWebpageIds = WebpageAbTest::where('state', WebpageAbTestStateEnum::RUNNING)
            ->whereHas('variants', fn ($query) => $query->where('source_webpage_id', $webpage->id))
            ->pluck('webpage_id');
        foreach (Webpage::whereIn('id', $testedWebpageIds)->get() as $testedWebpage) {
            BreakWebpageCache::run($testedWebpage);
        }

        if ($webpage->id === $webpage->website?->storefront_id) {
            CheckWebsiteHomepageBanners::dispatch($webpage->website)->delay(5);
        }
        BreakBlogListingsCache::run($webpage);
        TranslateWebsiteTexts::dispatchIfTranslated($webpage->website, $webpage);
        $this->expireUntilPublishGrant($webpage, Arr::get($modelData, 'publisher_id'));
        AskWebEditorsToReviewWebpage::make()->tickPublished($webpage);

        return $webpage;
    }

    /**
     * An edit grant given "until next publish" is spent by the publisher's own publish, so the page
     * locks itself again for that editor.
     */
    protected function expireUntilPublishGrant(Webpage $webpage, ?int $publisherId): void
    {
        if (!$webpage->isLocked() || !$publisherId) {
            return;
        }
        $lockData            = $webpage->lock_data;
        $lockData['editors'] = collect(Arr::get($lockData, 'editors', []))
            ->reject(fn (array $grant) => $grant['user_id'] == $publisherId && Arr::get($grant, 'until_publish'))
            ->values()->all();
        $webpage->update(['lock_data' => $lockData]);
    }

    public function rules(): array
    {
        $rules = [
            'comment' => ['sometimes', 'nullable', 'string', 'max:1024'],
            'layout'  => ['sometimes', 'required', 'array'],
        ];

        if (!$this->strict) {
            $rules['publisher_type'] = ['sometimes', Rule::in(['User'])];
            $rules['publisher_id']   = ['sometimes', 'required', 'integer'];
        }

        return $rules;
    }


    /**
     * Blog articles have their own workshop and can be scheduled, so they are published without the mobile check.
     */
    public function asController(Webpage $webpage, ActionRequest $request): Webpage
    {
        $shop = $webpage->website->shop;

        if ($shop->type == ShopTypeEnum::FULFILMENT) {
            $this->initialisationFromFulfilment($shop->fulfilment, $request);
        } else {
            $this->initialisationFromShop($shop, $request);
        }

        $mobileCheck = $webpage->type == WebpageTypeEnum::BLOG
            ? []
            : $this->validateMobileCheck($request, $shop, true, $this->draftChecksum($webpage->unpublishedSnapshot));

        return $this->handle($webpage, [...$this->validatedData, ...$mobileCheck]);
    }

    public function jsonResponse(Webpage $webpage): string
    {
        return "🚀";
    }

    public function action(Webpage $webpage, array $modelData, bool $strict = true): Webpage
    {
        $this->strict   = $strict;
        $this->asAction = true;
        $this->setRawAttributes($modelData);
        $validatedData = $this->validateAttributes();

        return $this->handle($webpage, $validatedData);
    }
}
