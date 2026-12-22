<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 10 Dec 2024 22:58:59 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Actions\Comms\Email\StoreEmail;
use App\Actions\Comms\EmailOngoingRun\StoreEmailOngoingRun;
use App\Actions\Comms\EmailOngoingRun\UpdateEmailOngoingRun;
use App\Actions\Comms\Outbox\UpdateOutbox;
use App\Actions\Helpers\Snapshot\StoreEmailSnapshot;
use App\Actions\Helpers\Snapshot\UpdateSnapshot;
use App\Enums\Comms\Email\EmailBuilderEnum;
use App\Enums\Comms\EmailOngoingRun\EmailOngoingRunStatusEnum;
use App\Enums\Comms\EmailTemplate\EmailTemplateBuilderEnum;
use App\Enums\Comms\EmailTemplate\EmailTemplateStateEnum;
use App\Enums\Comms\Outbox\OutboxBuilderEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Enums\Helpers\Snapshot\SnapshotStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\EmailOngoingRun;
use App\Models\Comms\EmailTemplate;
use App\Models\Comms\Outbox;
use App\Models\Comms\Mailshot;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

trait WithOutboxBuilder
{
    public function getDefaultBuilder(OutboxCodeEnum $case, Organisation|Shop|Fulfilment|Website $model): ?OutboxBuilderEnum
    {
        $builder = $case->defaultBuilder();
        if (!$builder && $case != OutboxCodeEnum::TEST) {
            $builder = Arr::get(
                $model->group->settings,
                'default_outbox_builder',
                config('app.default_outbox_builder')
            );
        }

        if (is_string($builder)) {
            match ($builder) {
                'unlayer' => $builder = OutboxBuilderEnum::UNLAYER,
                'beefree' => $builder = OutboxBuilderEnum::BEEFREE,
                default => null
            };
        }

        return $builder;
    }

    /**
     * @throws \Throwable
     */
    public function setEmailOngoingRuns(Outbox $outbox, OutboxCodeEnum $case, Organisation|Shop|Fulfilment|Website $model): void
    {
        if ($outbox->model_type == 'EmailOngoingRun') {
            $emailOngoingRun = $this->addEmailOngoingRunToOutbox($case, $outbox);

            $emailTemplate = EmailTemplate::where('state', EmailTemplateStateEnum::ACTIVE)
                ->when(
                    $case->defaultBuilder() && $case->defaultBuilder() !== OutboxBuilderEnum::BLADE,
                    fn ($query) => $query->where('builder', '!=', EmailTemplateBuilderEnum::BLADE)
                )
                ->whereJsonContains('data->outboxes', $outbox->code)->first();


            if ($emailTemplate) {
                if (!$emailOngoingRun->email) {
                    $this->createEmail($model, $case, $emailOngoingRun, $emailTemplate, $outbox);
                } elseif ($emailOngoingRun->email->builder == EmailBuilderEnum::BLADE) {
                    if ($emailTemplate->builder !== EmailTemplateBuilderEnum::BLADE) {
                        $this->switchBladeEmailToEditableTemplate($outbox, $emailOngoingRun, $emailTemplate);
                    } elseif ($emailOngoingRun->email->liveSnapshot->layout != $emailTemplate->layout) {
                        $this->createSnapshot($emailOngoingRun, $emailTemplate);
                    }
                    if (!($case->requiresDaysAfter() && $outbox->days_after === null)
                        && !($case->requiresInterval() && $outbox->interval === null)) {
                        UpdateOutbox::make()->action(
                            $outbox,
                            [
                                'state' => OutboxStateEnum::ACTIVE
                            ]
                        );
                    }
                }
            }
        }
    }

    /**
     * @throws \Throwable
     */
    protected function createSnapshot(EmailOngoingRun $emailOngoingRun, EmailTemplate $emailTemplate): void
    {
        $liveSnapShot = DB::transaction(function () use ($emailOngoingRun, $emailTemplate) {
            $currentSnapshot = $emailOngoingRun->email->liveSnapshot;

            $snapshotData = [
                'builder'      => $emailTemplate->builder->value,
                'layout'       => $emailTemplate->layout,
                'first_commit' => true,
                'recyclable'   => false,
                'state'        => SnapshotStateEnum::LIVE,
                'published_at' => now()
            ];
            $liveSnapShot = StoreEmailSnapshot::make()->action(
                $emailOngoingRun->email,
                $snapshotData,
                strict: false
            );


            UpdateSnapshot::make()->action(
                $currentSnapshot,
                [
                    'state'           => SnapshotStateEnum::HISTORIC,
                    'published_until' => now()
                ]
            );

            return $liveSnapShot;
        });


        $emailOngoingRun->email->update(
            [
                'live_snapshot_id' => $liveSnapShot->id,
            ]
        );
    }

    /**
     * An outbox whose seeded template moved from blade to a drag and drop builder takes the new
     * layout as both its draft and its live version, so staff can edit it in the workshop. The
     * live version has no compiled HTML until it is published, and the sender falls back meanwhile.
     *
     * @throws \Throwable
     */
    protected function switchBladeEmailToEditableTemplate(Outbox $outbox, EmailOngoingRun $emailOngoingRun, EmailTemplate $emailTemplate): void
    {
        DB::transaction(function () use ($outbox, $emailOngoingRun, $emailTemplate) {
            $email           = $emailOngoingRun->email;
            $currentSnapshot = $email->liveSnapshot;

            $snapshotData = [
                'builder'      => $emailTemplate->builder->value,
                'layout'       => $emailTemplate->layout,
                'first_commit' => true,
                'recyclable'   => false,
            ];

            $unpublishedSnapshot = StoreEmailSnapshot::make()->action(
                $email,
                [...$snapshotData, 'state' => SnapshotStateEnum::UNPUBLISHED],
                strict: false
            );
            $liveSnapshot = StoreEmailSnapshot::make()->action(
                $email,
                [...$snapshotData, 'state' => SnapshotStateEnum::LIVE, 'published_at' => now()],
                strict: false
            );

            if ($currentSnapshot) {
                UpdateSnapshot::make()->action(
                    $currentSnapshot,
                    [
                        'state'           => SnapshotStateEnum::HISTORIC,
                        'published_until' => now()
                    ]
                );
            }

            $email->update([
                'builder'                 => EmailBuilderEnum::from($emailTemplate->builder->value),
                'unpublished_snapshot_id' => $unpublishedSnapshot->id,
                'live_snapshot_id'        => $liveSnapshot->id,
            ]);

            $outbox->update([
                'builder' => OutboxBuilderEnum::from($emailTemplate->builder->value),
            ]);
        });
    }

    /**
     * @throws \Throwable
     */
    protected function createEmail(Organisation|Shop|Fulfilment|Website $model, OutboxCodeEnum $case, EmailOngoingRun $emailOngoingRun, EmailTemplate $emailTemplate, Outbox $outbox): void
    {
        $email = StoreEmail::make()->action(
            $emailOngoingRun,
            $emailTemplate,
            modelData: [
                'subject'               => $case->label(),
                'snapshot_state'        => SnapshotStateEnum::LIVE,
                'snapshot_published_at' => $model->created_at,
                'snapshot_recyclable'   => false,
                'snapshot_first_commit' => true,
                'builder'               => match ($this->getDefaultBuilder($case, $model)) {
                    OutboxBuilderEnum::UNLAYER => EmailBuilderEnum::UNLAYER,
                    OutboxBuilderEnum::BEEFREE => EmailBuilderEnum::BEEFREE,
                    OutboxBuilderEnum::BLADE => EmailBuilderEnum::BLADE,
                    default => null
                }
            ],
            strict: false
        );

        UpdateEmailOngoingRun::make()->action(
            $emailOngoingRun,
            [
                'email_id' => $email->id,
                'status'   => EmailOngoingRunStatusEnum::ACTIVE
            ]
        );

        UpdateOutbox::make()->action(
            $outbox,
            [
                'model_id' => $emailOngoingRun->id
            ]
        );
    }


    /**
     * @throws \Throwable
     */
    protected function addEmailOngoingRunToOutbox(OutboxCodeEnum $case, Outbox $outbox): EmailOngoingRun
    {
        if (!$outbox->emailOngoingRun) {
            $emailOngoingRun = EmailOngoingRun::where('outbox_id', $outbox->id)->first();
            if (!$emailOngoingRun) {
                $emailOngoingRun = StoreEmailOngoingRun::make()->action(
                    $outbox,
                    [
                        'type' => $case->emailOngoingRunType(),
                    ]
                );
            }
        } else {
            $emailOngoingRun = $outbox->emailOngoingRun;
        }

        $outbox->update(
            [
                'model_id' => $emailOngoingRun->id,
            ]
        );

        return $emailOngoingRun;
    }

    /**
     * @throws \Throwable
     * NOTE: Make sure the model parameters
     */
    protected function createMailShotEmail(Organisation|Shop|Fulfilment|Website $model, OutboxCodeEnum $case, Mailshot $mailshot, Outbox $outbox): void
    {

        $emailTemplate = EmailTemplate::where('state', EmailTemplateStateEnum::ACTIVE)
        ->where('builder', EmailTemplateBuilderEnum::BEEFREE)
        ->whereJsonContains('data->outboxes', $outbox->code)->first();

        if ($emailTemplate) {
            StoreEmail::make()->action(
                $mailshot,
                $emailTemplate,
                modelData: [
                'subject'               => $mailshot->subject ?? $case->label(),
                'snapshot_state'        => SnapshotStateEnum::LIVE,
                'snapshot_published_at' => $model->created_at,
                'snapshot_recyclable'   => false,
                'snapshot_first_commit' => true,
                'builder'               => match ($this->getDefaultBuilder($case, $model)) {
                    OutboxBuilderEnum::BEEFREE => EmailBuilderEnum::BEEFREE,
                    OutboxBuilderEnum::BLADE => EmailBuilderEnum::BLADE,
                    default => null
                }
            ],
                strict: false
            );

            UpdateOutbox::make()->action(
                $outbox,
                [
                    'state'    => OutboxStateEnum::ACTIVE
                ]
            );
        }
    }


}
