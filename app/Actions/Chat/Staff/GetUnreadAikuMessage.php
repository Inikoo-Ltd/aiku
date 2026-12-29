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
use Closure;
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
     * @param  (Closure(): ?object)|null  $aikuChat
     * @return array{id: int, body: string, sent_at: string|null, read_route: array{name: string, parameters: array<int, string>}, verba_url: string}|null
     */
    public function handle(User $user, ?Closure $aikuChat = null): ?array
    {
        $chat = $aikuChat ? $aikuChat() : self::aikuChat($user);
        if (!$chat?->oldest_unread_id || GetStaffDirectRoute::hasOptedIn($user)) {
            return null;
        }

        $message = StaffMessage::find($chat->oldest_unread_id);
        if (!$message) {
            return null;
        }

        return [
            'id'         => $message->id,
            'body'       => $message->body,
            'sent_at'    => $message->created_at?->toIso8601String(),
            'read_route' => ['name' => 'grp.chat.staff.conversations.read', 'parameters' => [$chat->ulid]],
            'verba_url'  => route('grp.chat.staff.show', ['staffConversation' => $chat->ulid]),
        ];
    }

    /**
     * The Aiku dock (aa): how many Aiku messages this person has not read and their own chat with Aiku, or null while
     * Aiku never wrote to them.
     *
     * @param  (Closure(): ?object)|null  $aikuChat
     * @return array{count: int, ulid: string}|null
     */
    public static function dock(User $user, ?Closure $aikuChat = null): ?array
    {
        $chat = $aikuChat ? $aikuChat() : self::aikuChat($user);

        return $chat ? ['count' => (int) $chat->unread_count, 'ulid' => $chat->ulid] : null;
    }

    /**
     * The person's chat with Aiku with its unread important messages, in one query: SendStaffBotMessage writes them only
     * there, so the modal and the dock never search other chats. Found from the person's own participant rows (two
     * whereHas went through every chat Aiku is in). Every grp page asks it, so the opt-in check waits for an unread one.
     */
    public static function aikuChat(User $user): ?object
    {
        $unread = fn () => StaffMessage::query()
            ->whereColumn('staff_messages.staff_conversation_id', 'staff_conversations.id')
            ->where('staff_messages.is_important', true)
            ->where(fn (Builder $unread) => $unread->whereNull('mine.last_read_at')->orWhereColumn('mine.last_read_at', '<', 'staff_messages.created_at'));

        return StaffConversation::query()
            ->join('staff_conversation_participants as mine', fn (JoinClause $join) => $join->on('mine.staff_conversation_id', '=', 'staff_conversations.id')
                ->where('mine.user_id', $user->id)
                ->whereNull('mine.left_at'))
            ->where('staff_conversations.type', 'dm')
            ->whereExists(fn ($aiku) => $aiku->selectRaw('1')->from('staff_conversation_participants as aiku')
                ->whereColumn('aiku.staff_conversation_id', 'mine.staff_conversation_id')
                ->where('aiku.user_id', User::where('group_id', $user->group_id)->where('username', GetAikuAssistant::USERNAME)->select('id')))
            ->select('staff_conversations.ulid')
            ->selectSub($unread()->selectRaw('count(*)'), 'unread_count')
            ->selectSub($unread()->select('staff_messages.id')->orderBy('staff_messages.id')->limit(1), 'oldest_unread_id')
            ->toBase()
            ->first();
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
