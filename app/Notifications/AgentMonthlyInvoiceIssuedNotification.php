<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Models\SupplyChain\AgentMonthlyInvoice;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AgentMonthlyInvoiceIssuedNotification extends Notification
{
    use SendsMailThroughSes;

    public bool $byEmail = true;

    /**
     * @param  array{name: string, parameters: array<int|string, mixed>}  $route
     */
    public function __construct(
        public AgentMonthlyInvoice $invoice,
        public string $amount,
        public string $pdf,
        public array $route
    ) {
    }

    public function via($notifiable): array
    {
        return $this->byEmail ? ['database', 'mail'] : ['database'];
    }

    public function title(): string
    {
        return __(':agent invoice :reference to :client: :amount', [
            'agent'     => $this->invoice->agent->code,
            'reference' => $this->invoice->reference,
            'client'    => $this->invoice->organisation->code,
            'amount'    => $this->amount,
        ]);
    }

    public function body(): string
    {
        return __('The :type invoice of :month. Once it is paid, mark it paid with the payment proof.', [
            'type'  => mb_strtolower($this->invoice->type->labels()[$this->invoice->type->value]),
            'month' => $this->invoice->month->format('F Y'),
        ]);
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title(),
            'body'  => $this->body(),
            'type'  => 'agent_monthly_invoice_issued',
            'slug'  => (string) $this->invoice->id,
            'route' => $this->route,
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title())
            ->line($this->title())
            ->line($this->body())
            ->action(__('Open the invoices'), route($this->route['name'], $this->route['parameters']))
            ->attachData($this->pdf, $this->invoice->reference.'.pdf', ['mime' => 'application/pdf'])
            ->line(__('You get this email because you pay or are copied on the money requests of this agent.'));
    }
}
