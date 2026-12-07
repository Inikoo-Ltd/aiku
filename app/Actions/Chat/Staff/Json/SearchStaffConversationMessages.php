<?php

/*
 * Author Louis Perez
 * Created on 30-11-2026-15h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Json;

use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Finds the messages of one conversation by their words or by their translation in the viewer's language, newest first,
 * never past the moment the person left.
 */
class SearchStaffConversationMessages
{
    use AsAction;

    public const int MAX_RESULTS = 50;

    private const int EXCERPT_BEFORE = 40;

    private const int EXCERPT_LENGTH = 160;

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffConversation')->canBeAccessedBy($request->user());
    }

    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:200'],
        ];
    }

    /**
     * @return array{items: list<array{message_id: int, author: string|null, sent_at: string|null, text: string}>, has_more: bool}
     */
    public function handle(StaffConversation $staffConversation, User $viewer, string $search): array
    {
        $like   = '%'.addcslashes($search, '%_\\').'%';
        $leftAt = $staffConversation->leftAtFor($viewer);
        $inTranslation = fn ($query) => $query->where('language_id', $viewer->language_id)->where('body', 'ilike', $like);

        $messages = StaffMessage::where('staff_conversation_id', $staffConversation->id)
            ->whereNull('staff_call_id')
            ->when($leftAt, fn (Builder $query) => $query->where('created_at', '<=', $leftAt))
            ->where('body', '!~*', '^https://\S+\.(gif|webp)$')
            ->where(fn (Builder $query) => $query->where('body', 'ilike', $like)->orWhereHas('translations', $inTranslation))
            ->with(['user', 'slackAuthor', 'translations' => $inTranslation])
            ->latest('id')
            ->limit(self::MAX_RESULTS + 1)
            ->get();

        $items = $messages->take(self::MAX_RESULTS)->map(fn (StaffMessage $message) => [
            'message_id' => $message->id,
            'author'     => $message->authorName(),
            'sent_at'    => $message->created_at?->toIso8601String(),
            'text'       => $this->excerpt(
                mb_stripos((string) $message->body, $search) === false ? (string) ($message->translations->first()?->body ?? $message->body) : (string) $message->body,
                $search
            ),
        ])->values()->all();

        return [
            'items'    => $items,
            'has_more' => $messages->count() > self::MAX_RESULTS,
        ];
    }

    private function excerpt(string $text, string $search): string
    {
        $start = max(0, (int) mb_stripos($text, $search) - self::EXCERPT_BEFORE);

        return ($start > 0 ? '…' : '').mb_substr($text, $start, self::EXCERPT_LENGTH).(mb_strlen($text) > $start + self::EXCERPT_LENGTH ? '…' : '');
    }

    /**
     * @return array{items: list<array{message_id: int, author: string|null, sent_at: string|null, text: string}>, has_more: bool}
     */
    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        return $this->handle($staffConversation, $request->user(), trim($request->validated('q')));
    }
}
