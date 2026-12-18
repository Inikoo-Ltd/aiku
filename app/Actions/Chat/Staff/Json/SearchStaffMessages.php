<?php

/*
 * Author Louis Perez
 * Created on 07-12-2026-10h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Json;

use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Finds a person's Verba messages across every chat they are a member of, V·Ops chats included, by their words or by
 * their translation in the person's language, newest first and never past the moment they left a chat. Only chats
 * they take part in (staff_conversation_participants), so nothing reached by a supervisor or department rule is
 * searched here. V·Desks are searched separately through SearchSlackMessages.
 */
class SearchStaffMessages
{
    use AsAction;

    public const int MAX_RESULTS = 30;

    private const int EXCERPT_BEFORE = 40;

    private const int EXCERPT_LENGTH = 160;

    public function rules(): array
    {
        return [
            'q'            => ['nullable', 'required_without_all:from,mentions,conversation,has_file,has_link,before,after', 'string', 'min:2', 'max:200'],
            'from_me'      => ['sometimes', 'boolean'],
            'from'         => ['sometimes', 'nullable', 'integer'],
            'mentions'     => ['sometimes', 'nullable', 'integer'],
            'has_file'     => ['sometimes', 'boolean'],
            'has_link'     => ['sometimes', 'boolean'],
            'before'       => ['sometimes', 'nullable', 'date'],
            'after'        => ['sometimes', 'nullable', 'date'],
            'conversation' => ['sometimes', 'nullable', 'string', 'size:26'],
        ];
    }

    /**
     * Words are optional once a filter narrows the search (from:, in:, has:, mentions:, before:, after:), as in Slack.
     *
     * @param  array{from_me?: bool, from?: int|null, mentions?: int|null, has_file?: bool, has_link?: bool, before?: string|null, after?: string|null, conversation?: string|null}  $filters
     *
     * @return array{items: list<array<string, mixed>>, has_more: bool}
     */
    public function handle(User $viewer, string $search, array $filters = []): array
    {
        $like          = '%'.addcslashes($search, '%_\\').'%';
        $inTranslation = fn ($query) => $query->where('language_id', $viewer->language_id)->where('body', 'ilike', $like);

        $messages = StaffMessage::query()
            ->select('staff_messages.*')
            ->join('staff_conversation_participants as member', fn (JoinClause $join) => $join
                ->on('member.staff_conversation_id', '=', 'staff_messages.staff_conversation_id')
                ->where('member.user_id', $viewer->id))
            ->where(fn (Builder $query) => $query->whereNull('member.left_at')->orWhereColumn('staff_messages.created_at', '<=', 'member.left_at'))
            ->whereNull('staff_messages.staff_call_id')
            ->where('staff_messages.body', '!~*', '^https://\S+\.(gif|webp)$')
            ->when($search !== '', fn (Builder $words) => $words->where(fn (Builder $query) => $query->where('staff_messages.body', 'ilike', $like)->orWhereHas('translations', $inTranslation)))
            ->when($filters['from_me'] ?? false, fn (Builder $query) => $query->where('staff_messages.user_id', $viewer->id))
            ->when($filters['from'] ?? null, fn (Builder $query, int $userId) => $query->where('staff_messages.user_id', $userId))
            ->when($filters['mentions'] ?? null, fn (Builder $query, int $userId) => $query->whereJsonContains('staff_messages.mentions', $userId))
            ->when($filters['has_link'] ?? false, fn (Builder $query) => $query->where('staff_messages.body', '~*', 'https?://'))
            ->when($filters['after'] ?? null, fn (Builder $query, string $after) => $query->where('staff_messages.created_at', '>=', \Illuminate\Support\Carbon::parse($after)->startOfDay()))
            ->when($filters['before'] ?? null, fn (Builder $query, string $before) => $query->where('staff_messages.created_at', '<', \Illuminate\Support\Carbon::parse($before)->startOfDay()))
            ->when($filters['has_file'] ?? false, fn (Builder $query) => $query->where(fn (Builder $withFile) => $withFile
                ->whereNotNull('staff_messages.attachments')
                ->orWhereNotNull('staff_messages.file')
                ->orWhere(fn (Builder $picture) => $picture->whereNotNull('staff_messages.media_id')->whereNull('staff_messages.voice'))))
            ->when($filters['conversation'] ?? null, fn (Builder $query, string $ulid) => $query->whereHas('conversation', fn (Builder $conversation) => $conversation->where('ulid', $ulid)))
            ->with(['user', 'slackAuthor', 'conversation.participants:id,username,contact_name,nickname', 'conversation.context', 'translations' => $inTranslation])
            ->latest('staff_messages.id')
            ->limit(self::MAX_RESULTS + 1)
            ->get();

        $shown = $messages->take(self::MAX_RESULTS);
        $texts = [];
        foreach ($shown as $message) {
            $texts[$message->id] = \App\Actions\Chat\Staff\Text\ParseVerbaText::itemOf(
                $message,
                mb_stripos((string) $message->body, $search) === false ? (string) ($message->translations->first()?->body ?? $message->body) : (string) $message->body
            );
        }
        $plain = array_map(fn (array $nodes) => \App\Actions\Chat\Staff\Text\ParseVerbaText::plainText($nodes), \App\Actions\Chat\Staff\Text\ParseVerbaText::make()->many($texts, $viewer));

        $items = $shown->map(fn (StaffMessage $message) => [
            'message_id'        => $message->id,
            'conversation_ulid' => $message->conversation?->ulid,
            'where'             => $this->titleOf($message->conversation, $viewer),
            'is_ops'            => $message->conversation?->context_type !== null,
            'is_direct'         => $message->conversation?->type === 'dm' && $message->conversation?->context_type === null,
            'user_id'           => $message->user_id,
            'author'            => $message->authorName(),
            'sent_at'           => $message->created_at?->toIso8601String(),
            'text'              => $this->excerpt($plain[$message->id] ?? '', $search),
        ])->values()->all();

        return [
            'items'    => $items,
            'has_more' => $messages->count() > self::MAX_RESULTS,
        ];
    }

    private function titleOf(?StaffConversation $conversation, User $viewer): string
    {
        if (!$conversation) {
            return '';
        }
        if ($conversation->context_type) {
            return (string) ($conversation->context?->reference ?? $conversation->name ?? __('V·Ops chat'));
        }
        if ($conversation->name) {
            return $conversation->name;
        }

        return $conversation->participants->where('id', '!=', $viewer->id)->map(fn (User $person) => $person->chatName())->join(', ') ?: __('Just you');
    }

    private function excerpt(string $text, string $search): string
    {
        $start = max(0, (int) mb_stripos($text, $search) - self::EXCERPT_BEFORE);

        return ($start > 0 ? '…' : '').mb_substr($text, $start, self::EXCERPT_LENGTH).(mb_strlen($text) > $start + self::EXCERPT_LENGTH ? '…' : '');
    }

    /**
     * @return array{items: list<array<string, mixed>>, has_more: bool}
     */
    public function asController(ActionRequest $request): array
    {
        return $this->handle($request->user(), trim((string) $request->validated('q')), [
            'from_me'      => $request->boolean('from_me'),
            'from'         => $request->validated('from') ? (int) $request->validated('from') : null,
            'mentions'     => $request->validated('mentions') ? (int) $request->validated('mentions') : null,
            'has_file'     => $request->boolean('has_file'),
            'has_link'     => $request->boolean('has_link'),
            'before'       => $request->validated('before'),
            'after'        => $request->validated('after'),
            'conversation' => $request->validated('conversation'),
        ]);
    }
}
