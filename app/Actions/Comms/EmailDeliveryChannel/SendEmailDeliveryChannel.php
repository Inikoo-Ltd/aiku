<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 19 Dec 2024 18:08:10 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Comms\EmailDeliveryChannel;

use App\Actions\Comms\DispatchedEmail\Hydrators\DispatchedEmailHydrateProspect;
use App\Actions\Comms\EmailBulkRun\Hydrators\EmailBulkRunHydrateCumulativeDispatchedEmails;
use App\Actions\Comms\EmailBulkRun\Hydrators\EmailBulkRunHydrateDispatchedEmails;
use App\Actions\Comms\EmailBulkRun\UpdateEmailBulkRunSentState;
use App\Actions\Comms\Mailshot\GetHtmlLayout;
use App\Actions\Comms\Mailshot\Hydrators\MailshotHydrateDispatchedEmails;
use App\Actions\Comms\Mailshot\InjectUtmToEmailLinks;
use App\Actions\Comms\Mailshot\UpdateMailshotSentState;
use App\Actions\Comms\Traits\WithSendBulkEmails;
use App\Actions\CRM\Prospect\Mailshots\ProspectHydrateDispatchedEmails;
use App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum;
use App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum;
use App\Enums\Comms\EmailDeliveryChannel\EmailDeliveryChannelStateEnum;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Enums\Comms\Outbox\OutboxBuilderEnum;
use App\Helpers\RightToLeft;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\EmailBulkRun;
use App\Models\Comms\EmailBulkRunRecipient;
use App\Models\Comms\EmailDeliveryChannel;
use App\Models\Comms\Mailshot;
use App\Models\Comms\MailshotRecipient;
use App\Models\CRM\Prospect;
use App\Models\Discounts\Offer;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class SendEmailDeliveryChannel
{
    use AsAction;
    use WithSendBulkEmails;

    public string $jobQueue = 'ses-send';

    public function handle(int $emailDeliveryChannelId, bool $runOnlyInReady = true): void
    {
        $emailDeliveryChannel = EmailDeliveryChannel::find($emailDeliveryChannelId);
        if (!$emailDeliveryChannel) {
            return;
        }

        if ($runOnlyInReady && ($emailDeliveryChannel->state != EmailDeliveryChannelStateEnum::READY)) {
            return;
        }

        /** @var Mailshot|EmailBulkRun $model */
        $model = $emailDeliveryChannel->model;

        try {
            $locale = $model->shop->language->code;
            app()->setLocale($locale);
        } catch (Exception) {
            //
        }

        $emailHtmlBody = GetHtmlLayout::run($model);

        if ($model instanceof EmailBulkRun) {
            if ($model->outbox->builder == OutboxBuilderEnum::BLADE) {
                $outbox = $model->outbox;
                $emailHtmlBody = Arr::get($outbox->emailOngoingRun?->email?->liveSnapshot?->layout, 'blade_template');
            }
        }

        if ($model instanceof Mailshot) {
            $emailHtmlBody = InjectUtmToEmailLinks::run($model, $emailHtmlBody);
        }

        if ($model->requiresUnsubscribeLink()) {
            $emailHtmlBody = EnsureEmailHasUnsubscribeLink::run($emailHtmlBody);
        }

        $emailHtmlBody = RightToLeft::markEmail((string) ($locale ?? ''), $emailHtmlBody);

        if ($emailDeliveryChannel->state == EmailDeliveryChannelStateEnum::READY) {
            UpdateEmailDeliveryChannel::run(
                $emailDeliveryChannel,
                [
                    'start_sending_at' => now(),
                    'state'            => EmailDeliveryChannelStateEnum::SENDING
                ]
            );
        }

        $voucherOffer = $model instanceof Mailshot ? $this->getRecipeVoucherOffer($model) : null;

        /** @var EmailBulkRunRecipient|MailshotRecipient $recipient */
        foreach ($model->recipients()->where('channel', $emailDeliveryChannel->id)->get() as $recipient) {
            /** @var DispatchedEmail $dispatchedEmail */
            $dispatchedEmail = $recipient->dispatchedEmail;

            if ($dispatchedEmail->state != DispatchedEmailStateEnum::READY) {
                continue;
            }

            if ($this->isModelStopped($model)) {
                UpdateEmailDeliveryChannel::run(
                    $emailDeliveryChannel,
                    [
                        'state' => EmailDeliveryChannelStateEnum::STOPPED
                    ]
                );

                return;
            }


            $encryptedDispatchedEmailID = Crypt::encryptString($dispatchedEmail->id);


            // Send redirect URL
            $unsubscribeUrl = route('grp.redirect_unsubscribe', $encryptedDispatchedEmailID);

            // Add tag parameter based on recipient type
            $tag = match ($recipient->recipient_type) {
                'Customer' => 'customer',
                'Prospect' => 'prospect',
                'SupplierPortalContact' => 'supplier',
                default => null
            };

            if ($tag) {
                $unsubscribeUrl .= '?tag='.$tag;
            }

            $subject = ($model instanceof EmailBulkRun) ? $model->outbox->emailOngoingRun->email->subject : $model->subject;

            $previewText = ($model instanceof Mailshot && $model->preview_text) ? $model->preview_text : null;

            $additionalData = $dispatchedEmail->data['additional_data'] ?? [];

            if ($recipient->recipient_name) {
                $additionalData['customer_name'] = $recipient->recipient_name;
            } elseif ($recipient->recipient_type == 'Customer') {
                $recipientData = DB::connection('aiku_no_sticky')->table('customers')->select('name')->where('id', $recipient->recipient_id)->first();
                if ($recipientData) {
                    $additionalData['customer_name'] = $recipientData->name;
                }
            } elseif ($recipient->recipient_type == 'Prospect') {
                $recipientData = DB::connection('aiku_no_sticky')->table('prospects')->select('name')->where('id', $recipient->recipient_id)->first();
                if ($recipientData) {
                    $additionalData['customer_name'] = $recipientData->name;
                }
            }


            if ($voucherOffer && $recipient->recipient_type == 'Customer') {
                $additionalData = array_merge($additionalData, $this->getVoucherMergeData($voucherOffer, $recipient->recipient_id));
            }

            $dispatchedEmail = $this->sendEmailWithMergeTags(
                $dispatchedEmail,
                $model->sender(),
                $subject,
                $emailHtmlBody,
                $unsubscribeUrl,
                additionalData: $additionalData,
                senderName: $model->senderName(),
                previewText: $previewText
            );

            if ($recipient->recipient_type === class_basename(Prospect::class)) {
                DispatchedEmailHydrateProspect::dispatch($dispatchedEmail->id)->delay(now()->addSeconds());
                ProspectHydrateDispatchedEmails::dispatch($recipient->recipient_id)->delay(now()->addSeconds());
            }
        }


        UpdateEmailDeliveryChannel::run(
            $emailDeliveryChannel,
            [
                'sent_at' => now(),
                'state'   => EmailDeliveryChannelStateEnum::SENT
            ]
        );
        $model->refresh();

        if ($model instanceof Mailshot) {
            MailshotHydrateDispatchedEmails::dispatch($model->id)->delay(now()->addSeconds(5));
            UpdateMailshotSentState::run($model);
        } elseif ($model instanceof EmailBulkRun) {
            EmailBulkRunHydrateCumulativeDispatchedEmails::run($model, DispatchedEmailStateEnum::SENT);
            EmailBulkRunHydrateDispatchedEmails::dispatch($model->id)->delay(now()->addSeconds(5));
            UpdateEmailBulkRunSentState::run($model);
        }
    }

    private function getRecipeVoucherOffer(Mailshot $mailshot): ?Offer
    {
        $offerId = data_get($mailshot->recipients_recipe, 'voucher_recipients.value');

        return $offerId ? Offer::find($offerId) : null;
    }

    /**
     * @return array{voucher: string, voucher_end_date: string|null}
     */
    private function getVoucherMergeData(Offer $offer, int $customerId): array
    {
        $customerCode = DB::connection('aiku_no_sticky')->table('offer_has_customers')
            ->where('offer_id', $offer->id)
            ->where('customer_id', $customerId)
            ->value('code');

        return [
            'voucher'          => $customerCode ?? $offer->code,
            'voucher_end_date' => $offer->end_at?->copy()->subSecond()->setTimezone($offer->shop->timezoneName())->toFormattedDateString(),
        ];
    }

    /**
     * Reads only the state column, so a stop pressed mid-send halts the next recipient without
     * reloading the model and its shop, email and outbox once per recipient. A row deleted mid-send
     * counts as stopped, as the refresh it replaces failed the job instead of sending on.
     */
    private function isModelStopped(Mailshot|EmailBulkRun $model): bool
    {
        $stoppedState = $model instanceof Mailshot ? MailshotStateEnum::STOPPED : EmailBulkRunStateEnum::STOPPED;

        return in_array($model->newQueryWithoutScopes()->whereKey($model->getKey())->value('state'), [$stoppedState, null], true);
    }


    public string $commandSignature = 'mailshot:send-channel {channel?}';


    public function asCommand(Command $command): int
    {
        if ($command->argument('channel')) {
            $emailDeliveryChannel = EmailDeliveryChannel::findOrFail($command->argument('channel'));
            $this->handle($emailDeliveryChannel->id, false);

            return 0;
        }

        /** @var EmailDeliveryChannel $emailDeliveryChannel */
        foreach (EmailDeliveryChannel::where('state', EmailDeliveryChannelStateEnum::READY)->get() as $emailDeliveryChannel) {
            SendEmailDeliveryChannel::dispatch($emailDeliveryChannel->id);
        }

        return 0;
    }
}
