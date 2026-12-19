<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Actions\Tasks\GetAikuAssistant;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The oldest message written to this person as Aiku (aa) that they have not read yet, shown in a modal on every page
 * until they read it there or in Verba. Only their own chat with Aiku, so nobody sees anyone else's. People opted in to
 * Verba get it as a normal direct message with its push and never the modal (Raul: too obtrusive for them).
 */
class GetUnreadAikuMessage
{
    use AsObject;

    /**
     * @return array{id: int, body: string, sent_at: string|null, read_route: array{name: string, parameters: array<int, string>}, verba_url: string}|null
     */
    public function handle(User $user): ?array
    {
        if (GetStaffDirectRoute::hasOptedIn($user)) {
            return null;
        }

        $message = self::unread($user)->with('conversation')->oldest('id')->first();
        if (!$message) {
            return null;
        }

        return [
            'id'         => $message->id,
            'body'       => $message->body,
            'sent_at'    => $message->created_at?->toIso8601String(),
            'read_route' => ['name' => 'grp.chat.staff.conversations.read', 'parameters' => [$message->conversation->ulid]],
            'verba_url'  => route('grp.chat.staff.show', ['staffConversation' => $message->conversation->ulid]),
        ];
    }

    /**
     * The Aiku dock (aa): how many Aiku messages this person has not read and their own chat with Aiku, or null while
     * Aiku never wrote to them. Two small queries, only on pages that render; the chat is found from the person's own
     * participant rows: two whereHas went through every chat Aiku is in (8 ms on each full page in production).
     *
     * @return array{count: int, ulid: string}|null
     */
    public static function dock(User $user): ?array
    {
        $ulid = StaffConversation::query()
            ->join('staff_conversation_participants as mine', fn (JoinClause $join) => $join->on('mine.staff_conversation_id', '=', 'staff_conversations.id')
                ->where('mine.user_id', $user->id)
                ->whereNull('mine.left_at'))
            ->where('staff_conversations.type', 'dm')
            ->whereExists(fn ($aiku) => $aiku->selectRaw('1')->from('staff_conversation_participants as aiku')
                ->whereColumn('aiku.staff_conversation_id', 'mine.staff_conversation_id')
                ->where('aiku.user_id', User::where('group_id', $user->group_id)->where('username', GetAikuAssistant::USERNAME)->select('id')))
            ->value('staff_conversations.ulid');

        return $ulid ? ['count' => self::unread($user)->count(), 'ulid' => $ulid] : null;
    }

    /**
     * @return Builder<StaffMessage>
     */
    public static function unread(User $user): Builder
    {
        return StaffMessage::query()
            ->where('is_important', true)
            ->whereHas('conversation.participants', fn (Builder $participant) => $participant
                ->whereKey($user->id)
                ->whereNull('staff_conversation_participants.left_at')
                ->where(fn (Builder $unread) => $unread
                    ->whereNull('staff_conversation_participants.last_read_at')
                    ->orWhereColumn('staff_conversation_participants.last_read_at', '<', 'staff_messages.created_at')));
    }
}
