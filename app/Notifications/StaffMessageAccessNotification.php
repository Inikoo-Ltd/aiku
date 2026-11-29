<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Notifications;

use App\Events\BroadcastPersonalNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person their messages were, or can be, opened (INI-602): the bell at once, and an email, which also reaches
 * someone who has left. Carries who and why, never message words. No preference switches it off.
 */
class StaffMessageAccessNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $title, public string $body, public ?string $url = null)
    {
    }

    public function via($notifiable): array
    {
        BroadcastPersonalNotification::dispatch($notifiable->id, ['id' => $this->id, 'title' => $this->title, 'body' => $this->body, 'route' => $this->url ?? route('grp.chat.staff.index')]);

        return filled($notifiable->email) ? ['database', 'mail'] : ['database'];
    }

    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title,
            'body'  => $this->body,
            'type'  => 'staff_message_access',
            'route' => $this->url ?? route('grp.chat.staff.index'),
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        $message = (new MailMessage())->subject($this->title)->line($this->body);
        if ($this->url) {
            $message->action(__('Open in aiku'), $this->url);
        }

        if (app()->isProduction()) {
            $message->mailer('ses')->from('help@aiku.io', 'aiku');
        }

        return $message;
    }
}
