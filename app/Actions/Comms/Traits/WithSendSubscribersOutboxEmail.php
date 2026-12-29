<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 28 Sept 2025 01:05:52 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

/*
 * Author: Junie (JetBrains Autonomous Programmer)
 * Created: Sun, 28 Sep 2025 01:06:00 Local Time
 */

namespace App\Actions\Comms\Traits;

use App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail;
use App\Actions\Comms\ExternalSubscriberEmailRecipient\StoreExternalSubscriberEmailRecipient;
use App\Enums\Comms\Outbox\OutboxBuilderEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Helpers\RightToLeft;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\Outbox;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

trait WithSendSubscribersOutboxEmail
{
    use WithSendBulkEmails;

    /**
     * Send an outbox email to all subscribed users of the given Outbox.
     *
     * This encapsulates the repeated pattern:
     * - iterate outbox->subscribedUsers
     * - resolve recipient (linked user vs subscriber record)
     * - create DispatchedEmail
     * - choose email HTML body depending on builder
     * - send using sendEmailWithMergeTags
     */
    protected function sendOutboxEmailToSubscribers(
        ?Outbox $outbox,
        array $additionalData = [],
        string $unsubscribeUrl = '',
        ?string $passwordToken = null,
        ?string $invoiceUrl = null
    ): void {
        if (!$outbox) {
            Log::warning('Outbox not found, subscribers email not sent', ['caller' => static::class]);

            return;
        }

        $subscribedUsers = $outbox->subscribedUsers ?? [];

        if ($outbox->state != OutboxStateEnum::ACTIVE) {
            return;
        }

        if (!$outbox->is_applicable) {
            return;
        }

        foreach ($subscribedUsers as $subscribedUser) {
            if ($subscribedUser->user) {
                $recipient = $subscribedUser->user;
            } else {
                $externalSubscriberEmailRecipient = group()->externalSubscriberEmailRecipients()->where('email', $subscribedUser->external_email)->first();

                if (!$externalSubscriberEmailRecipient) {
                    $externalSubscriberEmailRecipient = StoreExternalSubscriberEmailRecipient::make()->action(group(), [
                        'name'  => 'Who appropriate',
                        'email' => $subscribedUser->external_email,
                    ]);
                }
                $recipient = $externalSubscriberEmailRecipient;
            }


            if (!$recipient->email) {
                continue;
            }

            /** @var DispatchedEmail $dispatchedEmail */
            $dispatchedEmail = StoreDispatchedEmail::run($outbox->emailOngoingRun, $recipient, [
                'outbox_id'     => $outbox->id,
                'email_address' => $recipient->email,
            ]);
            $dispatchedEmail->refresh();

            if ($outbox->builder == OutboxBuilderEnum::BLADE) {
                $emailHtmlBody = Arr::get($outbox->emailOngoingRun?->email?->liveSnapshot?->layout, 'blade_template');
            } else {
                $emailHtmlBody = $outbox->emailOngoingRun?->email?->liveSnapshot?->compiled_layout;
            }

            $this->sendEmailWithMergeTags(
                $dispatchedEmail,
                $outbox->emailOngoingRun->sender(),
                $outbox->emailOngoingRun?->email?->subject,
                RightToLeft::markEmail((string) $outbox->shop?->language?->code, $emailHtmlBody),
                $unsubscribeUrl,
                $passwordToken,
                $invoiceUrl,
                $additionalData,
                $outbox->emailOngoingRun->senderName(),
            );
        }
    }
}
