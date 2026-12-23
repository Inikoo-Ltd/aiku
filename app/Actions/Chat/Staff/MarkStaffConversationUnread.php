<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MarkStaffConversationUnread
{
    use AsAction;

    /**
     * @return array{unread_count: int, has_mention: bool}
     */
    public function handle(StaffConversation $conversation, User $user, ?StaffMessage $message = null): array
    {
        $message ??= $this->countedMessages($conversation, $user)->latest('created_at')->latest('id')->first();

        if ($message) {
            $hasLeft = (bool) $conversation->participants()->whereKey($user->id)->first()?->pivot->left_at;
            $conversation->participants()->updateExistingPivot($user->id, [
                'last_read_at' => $message->created_at->copy()->subMicrosecond()->format(StaffConversation::PRECISE_DATE_FORMAT),
                ...($hasLeft ? [] : ['archived_at' => null]),
            ]);
        }

        $lastReadAt = $conversation->participants()->where('users.id', $user->id)->first()?->pivot?->last_read_at;
        $unread     = $this->countedMessages($conversation, $user)->where('created_at', '>', $lastReadAt ?? '1970-01-01');

        return [
            'unread_count' => (clone $unread)->count(),
            'has_mention'  => (clone $unread)->whereRaw('mentions @> ?', [json_encode([$user->id])])->exists(),
        ];
    }

    private function countedMessages(StaffConversation $conversation, User $user): Builder
    {
        $leftAt = $conversation->leftAtFor($user);

        return StaffMessage::query()
            ->where('staff_conversation_id', $conversation->id)
            ->notWrittenBy($user->id)
            ->where(fn (Builder $query) => $query->whereNull('staff_call_id')->orWhereIn('body', StaffCall::MISSED_ENTRY_MARKERS))
            ->when($leftAt, fn (Builder $query) => $query->where('created_at', '<=', $leftAt));
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->hasParticipant($request->user());
    }

    public function rules(): array
    {
        return [
            'message_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /**
     * @return array{unread_count: int, has_mention: bool}
     */
    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        $message = $request->validated('message_id')
            ? StaffMessage::where('staff_conversation_id', $staffConversation->id)->findOrFail($request->validated('message_id'))
            : null;

        return $this->handle($staffConversation, $request->user(), $message);
    }
}
