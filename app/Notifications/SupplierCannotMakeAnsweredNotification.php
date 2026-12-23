<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Models\SupplyChain\SupplierProduct;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupplierCannotMakeAnsweredNotification extends Notification
{
    use SendsMailThroughSes;

    public bool $byEmail = true;

    public function __construct(public SupplierProduct $supplierProduct, public string $agentOrganisationSlug, public string $title, public string $body)
    {
    }

    public function via($notifiable): array
    {
        return $this->byEmail ? ['database', 'mail'] : ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title,
            'body'  => $this->body,
            'type'  => 'supplier_cannot_make_answered',
            'slug'  => (string) $this->supplierProduct->id,
            'route' => $this->route(),
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title)
            ->line($this->plainLine($this->body))
            ->action(__('Open the product'), route($this->route()['name'], $this->route()['parameters']))
            ->line(__('You get this email because you reported that this product can no longer be made.'));
    }

    private function route(): array
    {
        return [
            'name'       => 'grp.org.agent.org_supplier_products.show',
            'parameters' => [$this->agentOrganisationSlug, $this->supplierProduct->slug],
        ];
    }
}
