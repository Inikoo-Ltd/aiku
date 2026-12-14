<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\PurchaseOrder;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * A supplier was archived or unarchived: one notice per person, opening the supplier in their own organisation and
 * listing the draft purchase orders the archive cancelled in their organisations.
 */
class SupplierArchiveNotification extends Notification
{
    use SendsMailThroughSes;

    public bool $byEmail = true;

    /**
     * @param Collection<int, PurchaseOrder> $cancelledPurchaseOrders with their organisation loaded
     * @param string $mailIntro the body without the cancelled drafts, which the email lists as links
     */
    public function __construct(public OrgSupplier $orgSupplier, public bool $archived, public string $title, public string $body, public Collection $cancelledPurchaseOrders, public string $mailIntro)
    {
    }

    public function via($notifiable): array
    {
        return $this->byEmail ? ['database', 'mail'] : ['database'];
    }

    public function url(): string
    {
        return route($this->route()['name'], $this->route()['parameters']);
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title,
            'body'  => $this->body,
            'type'  => $this->archived ? 'supplier_archived' : 'supplier_unarchived',
            'slug'  => (string) $this->orgSupplier->supplier_id,
            'route' => $this->route(),
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        $message = $this->newMailMessage()
            ->subject($this->title)
            ->line($this->plainLine($this->mailIntro));

        if ($this->cancelledPurchaseOrders->isNotEmpty()) {
            $message->line(__('Draft purchase orders cancelled:'));
            foreach ($this->cancelledPurchaseOrders as $purchaseOrder) {
                $url = route('grp.org.procurement.purchase_orders.show', [$purchaseOrder->organisation->slug, $purchaseOrder->slug]);
                $message->line("[$purchaseOrder->reference]($url) ({$purchaseOrder->organisation->code})");
            }
        }

        return $message
            ->action(__('Open the supplier'), $this->url())
            ->line(__('You get this email because you buy from this supplier or lead purchasing in :organisation.', ['organisation' => $this->orgSupplier->organisation->name]));
    }

    /**
     * @return array{name: string, parameters: array<int, string>}
     */
    private function route(): array
    {
        return [
            'name'       => 'grp.org.procurement.org_suppliers.show',
            'parameters' => [$this->orgSupplier->organisation->slug, $this->orgSupplier->slug],
        ];
    }
}
