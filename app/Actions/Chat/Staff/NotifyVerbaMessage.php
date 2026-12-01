<?php

/*
 * Author: YudhistiraA <dev@aw-advantage.com>
 * Created: Tue, 01 Dec 2026 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Tasks\GetAikuAssistant;
use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class NotifyVerbaMessage
{
    use AsAction;

    public string $jobQueue = 'urgent';

    public int $jobTries = 1;

    public const int DELAY_SECONDS = 5;

    private const int TTL_SECONDS = 86400;

    private const int EXCERPT_CHARACTERS = 160;

    public static function queue(StaffMessage $message): void
    {
        if (config('services.webpush.public_key') && config('services.webpush.private_key')) {
            self::dispatch($message->id)->delay(self::DELAY_SECONDS)->afterCommit();
        }
    }

    public function handle(int $messageId): void
    {
        $message = StaffMessage::with(['conversation', 'user'])->find($messageId);
        if (!$message || !$message->conversation || !$message->user) {
            return;
        }

        foreach ($this->recipients($message) as $user) {
            rescue(fn () => SendUserPushNotification::run($user, $this->payload($message), ['TTL' => self::TTL_SECONDS, 'urgency' => 'high']));
        }
    }

    /**
     * Only the message's id is queued: what staff write to each other never waits in Redis or in a failed job.
     *
     * @return Collection<int, User>
     */
    public function recipients(StaffMessage $message): Collection
    {
        if ($message->staff_call_id || $message->user->username === GetAikuAssistant::USERNAME) {
            return collect();
        }

        return $message->conversation->activeParticipants()
            ->where('users.status', true)
            ->where('users.id', '!=', $message->user_id)
            ->whereHas('pushSubscriptions')
            ->get()
            ->filter(fn (User $user) => $this->shouldTell($message, $user))
            ->values();
    }

    private function shouldTell(StaffMessage $message, User $user): bool
    {
        $isMentioned = in_array($user->id, $message->mentions ?? [], true);
        $isWorkChat  = $message->conversation->context_type !== null;
        $lastRead    = $user->pivot->last_read_at;

        return $user->pivot->muted_at === null
            && (!$isWorkChat || $isMentioned || $user->pivot->is_watching)
            && !($lastRead && Carbon::parse($lastRead)->gte($message->created_at))
            && in_array('browser', ($isMentioned ? UserNotificationEnum::VERBA_MENTION : UserNotificationEnum::VERBA_MESSAGE)->deliverTo($user), true)
            && $message->isReadableBy($user);
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string, icon: string}
     */
    public function payload(StaffMessage $message): array
    {
        $conversation = $message->conversation;
        $author       = $message->user->chatName();
        $text         = Str::limit(Str::squish((string) $message->body), self::EXCERPT_CHARACTERS);

        return [
            'title' => filled($conversation->name) ? $author.' · '.$conversation->name : $author,
            'body'  => match (true) {
                $message->isVoice() => __('Voice message'),
                (bool) preg_match('#^https://\S+(\.gif|giphy\.com|tenor\.com)\S*$#i', $text) => 'GIF',
                $text !== ''        => $text,
                default             => __('Picture'),
            },
            'url'   => route($conversation->isVerbration() ? 'grp.chat.staff.groups.show' : 'grp.chat.staff.show', ['staffConversation' => $conversation->ulid, 'message' => $message->id]),
            'tag'   => 'staff-'.$conversation->ulid,
            'icon'  => '/verba-icon-192.png',
        ];
    }
}
