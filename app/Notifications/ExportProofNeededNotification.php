<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExportProofNeededNotification extends Notification
{
    use SendsMailThroughSes;

    public bool $byEmail = true;

    public function __construct(public Order $order, public Warehouse $warehouse)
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
            'type'  => 'export_proof_needed',
            'slug'  => 'export-proof-'.$this->order->id,
            'route' => $this->url(),
        ];
    }

    public function title(): string
    {
        return __('Order :reference left the UK with the customer\'s own courier', ['reference' => $this->order->reference]);
    }

    public function body(): string
    {
        return __(':customer, :country: zero-rated, so we need the proof of export (export declaration, CMR or air waybill) within 3 months.', [
            'customer' => $this->order->customer?->name ?? '',
            'country'  => $this->order->deliveryAddress?->country_code ?? '',
        ]);
    }

    public function url(): string
    {
        return route('grp.org.warehouses.show.dispatching.export_proof', [$this->order->organisation->slug, $this->warehouse->slug]);
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title())
            ->line($this->plainLine($this->body()))
            ->action(__('Open exports without proof'), $this->url());
    }
}
