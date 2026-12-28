<?php

/*
 * Author: eka yudinata (https://github.com/ekayudinata)
 * Created: Friday, 6 Mar 2026 16:05:01 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, eka yudinata
 */

namespace App\Actions\Comms\Email;

use App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail;
use App\Actions\Comms\Mailshot\InjectUtmToEmailLinks;
use App\Actions\Comms\Outbox\GetOutboxTestEmailData;
use App\Actions\Comms\TestEmailRecipient\StoreTestEmailRecipient;
use App\Actions\Comms\Traits\WithSendBulkEmails;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCommsEditAuthorisation;
use App\Helpers\RightToLeft;
use App\Models\Catalogue\Shop;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\EmailTemplate;
use App\Models\Comms\Mailshot;
use App\Models\Comms\Outbox;
use App\Models\Comms\TestEmailRecipient;
use App\Models\Fulfilment\Fulfilment;
use Lorisleiva\Actions\ActionRequest;

class SendTestEmail extends OrgAction
{
    use WithSendBulkEmails;
    use WithCommsEditAuthorisation;

    /**
     * @throws \Throwable
     */
    public function handle(Mailshot|Outbox|EmailTemplate $entity, array $modelData): ?DispatchedEmail
    {
        if ($entity instanceof Mailshot) {
            $parent     = $entity;
            $shop       = $entity->shop;
            $sender     = $entity->sender();
            $subject    = $entity->subject;
            $senderName = $entity->senderName();
            $modelData['preview_text'] = $entity->preview_text;
        } elseif ($entity instanceof Outbox) {
            $parent     = $entity->emailOngoingRun;
            $shop       = $entity->shop;
            $sender     = $entity->emailOngoingRun->sender();
            $subject    = $entity->emailOngoingRun->email->subject;
            $senderName = $entity->emailOngoingRun->senderName();
        } elseif ($entity instanceof EmailTemplate) {
            $parent     = $entity;
            $shop       = $entity->shop;
            $sender     = $entity->sender();
            $subject    = $entity->name;
            $senderName = $entity->senderName();
        } else {
            throw new \InvalidArgumentException('Invalid entity type');
        }


        $email = $modelData['email'];

        $testEmailRecipient = TestEmailRecipient::where('email', $email)->first();

        if (!$testEmailRecipient) {
            $testEmailRecipient = StoreTestEmailRecipient::make()->action($shop, [
                'name'  => 'Mr/Miss Tester',
                'email' => $email,
            ]);
        }


        $dispatchedEmail = StoreDispatchedEmail::run(
            parent: $parent,
            recipient: $testEmailRecipient,
            modelData: [
                'email_address' => $modelData['email'],
            ],
            isTest: true
        );

        $dispatchedEmail->refresh();

        $this->sendEmailWithMergeTags(
            dispatchedEmail: $dispatchedEmail,
            sender: $sender,
            subject: $subject,
            emailHtmlBody: RightToLeft::markEmail((string) $entity->shop?->language?->code, $entity instanceof Mailshot
                ? InjectUtmToEmailLinks::run($entity, $modelData['compiled_layout'])
                : $modelData['compiled_layout']),
            additionalData: $entity instanceof Outbox ? GetOutboxTestEmailData::run($entity) : [],
            senderName: $senderName,
            isTest: true,
            previewText: $modelData['preview_text'] ?? null
        );

        return $dispatchedEmail;
    }

    /**
     * @throws \Throwable
     */
    public function asController(Shop $shop, Mailshot $mailshot, ActionRequest $request): DispatchedEmail
    {
        $this->initialisationFromShop($mailshot->shop, $request);

        return $this->handle($mailshot, $this->validatedData);
    }

    public function rules(): array
    {
        return [
            'email'           => ['required', 'email'],
            'compiled_layout' => ['required', 'string'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function asControllerOutbox(Shop $shop, Outbox $outbox, ActionRequest $request): DispatchedEmail
    {
        $this->initialisationFromShop($outbox->shop ?? abort(404), $request);

        return $this->handle($outbox, $this->validatedData);
    }

    /**
     * @throws \Throwable
     * @noinspection PhpUnusedParameterInspection
     */
    public function asControllerFulfillment(Fulfilment $fulfilment, Outbox $outbox, ActionRequest $request): DispatchedEmail
    {
        $this->initialisationFromShop($outbox->shop ?? abort(404), $request);

        return $this->handle($outbox, $this->validatedData);
    }

    /**
     * @throws \Throwable
     * @noinspection PhpUnusedParameterInspection
     */
    public function asControllerTemplate(Shop $shop, EmailTemplate $emailTemplate, ActionRequest $request): DispatchedEmail
    {
        $this->initialisationFromShop($emailTemplate->shop ?? abort(403), $request);

        return $this->handle($emailTemplate, $this->validatedData);
    }
}
