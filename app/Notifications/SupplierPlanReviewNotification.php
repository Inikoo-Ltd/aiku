<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Notifications;

use App\Models\Procurement\SupplierPlanReview;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupplierPlanReviewNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SendsMailThroughSes;

    public bool $byEmail = true;

    public function __construct(public SupplierPlanReview $review, public string $title, public string $body, public string $whyLine)
    {
        $this->locale = app()->getLocale();
        $this->afterCommit();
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
            'type'  => 'supplier_plan_review',
            'slug'  => (string) $this->review->id,
            'route' => self::route($this->review),
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title)
            ->line($this->plainLine($this->body))
            ->action(__('Open the plan review'), self::url($this->review))
            ->line($this->plainLine($this->whyLine));
    }

    /**
     * @return array{name: string, parameters: list<string>}
     */
    public static function route(SupplierPlanReview $review): array
    {
        $review->loadMissing(['organisation', 'orgSupplier']);

        return ['name' => 'grp.org.procurement.org_suppliers.show.plan_review', 'parameters' => [$review->organisation->slug, $review->orgSupplier->slug]];
    }

    public static function url(SupplierPlanReview $review): string
    {
        $route = self::route($review);

        return route($route['name'], $route['parameters']);
    }
}
