<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 22 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Models\Accounting\InvoiceEInvoiceTransmission;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EInvoiceProblemNotification extends Notification
{
    use SendsMailThroughSes;

    public bool $byEmail = true;

    public function __construct(public InvoiceEInvoiceTransmission $transmission)
    {
    }

    public function via($notifiable): array
    {
        return $this->byEmail ? ['database', 'mail'] : ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title(),
            'body'  => $this->body(),
            'type'  => 'e_invoice_problem',
            'slug'  => 'e-invoice-'.$this->transmission->id,
            'route' => $this->url(),
        ];
    }

    public function title(): string
    {
        $reference = $this->transmission->invoice->reference;

        if ($this->transmission->isCustomerNotOnPeppol()) {
            return __('E-invoice :reference was not delivered: the customer is not on Peppol yet', ['reference' => $reference]);
        }

        return match ($this->transmission->status) {
            InvoiceEInvoiceTransmission::NOT_BUILT => __('E-invoice :reference was not sent: it needs fixing', ['reference' => $reference]),
            'REJECTED'                             => __('The customer refused e-invoice :reference', ['reference' => $reference]),
            'INVALID'                              => __('E-invoice :reference was refused as invalid', ['reference' => $reference]),
            'FAILED'                               => __('E-invoice :reference could not be delivered', ['reference' => $reference]),
            InvoiceEInvoiceTransmission::QUEUED    => __('E-invoice :reference could not be sent yet', ['reference' => $reference]),
            default                                => __('E-invoice :reference is not delivered yet', ['reference' => $reference]),
        };
    }

    public function body(): string
    {
        return $this->transmission->errorMessage() ?: __('Status: :status', ['status' => $this->transmission->status]);
    }

    public function url(): string
    {
        $invoice = $this->transmission->invoice;

        return $invoice->type === InvoiceTypeEnum::REFUND
            ? route('grp.org.accounting.refunds.show', [$invoice->organisation->slug, $invoice->slug])
            : route('grp.org.accounting.invoices.show', [$invoice->organisation->slug, $invoice->slug]);
    }

    public function toMail($notifiable): MailMessage
    {
        $message = $this->newMailMessage()
            ->subject($this->title())
            ->line($this->plainLine($this->body()));

        if ($this->transmission->isCustomerNotOnPeppol()) {
            $customer = $this->transmission->invoice->customer_name ?: __('The customer');
            $message
                ->line($this->plainLine(__('Customer: :customer', ['customer' => $customer])))
                ->line(__('Peppol is the network e-invoices travel on. This customer cannot receive e-invoices until they register with a Peppol provider.'))
                ->line(__('What to do: check that their DIČ or Peppol ID is correct. If it is, ask them to register. Once they have, open the invoice and press Send again. Aiku does not send it again by itself.'));
        }

        return $message->action(__('Open the invoice'), $this->url());
    }
}
