<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Events\StaffConversationDelivered;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MarkStaffConversationsDelivered
{
    use AsAction;

    public const int MAX_CONVERSATIONS = 50;

    /**
     * The receiving browser acknowledges, in one request per burst, the conversations whose messages it has got. Only a
     * conversation with a message from someone else newer than what was already acknowledged (or read) is written and
     * broadcast, so a reload or a repeat changes nothing and costs no broadcast.
     *
     * Without a list it is every chat of the person, the most recent first: Verba Desktop and Android send none.
     *
     * @param array<int, string>|null $conversationUlids
     *
     * @return array<int, string> the conversations that moved
     */
    public function handle(User $user, ?array $conversationUlids = null): array
    {
        $deliveredAt = now();
        $moved       = [];

        $conversations = StaffConversation::query()
            ->join('staff_conversation_participants as me', function ($join) use ($user) {
                $join->on('me.staff_conversation_id', '=', 'staff_conversations.id')
                    ->where('me.user_id', $user->id)
                    ->whereNull('me.left_at');
            })
            ->when(
                $conversationUlids !== null,
                fn ($query) => $query->whereIn('staff_conversations.ulid', array_slice(array_unique($conversationUlids ?? []), 0, self::MAX_CONVERSATIONS)),
                fn ($query) => $query->whereRaw("staff_conversations.last_message_at > coalesce(greatest(me.last_delivered_at, me.last_read_at), '1970-01-01')")->orderByDesc('staff_conversations.last_message_at')->limit(self::MAX_CONVERSATIONS)
            )
            ->where('staff_conversations.group_id', $user->group_id)
            ->whereExists(fn ($query) => $query->from('staff_messages')
                ->whereColumn('staff_messages.staff_conversation_id', 'staff_conversations.id')
                ->where('staff_messages.user_id', '!=', $user->id)
                ->whereNull('staff_messages.deleted_at')
                ->whereRaw("staff_messages.created_at > coalesce(greatest(me.last_delivered_at, me.last_read_at), '1970-01-01')"))
            ->select('staff_conversations.*')
            ->get();

        if ($conversations->isEmpty()) {
            return [];
        }

        DB::table('staff_conversation_participants')
            ->whereIn('staff_conversation_id', $conversations->modelKeys())
            ->where('user_id', $user->id)
            ->update(['last_delivered_at' => $deliveredAt->format(StaffConversation::PRECISE_DATE_FORMAT)]);

        foreach ($conversations as $conversation) {
            StaffConversationDelivered::dispatch($conversation, $user, $deliveredAt->toIso8601ZuluString('microsecond'));
            $moved[] = $conversation->ulid;
        }

        return $moved;
    }

    public function rules(): array
    {
        return [
            'conversation_ulids'   => ['sometimes', 'array', 'min:1', 'max:'.self::MAX_CONVERSATIONS],
            'conversation_ulids.*' => ['string', 'max:26'],
        ];
    }

    public function asController(ActionRequest $request): array
    {
        return ['delivered' => $this->handle($request->user(), $request->validated()['conversation_ulids'] ?? null)];
    }
}
