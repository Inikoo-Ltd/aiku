<?php

/*
 * Author: YudhistiraA <dev@aw-advantage.com>
 * Created: Tue, 01 Dec 2026 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Chat\Staff\Call;

use App\Actions\SysAdmin\User\SendUserPushNotification;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Chat\StaffCall;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

class NotifyVerbaCall
{
    use AsAction;

    public string $jobQueue = 'urgent';

    public int $jobTries = 1;

    private const int MISSED_TTL_SECONDS = 86400;

    private const array UNANSWERED = [StaffCall::OUTCOME_MISSED, StaffCall::OUTCOME_CANCELLED];

    public static function queue(StaffCall $call): void
    {
        if ($call->staff_conversation_id && config('services.webpush.public_key') && config('services.webpush.private_key')) {
            self::dispatch($call->id)->afterCommit();
        }
    }

    public function handle(int $callId): void
    {
        $call = StaffCall::with(['conversation', 'startedBy'])->find($callId);
        if (!$call?->conversation || !$this->isRinging($call) && !$this->wentUnanswered($call)) {
            return;
        }

        $payload = $this->payload($call);
        $options = $this->isRinging($call)
            ? ['TTL' => max(1, StaffCall::RING_SECONDS - (int) $call->started_at->diffInSeconds(now())), 'urgency' => 'high']
            : ['TTL' => self::MISSED_TTL_SECONDS, 'urgency' => 'high'];

        foreach ($this->recipients($call) as $user) {
            rescue(fn () => SendUserPushNotification::run($user, $payload, $options));
        }
    }

    public function isRinging(StaffCall $call): bool
    {
        return $call->ended_at === null && $call->answered_at === null && $call->started_at->diffInSeconds(now()) < StaffCall::RING_SECONDS;
    }

    private function wentUnanswered(StaffCall $call): bool
    {
        return $call->ended_at !== null && $call->answered_at === null && in_array($call->outcome, self::UNANSWERED, true);
    }

    /**
     * @return Collection<int, User>
     */
    public function recipients(StaffCall $call): Collection
    {
        return $call->conversation->activeParticipants()
            ->where('users.status', true)
            ->where('users.id', '!=', $call->started_by_user_id)
            ->whereHas('pushSubscriptions')
            ->get()
            ->filter(fn (User $user) => StaffCall::userMayCallIn($call->conversation, $user) && in_array('browser', UserNotificationEnum::VERBA_CALL->deliverTo($user), true))
            ->values();
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string, icon: string, kind: string}
     */
    public function payload(StaffCall $call): array
    {
        $isRinging = $this->isRinging($call);

        return [
            'title' => $isRinging ? __(':name is calling you', ['name' => $call->startedBy->chatName()]) : $call->startedBy->chatName(),
            'body'  => match (true) {
                !$isRinging                           => __('Missed call'),
                $call->kind === StaffCall::KIND_VIDEO => __('Video call, tap to answer'),
                default                               => __('Tap to answer'),
            },
            'url'   => route('grp.chat.staff.show', ['staffConversation' => $call->conversation->ulid]),
            'tag'   => 'staff-call-'.$call->ulid,
            'icon'  => '/verba-icon-192.png',
            'kind'  => $isRinging ? 'call' : 'missed_call',
        ];
    }
}
