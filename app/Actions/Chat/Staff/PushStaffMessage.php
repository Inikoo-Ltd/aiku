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
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use App\Notifications\VerbaPushNotification;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Web push, and staff app push on Android, of a chat message to the devices of the others in the conversation, for the kinds each of them wants. Neither
 * the job nor the push carries a word of the message or the name of the group (INI-472): it says who wrote, and opening
 * it shows the rest.
 */
class PushStaffMessage
{
    use AsAction;

    public const string DIRECT = 'direct';

    public const string GROUP = 'group';

    public const string MENTION = 'mention';

    public const array KINDS = [self::DIRECT, self::GROUP, self::MENTION];

    /**
     * Somebody with the conversation open reads it in this time, and is not told on their other devices.
     */
    public const int WAIT_SECONDS = 2;

    public string $jobQueue = 'default';
    public int $jobTries = 1;

    /**
     * Until they choose, people who keep colleague messages off their desktop get no push either.
     *
     * @return array<string, bool>
     */
    public static function choicesOf(User $user): array
    {
        $default = Arr::get($user->settings, 'alert_events.colleague.desktop') !== false;

        return collect(self::KINDS)
            ->mapWithKeys(fn (string $kind) => [$kind => (bool) Arr::get($user->settings, 'chat_push.'.$kind, $default)])
            ->all();
    }

    public function handle(int $messageId): void
    {
        $message = StaffMessage::with(['user', 'conversation'])->find($messageId);
        if (!$message || $message->staff_call_id || ($message->user?->username === GetAikuAssistant::USERNAME && !$message->verba_question_id && !$message->is_important && !$message->conversation->isVerbration())) {
            return;
        }

        $isWorkThread = $message->conversation->context_type !== null;

        $message->conversation->activeParticipants()
            ->when($message->user_id, fn ($query, int $authorId) => $query->where('users.id', '!=', $authorId))
            ->where('users.status', true)
            ->wherePivotNull('muted_at')
            ->where(fn ($query) => $query->whereHas('pushSubscriptions')->orWhereHas('fcmTokens'))
            ->when($isWorkThread, fn ($query) => $query->whereIn('users.id', $message->mentions ?? []))
            ->get()
            ->reject(fn (User $user) => $user->isFocusing()
                || ($user->pivot->last_read_at && $message->created_at->lte($user->pivot->last_read_at)))
            ->each(function (User $user) use ($message) {
                if ($kind = $this->kindFor($message, $user)) {
                    $payload = $this->payload($message, $user, $kind);
                    rescue(fn () => SendUserPushNotification::run($user, $payload));
                    rescue(fn () => $user->notify($this->toApp($message, $kind, $payload)));
                }
            });
    }

    /**
     * @param array{title: string, body: string, url: string, tag: string, skip_in_front: bool, unread: int} $payload
     */
    private function toApp(StaffMessage $message, string $kind, array $payload): VerbaPushNotification
    {
        return new VerbaPushNotification($payload['title'], $payload['body'], $payload['tag'], [
            'type'         => 'verba',
            'kind'         => $kind,
            'conversation' => $message->conversation->ulid,
            'message_id'   => $message->id,
            'is_ops'       => $message->conversation->context_type !== null ? '1' : '0',
            'unread'       => $payload['unread'],
        ]);
    }

    private function kindFor(StaffMessage $message, User $user): ?string
    {
        if ($message->is_important) {
            return self::DIRECT;
        }
        $choices     = self::choicesOf($user);
        $isMentioned = in_array($user->id, $message->mentions ?? [], true);
        if ($isMentioned && $choices[self::MENTION]) {
            return self::MENTION;
        }
        if ($message->conversation->context_type !== null) {
            return null;
        }
        $kind = $message->conversation->type === 'dm' ? self::DIRECT : self::GROUP;

        return $choices[$kind] ? $kind : null;
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string, skip_in_front: bool, unread: int}
     */
    private function payload(StaffMessage $message, User $user, string $kind): array
    {
        $conversation = $message->conversation;
        $locale       = $user->language?->code ?: 'en';
        $name         = ['name' => $message->authorName()];

        return [
            'title'         => match ($kind) {
                self::MENTION => __(':name mentioned you', $name, $locale),
                self::GROUP   => __('New group message from :name', $name, $locale),
                default       => __('New message from :name', $name, $locale),
            },
            'body'          => __('Open Verba to read it', [], $locale),
            'url'           => route($conversation->isVerbration() ? 'grp.chat.staff.groups.show' : 'grp.chat.staff.show', ['staffConversation' => $conversation->ulid, 'message' => $message->id]),
            'tag'           => 'staff-'.$conversation->ulid,
            'skip_in_front' => true,
            'unread'        => $this->unreadCount($user),
        ];
    }

    /**
     * The number on the app icon: unread messages of the conversations they have not muted.
     */
    private function unreadCount(User $user): int
    {
        return StaffMessage::query()
            ->join('staff_conversation_participants as me', fn ($join) => $join
                ->on('me.staff_conversation_id', '=', 'staff_messages.staff_conversation_id')
                ->where('me.user_id', $user->id))
            ->whereNull('me.left_at')
            ->whereNull('me.archived_at')
            ->whereNull('me.muted_at')
            ->notWrittenBy($user->id)
            ->where(fn ($query) => $query->whereNull('staff_messages.staff_call_id')->orWhereIn('staff_messages.body', StaffCall::MISSED_ENTRY_MARKERS))
            ->whereRaw('staff_messages.created_at > coalesce(me.last_read_at, ?)', ['1970-01-01'])
            ->count();
    }
}
