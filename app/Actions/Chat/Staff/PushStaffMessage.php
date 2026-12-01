<?php

/*
 * Author Louis Perez
 * Created on 01-12-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff;

use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Actions\Tasks\GetAikuAssistant;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Web push of a chat message to the people it alerts: everyone else in a direct message, only who is mentioned anywhere
 * else. The job carries the message id and never its text, which stays inside the conversation.
 */
class PushStaffMessage
{
    use AsAction;

    public string $jobQueue = 'default';
    public int $jobTries = 1;

    public function handle(int $messageId): void
    {
        $message = StaffMessage::with(['user', 'conversation'])->find($messageId);
        if (!$message || $message->staff_call_id || $message->user->username === GetAikuAssistant::USERNAME) {
            return;
        }

        $conversation = $message->conversation;
        $alertsAll    = $conversation->type === 'dm' && $conversation->context_type === null;

        $conversation->activeParticipants()
            ->where('users.id', '!=', $message->user_id)
            ->where('users.status', true)
            ->wherePivotNull('muted_at')
            ->whereHas('pushSubscriptions')
            ->when(!$alertsAll, fn ($query) => $query->whereIn('users.id', $message->mentions ?? []))
            ->get()
            ->reject(fn (User $user) => $user->isFocusing()
                || Arr::get($user->settings, 'alert_events.colleague.desktop') === false
                || ($user->pivot->last_read_at && $message->created_at->lte($user->pivot->last_read_at)))
            ->each(fn (User $user) => rescue(fn () => SendUserPushNotification::run($user, $this->payload($message, $user))));
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string, skip_in_front: bool}
     */
    private function payload(StaffMessage $message, User $user): array
    {
        $conversation = $message->conversation;
        $name         = $message->user->chatName();
        $locale       = $user->language?->code ?: 'en';

        return [
            'title'         => $conversation->type !== 'dm' && filled($conversation->name)
                ? __(':name in :conversation', ['name' => $name, 'conversation' => $conversation->name], $locale)
                : $name,
            'body'          => Str::limit($this->body($message, $locale), 200),
            'url'           => route($conversation->isVerbration() ? 'grp.chat.staff.groups.show' : 'grp.chat.staff.show', $conversation->ulid),
            'tag'           => 'staff-'.$conversation->ulid,
            'skip_in_front' => true,
        ];
    }

    private function body(StaffMessage $message, string $locale): string
    {
        if ($message->isVoice()) {
            return '🎤 '.($message->body ?: __('Voice message', [], $locale));
        }

        return $message->body ?: __('Sent an image', [], $locale);
    }
}
