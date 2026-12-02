<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Tue, 30 Aug 2022 13:05:43 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia F
 */

namespace App\Actions\Comms\Email;

use App\Actions\Accounting\Invoice\WithInvoicesExport;
use App\Helpers\EmailTexts;
use App\Actions\Comms\Traits\WithOrderingCustomerNotification;
use App\Actions\Comms\Traits\WithSendBulkEmails;
use App\Actions\OrgAction;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Models\Accounting\Invoice;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\Email;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Traits\Authorisations\WithInvoiceEditAuthorisation;

class SendInvoiceToFulfilmentCustomerEmail extends OrgAction
{
    use WithActionUpdate;
    use WithNoStrictRules;
    use WithSendBulkEmails;
    use WithOrderingCustomerNotification;
    use WithInvoiceEditAuthorisation;
    use WithInvoicesExport;

    private Email $email;

    public static function dispatchWhenFinished(Invoice $invoice): void
    {
        if ($invoice->shop->type == ShopTypeEnum::FULFILMENT && !$invoice->in_process) {
            static::dispatch($invoice)->afterCommit();
        }
    }

    public function handle(Invoice $invoice): ?DispatchedEmail
    {
        if ($invoice->shop->type != ShopTypeEnum::FULFILMENT || !$invoice->customer->email) {
            return null;
        }

        $pdf = $this->getInvoicePdfContent($invoice);

        list($emailHtmlBody, $dispatchedEmail) = $this->getEmailBody($invoice->customer, OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER);
        if (!$emailHtmlBody) {
            return null;
        }
        $outbox = $dispatchedEmail->outbox;

        $subject = EmailTexts::inCurrentLocale($outbox->shop, $outbox->emailOngoingRun?->email?->subject);

        if ($subject) {
            $subject = str_replace('[Invoice Number]', $invoice->reference, $subject);
        }

        $additionalData = [
            "customer_name" => $invoice->customer->name
        ];
        return $this->sendEmailWithMergeTags(
            $dispatchedEmail,
            $outbox->emailOngoingRun->sender(),
            $subject,
            $emailHtmlBody,
            invoiceUrl: $this->getInvoiceLink($invoice),
            senderName: $outbox->emailOngoingRun->senderName(),
            additionalData: $additionalData,
            attachments: [['content' => $pdf, 'filename' => $invoice->slug.'.pdf']]
        );
    }

    public function asController(Invoice $invoice, ActionRequest $request): ?DispatchedEmail
    {
        $this->initialisationFromShop($invoice->shop, $request);

        return $this->handle($invoice);
    }
}
