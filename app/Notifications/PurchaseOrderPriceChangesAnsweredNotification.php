<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class PurchaseOrderPriceChangesAnsweredNotification extends Notification
{
    use SendsMailThroughSes;

    public bool $byEmail = true;

    /**
     * @param Collection<int, PurchaseOrderTransaction> $transactions answered together, all with the same answer
     */
    public function __construct(public PurchaseOrder $purchaseOrder, public Collection $transactions, public string $agentOrganisationSlug)
    {
    }

    public function via($notifiable): array
    {
        return $this->byEmail ? ['database', 'mail'] : ['database'];
    }

    public function title(): string
    {
        return __(':reference: :count prices, :answer', [
            'reference' => $this->purchaseOrder->reference,
            'count'     => $this->transactions->count(),
            'answer'    => $this->transactions->first()->price_query_state->label(),
        ]);
    }

    public function body(): string
    {
        return $this->answeredBy().' '.implode(', ', $this->lines());
    }

    public function url(): string
    {
        return route($this->route()['name'], $this->route()['parameters']);
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title(),
            'body'  => $this->body(),
            'type'  => 'purchase_order_prices_answered',
            'slug'  => (string) $this->purchaseOrder->id,
            'route' => $this->route(),
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title())
            ->line($this->answeredBy())
            ->lines($this->lines())
            ->action(__('Open the order'), $this->url())
            ->line(__('You get this email because you asked about these prices.'));
    }

    private function answeredBy(): string
    {
        return __(':organisation answered. The line prices are now:', ['organisation' => $this->purchaseOrder->organisation->name]);
    }

    /**
     * @return array<int, string>
     */
    private function lines(): array
    {
        return $this->transactions
            ->map(fn (PurchaseOrderTransaction $transaction) => ($transaction->supplierProduct?->code ?? $transaction->orgStock?->code)
                .': '.trimDecimalZeros($transaction->unit_cost ?? $transaction->price_query_previous_unit_cost).' '.$transaction->currencyCodeIn($this->purchaseOrder))
            ->all();
    }

    private function route(): array
    {
        return [
            'name'       => 'grp.org.agent.purchase_orders.show',
            'parameters' => [$this->agentOrganisationSlug, $this->purchaseOrder->slug],
        ];
    }
}
