<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Models\Chat\StaffMessage;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A message written as Aiku (aa) still unread some hours later: the person is told by email, without its words, to read it in aiku.
 */
class AikuMessageNotification extends Notification
{
    use SendsMailThroughSes;

    public function __construct(public StaffMessage $message)
    {
    }

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title(),
            'body'  => __('Open it in Verba'),
            'type'  => 'aiku_message',
            'slug'  => 'aiku-message-'.$this->message->id,
            'route' => $this->url(),
        ];
    }

    public function title(): string
    {
        return __('Aiku sent you an important message');
    }

    public function url(): string
    {
        return route('grp.chat.staff.show', ['staffConversation' => $this->message->conversation->ulid]);
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title())
            ->line(__('You have a message from Aiku you have not read yet.'))
            ->action(__('Read it'), $this->url());
    }
}
