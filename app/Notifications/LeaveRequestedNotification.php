<?php

namespace App\Notifications;

use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\HumanResources\Leave;
use App\Models\HumanResources\LeaveApprover;
use App\Notifications\Concerns\SendsMailThroughSes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeaveRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SendsMailThroughSes;

    public bool $byEmail = true;

    public function __construct(public Leave $leave)
    {
    }

    /**
     * Tells the approvers the leave waits on now (Leave::approversToAsk), so a department's request reaches its own
     * approver and not everyone who may approve it.
     *
     * @return Collection<int, LeaveApprover>
     */
    public static function sendToApprovers(Leave $leave): Collection
    {
        $approvers = $leave->approversToAsk();

        foreach ($approvers as $approver) {
            $notification = new self($leave);

            NotifyUserOnChosenChannels::run(
                $approver->user,
                UserNotificationEnum::LEAVE_REQUEST,
                $notification,
                $notification->title(),
                $notification->body(),
                $notification->url()
            );
        }

        return $approvers;
    }

    public function via($notifiable): array
    {
        return $this->byEmail ? ['database', 'mail'] : ['database'];
    }

    public function title(): string
    {
        return __(':name asks for leave', ['name' => $this->leave->employee_name]);
    }

    public function body(): string
    {
        $leave = $this->leave->loadMissing('leaveType');

        return __(':type, :from to :to', [
            'type' => $leave->leaveType?->name ?? ucfirst((string) $leave->type),
            'from' => $leave->start_date->format('j M Y'),
            'to'   => $leave->end_date->format('j M Y'),
        ]);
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
            'type'  => 'leave_request',
            'slug'  => (string) $this->leave->id,
            'route' => $this->route(),
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return $this->newMailMessage()
            ->subject($this->title())
            ->line($this->title())
            ->line($this->body())
            ->action(__('Open leave requests'), $this->url())
            ->line(__('You get this email because you approve leave requests.'));
    }

    /**
     * @return array{name: string, parameters: array<string, string>}
     */
    private function route(): array
    {
        return [
            'name'       => 'grp.org.hr.leaves.index',
            'parameters' => ['organisation' => $this->leave->organisation->slug],
        ];
    }
}
