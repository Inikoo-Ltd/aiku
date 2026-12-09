<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Notifications;

use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a supplier portal contact that a buyer published its review of the plan for next orders.
 */
class SupplierPlanReviewedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SendsMailThroughSes;

    public function __construct(public string $title, public string $body, public string $url, public string $groupName)
    {
        $this->afterCommit();
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $message = $this->newMailMessage()
            ->markdown('notifications::email', ['shop' => $this->groupName])
            ->subject($this->title)
            ->line($this->plainLine($this->body))
            ->line($this->plainLine(__('For planning only. This is not a purchase order or authority to buy materials or begin production. Quantities and dates may change.')))
            ->action(__('Open my page'), $this->url);

        if (app()->isProduction()) {
            $message->from('help@aiku.io', $this->groupName);
        }

        return $message;
    }
}
