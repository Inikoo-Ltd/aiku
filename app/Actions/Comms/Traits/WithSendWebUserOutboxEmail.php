<?php

/*
 * Author: eka yudinata (https://github.com/ekayudinata)
 * Created: Wednesday, 4 Mar 2026 15:42:13 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, eka yudinata
 */

namespace App\Actions\Comms\Traits;

use App\Helpers\EmailTexts;
use App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Helpers\RightToLeft;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\Outbox;
use App\Models\CRM\WebUser;
use Sentry;

trait WithSendWebUserOutboxEmail
{
    use WithSendBulkEmails;

    /**
     * Common helper to send an outbox email to a WebUser using a specific outbox code.
     */
    protected function sendWebUserOutboxEmail(
        WebUser $webUser,
        OutboxCodeEnum $code,
        array $additionalData = [],
        string $unsubscribeUrl = '',
    ): DispatchedEmail|null {
        /** @var Outbox $outbox */
        $outbox = $webUser->website->shop->outboxes()->where('code', $code->value)->first();

        if (!$outbox) {
            return null;
        }

        if ($outbox->state != OutboxStateEnum::ACTIVE) {
            return null;
        }

        $emailHtmlBody = $outbox->emailOngoingRun->email->liveSnapshot->compiled_layout;
        if ($emailHtmlBody === null) {
            Sentry::captureMessage('Email live snapshot not found for outbox code: ' . $code->value . ' outbox id: ' . $outbox->id . '');
            return null;
        }



        $recipient = $webUser;
        $dispatchedEmail = StoreDispatchedEmail::run($outbox->emailOngoingRun, $recipient, [
            'outbox_id'     => $outbox->id,
            'email_address' => $recipient->email
        ]);
        $dispatchedEmail->refresh();

        $shop           = $outbox->shop;
        $previousLocale = app()->getLocale();
        $locale         = $webUser->customer ? EmailTexts::localeFor($webUser->customer, $outbox) : $shop->language->code;
        if ($locale !== $shop->language->code) {
            app()->setLocale($locale);
        }

        try {
            return $this->sendEmailWithMergeTags(
                dispatchedEmail: $dispatchedEmail,
                sender: $outbox->emailOngoingRun->sender(),
                subject: EmailTexts::inLocale($shop, $locale, $outbox->emailOngoingRun?->email?->subject),
                emailHtmlBody: RightToLeft::markEmail($locale, EmailTexts::inLocale($shop, $locale, $emailHtmlBody)),
                unsubscribeUrl: $unsubscribeUrl,
                additionalData: $additionalData,
                senderName: $outbox->emailOngoingRun->senderName()
            );
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
