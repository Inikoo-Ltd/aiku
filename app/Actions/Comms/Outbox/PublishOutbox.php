<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 19 Nov 2024 11:09:35 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Comms\Outbox;

use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateOutboxes;
use App\Actions\Helpers\Deployment\StoreDeployment;
use App\Actions\Helpers\Snapshot\StoreEmailSnapshot;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateOutboxes;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateOutboxes;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Enums\Helpers\Snapshot\SnapshotStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\Outbox;
use App\Models\Helpers\Snapshot;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Traits\Authorisations\WithCommsEditAuthorisation;
use App\Actions\Helpers\Video\VimeoVideos;

class PublishOutbox extends OrgAction
{
    use WithActionUpdate;
    use WithCommsEditAuthorisation;

    public function handle(Outbox $outbox, array $modelData): Outbox
    {
        if ($outbox->code->requiresDaysAfter() && $outbox->days_after === null) {
            throw ValidationException::withMessages([
                'days_after' => __('Set "days after" before activating this outbox, otherwise it will never send.')
            ]);
        }

        if ($outbox->code->requiresInterval() && $outbox->interval === null) {
            throw ValidationException::withMessages([
                'interval' => __('Set the reminder interval before activating this outbox, otherwise it will never send.')
            ]);
        }

        $email               = $outbox->emailOngoingRun->email;
        $unpublishedSnapshot = $email->unpublishedSnapshot;

        /** @var Snapshot $snapshot */
        $snapshot = StoreEmailSnapshot::run(
            $email,
            [
                'builder'         => $unpublishedSnapshot->builder,
                'state'           => SnapshotStateEnum::LIVE,
                'published_at'    => now(),
                'layout'          => Arr::get($modelData, 'layout'),
                'compiled_layout' => Arr::get($modelData, 'compiled_layout'),
                'first_commit'    => false,
                'comment'         => Arr::get($modelData, 'comment'),
                'publisher_id'    => Arr::get($modelData, 'publisher_id'),
                'publisher_type'  => Arr::get($modelData, 'publisher_type'),
            ]
        );

        // update the unpublished layout
        $updateData = [
            'layout' => Arr::get($modelData, 'layout'),
        ];
        $this->update($unpublishedSnapshot, $updateData);


        StoreDeployment::run(
            $email,
            [
                'snapshot_id'    => $snapshot->id,
                'publisher_id'   => Arr::get($modelData, 'publisher_id'),
                'publisher_type' => Arr::get($modelData, 'publisher_type'),
            ]
        );

        $updateData = [
            'live_snapshot_id' => $snapshot->id
        ];

        $this->update($email, $updateData);

        $outbox = $this->update($outbox, [
            'state' => OutboxStateEnum::ACTIVE
        ]);

        GroupHydrateOutboxes::dispatch($outbox->group);
        OrganisationHydrateOutboxes::dispatch($outbox->organisation);
        if ($outbox->shop_id) {
            ShopHydrateOutboxes::dispatch($outbox->shop);
            TranslateEmailTexts::dispatchIfTranslated($outbox->shop, $outbox);
        }

        return $outbox;
    }

    public function rules(): array
    {
        return [
            'comment'         => ['sometimes', 'nullable', 'string'],
            'layout'          => ['required'],
            'compiled_layout' => ['required', 'string']
        ];
    }

    public function action(Outbox $outbox, array $modelData, int $hydratorsDelay = 0): Outbox
    {
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisationFromShop($outbox->shop, $modelData);

        return $this->handle($outbox, $this->validatedData);
    }


    public function asController(Shop $shop, Outbox $outbox, ActionRequest $request): Outbox
    {
        $this->initialisationFromShop($outbox->shop, $request);
        VimeoVideos::rejectNew([$outbox->emailOngoingRun?->email?->unpublishedSnapshot?->layout, $outbox->emailOngoingRun?->email?->liveSnapshot?->layout], Arr::get($this->validatedData, 'layout'), 'layout');

        return $this->handle($outbox, $this->validatedData);
    }
}
