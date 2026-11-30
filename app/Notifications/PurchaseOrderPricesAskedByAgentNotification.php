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

class PurchaseOrderPricesAskedByAgentNotification extends Notification
{
    use SendsMailThroughSes;

    public bool $byEmail = true;

    /**
     * @param Collection<int, PurchaseOrderTransaction> $transactions
     */
    public function __construct(public PurchaseOrder $purchaseOrder, public Collection $transactions)
    {
    }

    public function via($notifiable): array
    {
        return $this->byEmail ? ['database', 'mail'] : ['database'];
    }

    public function title(): string
    {
        if ($this->transactions->count() === 1) {
            return __(':reference: :change', [
                'reference' => $this->purchaseOrder->reference,
                'change'    => __('the supplier asks a new price for :code: :new, was :old', $this->prices($this->transactions->first())),
            ]);
        }

        return __(':reference: the supplier asks :count new prices', [
            'reference' => $this->purchaseOrder->reference,
            'count'     => $this->transactions->count(),
        ]);
    }

    public function body(): string
    {
        return $this->askedBy().' '.implode(', ', $this->lines());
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
            'type'  => 'purchase_order_prices_asked_by_agent',
            'slug'  => (string) $this->purchaseOrder->id,
            'route' => $this->route(),
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title())
            ->line($this->askedBy())
            ->lines($this->lines())
            ->action(__('Open the order'), $this->url())
            ->line(__('You get this email because you are the buyer of this order.'));
    }

    private function askedBy(): string
    {
        return __('Asked by :user, from the agent:', [
            'user' => $this->transactions
                ->map(fn (PurchaseOrderTransaction $transaction) => $transaction->priceQueriedBy->contact_name ?: $transaction->priceQueriedBy->username)
                ->unique()
                ->implode(', '),
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function lines(): array
    {
        return $this->transactions
            ->map(fn (PurchaseOrderTransaction $transaction) => __(':code: :new, was :old', $this->prices($transaction)))
            ->all();
    }

    /**
     * @return array{code: ?string, new: string, old: string}
     */
    private function prices(PurchaseOrderTransaction $transaction): array
    {
        $currency = $transaction->currencyCodeIn($this->purchaseOrder);

        return [
            'code' => $transaction->supplierProduct?->code ?? $transaction->orgStock?->code,
            'new'  => trimDecimalZeros($transaction->price_query_unit_cost).' '.$currency,
            'old'  => trimDecimalZeros($transaction->price_query_previous_unit_cost).' '.$currency,
        ];
    }

    private function route(): array
    {
        return [
            'name'       => 'grp.org.procurement.purchase_orders.show',
            'parameters' => [$this->purchaseOrder->organisation->slug, $this->purchaseOrder->slug],
        ];
    }
}
