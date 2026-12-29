<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Sept 2025 23:50:39 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Comms\Traits;

use App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Helpers\EmailTexts;
use App\Helpers\RightToLeft;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\Outbox;
use App\Models\CRM\Customer;
use Sentry;

trait WithSendCustomerOutboxEmail
{
    use WithSendBulkEmails;

    /**
     * Common helper to send an outbox email to a Customer using a specific outbox code.
     */
    protected function sendCustomerOutboxEmail(
        Customer $customer,
        OutboxCodeEnum $code,
        array $additionalData = [],
        string $unsubscribeUrl = '',
        ?string $passwordToken = null,
        ?string $invoiceUrl = null,
        array $attachments = []
    ): DispatchedEmail|null {
        if (!$customer->email) {
            return null;
        }

        /** @var Outbox $outbox */
        $outbox = $customer->shop->outboxes()->where('code', $code->value)->first();

        if (!$outbox) {
            return null;
        }

        if ($outbox->state != OutboxStateEnum::ACTIVE) {
            return null;
        }

        if (!$outbox->is_applicable) {
            return null;
        }

        $emailHtmlBody = $outbox->emailOngoingRun->email->liveSnapshot->compiled_layout;
        if ($emailHtmlBody === null) {
            Sentry::captureMessage('Email live snapshot not found for outbox code: '.$code->value.' outbox id: '.$outbox->id);

            return null;
        }

        $dispatchedEmail = StoreDispatchedEmail::run($outbox->emailOngoingRun, $customer, [
            'outbox_id'     => $outbox->id,
            'email_address' => $customer->email,
        ]);
        $dispatchedEmail->refresh();

        $previousLocale = app()->getLocale();
        $locale         = EmailTexts::localeFor($customer, $outbox);
        if ($locale !== $customer->shop->language->code) {
            app()->setLocale($locale);
        }

        try {
            return $this->sendEmailWithMergeTags(
                $dispatchedEmail,
                $outbox->emailOngoingRun->sender(),
                EmailTexts::inLocale($customer->shop, $locale, $outbox->emailOngoingRun?->email?->subject),
                RightToLeft::markEmail($locale, EmailTexts::inLocale($customer->shop, $locale, $emailHtmlBody)),
                $unsubscribeUrl,
                $passwordToken,
                $invoiceUrl,
                $additionalData,
                senderName: $outbox->emailOngoingRun->senderName(),
                attachments: $attachments
            );
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
