<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\Chat\StaffMessage;
use App\Models\Chat\VerbaQuestion;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What an assistant reads with a question: the message it replies to, the other replies to that one, and a short stretch
 * of messages before it. Never the whole history, and nothing the asker cannot read.
 */
class GetVerbaQuestionContext
{
    use AsObject;

    public const int RECENT = 20;

    public const int THREAD = 20;

    public const int MESSAGE_LENGTH = 1500;

    /**
     * @return array<int, array{id: int, from: string, at: string|null, reply_to: int|null, text: string, is_question: bool}>
     */
    public function handle(VerbaQuestion $question): array
    {
        $asked = $question->message;
        if (!$asked || !$asked->isReadableBy($question->user)) {
            return [];
        }

        $leftAt = $asked->conversation->leftAtFor($question->user);
        $before = fn () => $asked->conversation->messages()
            ->with(['user', 'slackAuthor'])
            ->where('id', '<=', $asked->id)
            ->when($leftAt, fn ($query) => $query->where('created_at', '<=', $leftAt));

        $recent = $before()->latest('id')->limit(self::RECENT)->get();
        $thread = $asked->parent_id
            ? $before()->where(fn ($query) => $query->whereKey($asked->parent_id)->orWhere('parent_id', $asked->parent_id))->latest('id')->limit(self::THREAD)->get()
            : collect();
        $parent = $asked->parent_id ? $before()->whereKey($asked->parent_id)->get() : collect();

        return $recent->concat($thread)->concat($parent)->unique('id')->sortBy('id')
            ->filter(fn (StaffMessage $message) => $message->staff_call_id === null && trim($message->body) !== '')
            ->map(fn (StaffMessage $message) => [
                'id'          => $message->id,
                'from'        => $message->authorName(),
                'at'          => $message->created_at?->toIso8601String(),
                'reply_to'    => $message->parent_id,
                'text'        => $message->id === $asked->id ? \App\Actions\Chat\Staff\Text\StaffMessageText::forOldApps($message) : Str::limit(\App\Actions\Chat\Staff\Text\StaffMessageText::forOldApps($message), self::MESSAGE_LENGTH),
                'is_question' => $message->id === $asked->id,
            ])
            ->values()
            ->all();
    }
}
