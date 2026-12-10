<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Models\Goods\Stock;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DiscontinueSuggestionRejectedNotification extends Notification
{
    use SendsMailThroughSes;

    public bool $byEmail = true;

    public function __construct(public Stock $stock, public string $rejecterName, public string $reason)
    {
    }

    public function via($notifiable): array
    {
        return $this->byEmail ? ['database', 'mail'] : ['database'];
    }

    public function title(): string
    {
        return __(':code stays: your request to discontinue it was rejected', ['code' => $this->stock->code]);
    }

    public function body(): string
    {
        return __(':user kept :code :name: :reason', [
            'user'   => $this->rejecterName,
            'code'   => $this->stock->code,
            'name'   => $this->stock->name,
            'reason' => $this->reason,
        ]);
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title(),
            'body'  => $this->body(),
            'type'  => 'discontinue_suggestion_rejected',
            'slug'  => $this->stock->slug,
            'route' => ['name' => 'grp.dashboard.show', 'parameters' => []],
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title())
            ->line($this->title())
            ->line($this->body())
            ->line(__('If it should still go, suggest it again with what has changed.'))
            ->line(__('You get this email because you asked to discontinue this product.'));
    }
}
