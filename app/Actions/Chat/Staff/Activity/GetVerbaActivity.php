<?php

/*
 * Author Louis Perez
 * Created on 01-12-2026-10h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Activity;

use App\Actions\Chat\Staff\Json\SearchSlackMessages;
use App\Actions\Chat\Staff\Slack\FormatSlackMessages;
use App\Actions\Chat\Staff\Slack\NotifySlackMentions;
use App\Actions\Chat\Staff\Slack\RefreshSlackMessageSearch;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Actions\Chat\Staff\UI\IndexStaffCalls;
use App\Models\Chat\StaffCallRecording;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What concerns one person in Verba over the last DAYS days, newest first: messages that mention them, and threads they
 * started, answered or were mentioned in (one row per thread, its newest answer by someone else), and their Verba direct messages, one row each.
 * Everything inside a direct message, a mention or a reply too, is that one row, so every tab and the unread count agree. Slack channels are asked
 * through SlackChannel::visibleTo, plus mentions in the private channels the person is a member of now (privateVisibleTo,
 * INI-723); threads of private channels and Slack DMs stay out; Verba chats
 * only where they are a participant and never past the moment they left. Nothing is stored but the time they last looked.
 * Muted V·Desks and muted Verba chats are left out of the unread number, as every other badge does (HELP-5368); the list still shows them, never as unread.
 */
class GetVerbaActivity
{
    use AsAction;

    public const int DAYS = 30;

    public const int PER_PAGE = 40;

    public const int MAX_UNREAD = 99;

    public const array KINDS = ['all', 'dms', 'mentions', 'threads'];

    public const string SEEN_SETTING = 'verba_activity_seen_at';

    public const string READ_SETTING = 'verba_activity_read';

    public const int MAX_READ_KEYS = 500;

    private const int EXCERPT_CHARACTERS = 180;

    /**
     * @var list<int>|null
     */
    private ?array $mutedDeskIds = null;

    public function rules(): array
    {
        return [
            'kind'   => ['sometimes', 'string', 'in:'.implode(',', self::KINDS)],
            'before' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>, next_before: string|null}
     */
    public function handle(User $user, string $kind = 'all', ?Carbon $before = null): array
    {
        $rows    = $this->rows($user, $kind, $before, self::PER_PAGE + 1);
        $hasMore = $rows->count() > self::PER_PAGE;
        $rows    = $rows->take(self::PER_PAGE)->values();

        return [
            'items'       => $this->present($rows, $user),
            'next_before' => $hasMore ? $rows->last()['at']->format('Y-m-d\TH:i:s.uP') : null,
        ];
    }

    public function unreadCount(User $user): int
    {
        $seenAt = self::seenAt($user);

        if (!$seenAt) {
            return 0;
        }
        $read = self::readKeys($user);
        $rows = $this->rows($user, 'concerns', null, self::MAX_UNREAD + count($read), $seenAt, StaffUnreadNumber::mutedDeskIds($user));
        $read = [...$read, ...$this->readInChat($rows, $user)];

        return min(self::MAX_UNREAD, $rows->reject(fn (array $row) => in_array(self::readKey($row), $read, true))->count());
    }

    /**
     * The rows the person already read in the chat itself, so reading a chat clears its Activity items as opening them
     * here does: a Verba message up to their read position in that chat, and a Slack channel message (not a reply only
     * in its thread, which the channel read position does not cover) up to their read position in that channel.
     *
     * @param  Collection<int, array{kind: string, source: string, id: int, replies: int, at: Carbon}>  $rows
     *
     * @return array<int, string>
     */
    private function readInChat(Collection $rows, User $user): array
    {
        $verbaIds = $rows->where('source', 'verba')->pluck('id')->all();
        $slackIds = $rows->where('source', 'slack')->where('kind', 'mention')->pluck('id')->all();

        $readVerba = $verbaIds === [] ? [] : DB::table('staff_messages')
            ->join('staff_conversation_participants as reader', fn ($join) => $join->on('reader.staff_conversation_id', '=', 'staff_messages.staff_conversation_id')->where('reader.user_id', $user->id))
            ->whereIn('staff_messages.id', $verbaIds)
            ->whereColumn('staff_messages.created_at', '<=', 'reader.last_read_at')
            ->pluck('staff_messages.id')->map(fn ($id) => (int) $id)->all();

        $readSlack = $slackIds === [] ? [] : DB::table('slack_messages')
            ->join('slack_channel_reads as reader', fn ($join) => $join->on('reader.slack_channel_id', '=', 'slack_messages.slack_channel_id')->where('reader.user_id', $user->id))
            ->whereIn('slack_messages.id', $slackIds)
            ->where(fn ($inChannel) => $inChannel->whereNull('slack_messages.thread_ts')->orWhereColumn('slack_messages.thread_ts', 'slack_messages.ts')->orWhere('slack_messages.subtype', 'thread_broadcast'))
            ->whereColumn('slack_messages.ts', '<=', 'reader.last_read_ts')
            ->pluck('slack_messages.id')->map(fn ($id) => (int) $id)->all();

        return $rows
            ->filter(fn (array $row) => in_array($row['id'], $row['source'] === 'verba' ? $readVerba : ($row['source'] === 'slack' ? $readSlack : []), true))
            ->map(fn (array $row) => self::readKey($row))
            ->values()->all();
    }

    /**
     * @return array<int, string>
     */
    public static function readKeys(User $user): array
    {
        $keys = Arr::get($user->settings, self::READ_SETTING);

        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : [];
    }

    /**
     * An item is read once opened; a new message in the same thread or chat is a new row with its own key, so it is unread again.
     *
     * @param array{kind: string, source: string, id: int} $row
     */
    public static function readKey(array $row): string
    {
        return $row['kind'].'-'.$row['source'].'-'.$row['id'];
    }

    public static function seenAt(User $user): ?Carbon
    {
        $seenAt = Arr::get($user->settings, self::SEEN_SETTING);

        return is_string($seenAt) ? rescue(fn () => Carbon::parse($seenAt), null, false) : null;
    }

    /**
     * @param  list<int>|null  $mutedDeskIds  given only for the unread number, which also leaves out muted Verba chats
     *
     * @return Collection<int, array{kind: string, source: string, id: int, replies: int, at: Carbon}>
     */
    private function rows(User $user, string $kind, ?Carbon $before, int $limit, ?Carbon $after = null, ?array $mutedDeskIds = null): Collection
    {
        $this->mutedDeskIds = $mutedDeskIds;
        $from    = now()->subDays(self::DAYS);
        $from    = $after && $after->gt($from) ? $after : $from;
        $strict  = $after !== null;
        $sources = [];
        if (in_array($kind, ['all', 'concerns', 'mentions'], true)) {
            $sources[] = $this->slackMentions($user, $from, $before, $strict, $limit);
            $sources[] = $this->slackMentions($user, $from, $before, $strict, $limit, SlackChannel::privateVisibleTo($user));
            $sources[] = $this->staffMentions($user, $from, $before, $strict, $limit);
        }
        if (in_array($kind, ['all', 'concerns', 'threads'], true)) {
            $sources[] = $this->slackThreads($user, $from, $before, $strict, $limit);
            $sources[] = $this->staffReplies($user, $from, $before, $strict, $limit);
        }
        if (in_array($kind, ['all', 'dms'], true)) {
            $sources[] = $this->staffDirects($user, $from, $before, $strict, $limit);
        }
        if (in_array($kind, ['all', 'concerns'], true)) {
            $sources[] = $this->callSummaries($user, $from, $before, $strict, $limit);
        }

        return collect($sources)->flatten(1)->sortByDesc(fn (array $row) => $row['at']->format('U.u'))->take($limit)->values();
    }

    /**
     * Mentions in the public channels the person sees, or, with privateVisibleTo as $channels, in the private channels they
     * are a member of right now (INI-723): removed from one, its rows are gone at the next read.
     */
    private function slackMentions(User $user, Carbon $from, ?Carbon $before, bool $strict, int $limit, ?Builder $channels = null): Collection
    {
        $mention = $this->mentionPattern($user);
        if ($mention === null) {
            return collect();
        }

        return $this->between($this->slackMessagesOfOthers($user, $channels), 'sent_at', $from, $before, $strict)
            ->whereRaw("text like '%<@%'")
            ->where('text', '~', $mention)
            ->latest('sent_at')->limit($limit)->get(['id', 'sent_at'])
            ->map(fn (SlackMessage $message) => ['kind' => 'mention', 'source' => 'slack', 'id' => $message->id, 'replies' => 0, 'at' => $message->sent_at]);
    }

    private function slackThreads(User $user, Carbon $from, ?Carbon $before, bool $strict, int $limit): Collection
    {
        $mention = $this->mentionPattern($user);
        $ids     = SlackChannel::linkedSlackIds($user);
        $mine    = fn (string $column) => fn ($mine) => $mine->from('slack_messages as mine')
            ->whereColumn('mine.slack_channel_id', 'slack_messages.slack_channel_id')
            ->whereColumn($column, 'slack_messages.thread_ts')
            ->whereNull('mine.deleted_at')
            ->where(fn ($who) => $who->where('mine.user_id', $user->id)
                ->when($ids, fn ($query) => $query->orWhereIn('mine.slack_user_id', $ids))
                ->when($mention, fn ($query) => $query->orWhere('mine.text', '~', $mention)));

        $answers = $this->between($this->slackMessagesOfOthers($user), 'sent_at', $from, null, $strict)
            ->whereNotNull('thread_ts')->whereColumn('thread_ts', '<>', 'ts')
            ->when($mention, fn (Builder $query) => $query->whereRaw("coalesce(text, '') !~ ?", [$mention]))
            ->where(fn (Builder $query) => $query->whereExists($mine('mine.thread_ts'))->orWhereExists($mine('mine.ts')))
            ->toBase()
            ->selectRaw('id, sent_at, row_number() over (partition by slack_channel_id, thread_ts order by ts desc) as position, count(*) over (partition by slack_channel_id, thread_ts) as replies');

        return DB::query()->fromSub($answers, 'answers')
            ->where('position', 1)
            ->when($before, fn ($query) => $query->where('sent_at', '<', $before))
            ->orderByDesc('sent_at')->limit($limit)->get()
            ->map(fn ($row) => ['kind' => 'thread', 'source' => 'slack', 'id' => (int) $row->id, 'replies' => (int) $row->replies, 'at' => Carbon::parse($row->sent_at)]);
    }

    private function staffMentions(User $user, Carbon $from, ?Carbon $before, bool $strict, int $limit): Collection
    {
        return $this->between($this->staffMessagesOfOthers($user), 'staff_messages.created_at', $from, $before, $strict)
            ->tap(fn (Builder $query) => $this->inDirects($query, false))
            ->whereJsonContains('staff_messages.mentions', $user->id)
            ->latest('staff_messages.created_at')->limit($limit)->get(['staff_messages.id', 'staff_messages.created_at'])
            ->map(fn (StaffMessage $message) => ['kind' => 'mention', 'source' => 'verba', 'id' => $message->id, 'replies' => 0, 'at' => $message->created_at]);
    }

    private function staffReplies(User $user, Carbon $from, ?Carbon $before, bool $strict, int $limit): Collection
    {
        return $this->between($this->staffMessagesOfOthers($user), 'staff_messages.created_at', $from, $before, $strict)
            ->tap(fn (Builder $query) => $this->inDirects($query, false))
            ->whereHas('parent', fn (Builder $parent) => $parent->where('user_id', $user->id))
            ->where(fn (Builder $query) => $query->whereNull('staff_messages.mentions')->orWhereJsonDoesntContain('staff_messages.mentions', $user->id))
            ->latest('staff_messages.created_at')->limit($limit)->get(['staff_messages.id', 'staff_messages.created_at'])
            ->map(fn (StaffMessage $message) => ['kind' => 'thread', 'source' => 'verba', 'id' => $message->id, 'replies' => 1, 'at' => $message->created_at]);
    }

    /**
     * One row per direct message, its newest message by the other person.
     */
    private function staffDirects(User $user, Carbon $from, ?Carbon $before, bool $strict, int $limit): Collection
    {
        $messages = $this->inDirects($this->between($this->staffMessagesOfOthers($user), 'staff_messages.created_at', $from, null, $strict), true)
            ->toBase()
            ->selectRaw('staff_messages.id, staff_messages.created_at, row_number() over (partition by staff_messages.staff_conversation_id order by staff_messages.id desc) as position');

        return DB::query()->fromSub($messages, 'directs')
            ->where('position', 1)
            ->when($before, fn ($query) => $query->where('created_at', '<', $before))
            ->orderByDesc('created_at')->limit($limit)->get()
            ->map(fn ($row) => ['kind' => 'dm', 'source' => 'verba', 'id' => (int) $row->id, 'replies' => 0, 'at' => Carbon::parse($row->created_at)]);
    }

    private function callSummaries(User $user, Carbon $from, ?Carbon $before, bool $strict, int $limit): Collection
    {
        return DB::table('staff_call_recording_reads')
            ->where('user_id', $user->id)
            ->where('updated_at', $strict ? '>' : '>=', $from)
            ->when($before, fn ($query) => $query->where('updated_at', '<', $before))
            ->orderByDesc('updated_at')->limit($limit)->get(['staff_call_recording_id', 'updated_at'])
            ->map(fn ($row) => ['kind' => 'summary', 'source' => 'summary', 'id' => (int) $row->staff_call_recording_id, 'replies' => 0, 'at' => Carbon::parse($row->updated_at)]);
    }

    private function inDirects(Builder $query, bool $isDirect): Builder
    {
        return $query->whereHas('conversation', fn (Builder $conversation) => $isDirect
            ? $conversation->where('type', 'dm')->whereNull('context_type')
            : $conversation->where(fn (Builder $other) => $other->where('type', '<>', 'dm')->orWhereNotNull('context_type')));
    }

    private function between(Builder $query, string $column, Carbon $from, ?Carbon $before, bool $strict): Builder
    {
        return $query->where($column, $strict ? '>' : '>=', $from)
            ->when($before, fn (Builder $query) => $query->where($column, '<', $before));
    }

    private function slackMessagesOfOthers(User $user, ?Builder $channels = null): Builder
    {
        $ids = SlackChannel::linkedSlackIds($user);

        return SlackMessage::query()
            ->whereIn('slack_channel_id', ($channels ?? SlackChannel::visibleTo($user))->select('id'))
            ->when($this->mutedDeskIds, fn (Builder $query, array $muted) => $query->whereNotIn('slack_channel_id', $muted))
            ->where(fn (Builder $query) => $query->whereNull('subtype')->orWhereIn('subtype', array_filter(NotifySlackMentions::SUBTYPES)))
            ->where(fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', '<>', $user->id))
            ->when($ids, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('slack_user_id')->orWhereNotIn('slack_user_id', $ids)));
    }

    private function staffMessagesOfOthers(User $user): Builder
    {
        return StaffMessage::query()
            ->join('staff_conversation_participants as me', fn ($join) => $join->on('me.staff_conversation_id', '=', 'staff_messages.staff_conversation_id')->where('me.user_id', $user->id))
            ->notWrittenBy($user->id)
            ->whereNull('staff_messages.staff_call_id')
            ->when($this->mutedDeskIds !== null, fn (Builder $query) => $query->whereNull('me.muted_at'))
            ->where(fn (Builder $query) => $query->whereNull('me.left_at')->orWhereColumn('staff_messages.created_at', '<=', 'me.left_at'));
    }

    private function mentionPattern(User $user): ?string
    {
        $ids = SlackChannel::linkedSlackIds($user);

        return $ids === [] ? null : '<@('.implode('|', array_map(fn (string $id) => preg_replace('/\W/', '', $id), $ids)).')[|>]';
    }

    /**
     * @param  Collection<int, array{kind: string, source: string, id: int, replies: int, at: Carbon}>  $rows
     * @return list<array<string, mixed>>
     */
    private function present(Collection $rows, User $user): array
    {
        $seenAt = self::seenAt($user);
        $read   = [...self::readKeys($user), ...$this->readInChat($rows, $user)];
        $slack  = SlackMessage::whereIn('id', $rows->where('source', 'slack')->pluck('id'))
            ->with(['channel:id,name', 'user', 'slackUser:id,slack_id,user_id,name,real_name,display_name,is_bot', 'slackUser.user'])->get()->keyBy('id');
        $verba  = StaffMessage::whereIn('id', $rows->where('source', 'verba')->pluck('id'))
            ->with(['user', 'slackAuthor', 'conversation.participants:id,username,contact_name,nickname,image_id'])->get()->keyBy('id');
        $mutedDeskIds = StaffUnreadNumber::mutedDeskIds($user);
        $mutedChatIds = $verba->isEmpty() ? [] : DB::table('staff_conversation_participants')->where('user_id', $user->id)->whereNotNull('muted_at')
            ->whereIn('staff_conversation_id', $verba->pluck('staff_conversation_id')->unique())->pluck('staff_conversation_id')->map(fn ($id) => (int) $id)->all();
        $isMutedRow = fn (array $row) => match ($row['source']) {
            'slack' => in_array((int) $slack->get($row['id'])?->slack_channel_id, $mutedDeskIds, true),
            'verba' => in_array((int) $verba->get($row['id'])?->staff_conversation_id, $mutedChatIds, true),
            default => false,
        };
        $isUnread = fn (array $row) => $seenAt !== null && $row['at']->gt($seenAt) && !in_array(self::readKey($row), $read, true) && !$isMutedRow($row);
        $nodes  = FormatSlackMessages::make()->namingPrivateChannelsFor($user)->handle($slack->values());
        $verbaNodes = \App\Actions\Chat\Staff\Text\ParseVerbaText::make()->handle($verba->values(), $user);
        $summaries = StaffCallRecording::whereIn('id', $rows->where('source', 'summary')->pluck('id'))
            ->with(['call.conversation.participants:id,username,contact_name,nickname,image_id', 'call.meeting'])->get()->keyBy('id');

        return $rows->map(function (array $row) use ($slack, $verba, $summaries, $nodes, $verbaNodes, $user, $isUnread) {
            if ($row['source'] === 'summary') {
                $recording = $summaries->get($row['id']);

                return $recording ? [
                    'key'       => 'summary-'.$recording->id,
                    'kind'      => 'summary',
                    'replies'   => 0,
                    'at'        => $row['at']->toIso8601String(),
                    'is_unread' => $isUnread($row),
                    'read_key'  => self::readKey($row),
                    ...$this->summaryRow($recording, $user),
                ] : null;
            }

            $message = ($row['source'] === 'slack' ? $slack : $verba)->get($row['id']);
            if (!$message) {
                return null;
            }

            return [
                'key'       => $this->key($row, $message),
                'kind'      => $row['kind'],
                'replies'   => $row['replies'],
                'at'        => $row['at']->toIso8601String(),
                'is_unread' => $isUnread($row),
                'read_key'  => self::readKey($row),
                ...($row['source'] === 'slack' ? $this->slackRow($message, $nodes[$message->id] ?? []) : $this->staffRow($message, $user, $verbaNodes[$message->id] ?? [])),
            ];
        })->filter()->values()->all();
    }

    /**
     * A thread or a direct message keeps its key when something new is written in it, so a list never shows it twice.
     *
     * @param  array{kind: string, source: string, id: int, replies: int, at: Carbon}  $row
     */
    private function key(array $row, SlackMessage|StaffMessage $message): string
    {
        return $row['kind'].'-'.$row['source'].'-'.match (true) {
            $row['kind'] === 'thread' && $message instanceof SlackMessage => $message->slack_channel_id.'-'.$message->thread_ts,
            $row['kind'] === 'dm' && $message instanceof StaffMessage     => $message->staff_conversation_id,
            default                                                       => $row['id'],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function slackRow(SlackMessage $message, array $nodes): array
    {
        $isBot  = ($message->slackUser?->is_bot ?? false) || isset($message->data['bot_id']);
        $author = $isBot ? null : ($message->user ?? $message->slackUser?->user);

        return [
            'user_id' => $author?->id,
            'who'    => $author?->chatName() ?? ($message->slackUser?->display_name ?: $message->slackUser?->real_name ?: $message->slackUser?->name ?: __('Someone')),
            'avatar' => $this->avatar($author),
            'where'  => '#'.$message->channel?->name,
            'text'   => Str::limit(Str::squish(RefreshSlackMessageSearch::readableText($nodes, $message->data ?? [])), self::EXCERPT_CHARACTERS),
            'url'    => SearchSlackMessages::messageUrl($message),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    private function staffRow(StaffMessage $message, User $user, array $nodes): array
    {
        $conversation = $message->conversation;
        $body         = (string) $message->body;
        $isGif        = preg_match('#^https://\S+\.(gif|webp)$#i', $body) === 1;

        return [
            'user_id' => $message->user_id,
            'who'    => $message->authorName(),
            'avatar' => $this->avatar($message->user),
            'where'  => $conversation->type === 'dm'
                ? __('Direct message')
                : ($conversation->name ?: $conversation->participants->where('id', '!=', $user->id)->map->chatName()->join(', ')),
            'text'   => match (true) {
                $isGif             => __('GIF'),
                $body !== ''       => Str::limit(Str::squish(\App\Actions\Chat\Staff\Text\ParseVerbaText::plainText($nodes)), self::EXCERPT_CHARACTERS),
                $message->isVoice() => __('Voice message'),
                $message->isFile()  => (string) ($message->file['name'] ?? __('File')),
                !empty($message->attachments) => collect($message->attachments)->pluck('name')->join(', '),
                default            => __('Image'),
            },
            'url'    => route($conversation->isVerbration() ? 'grp.chat.staff.groups.show' : 'grp.chat.staff.show', ['staffConversation' => $conversation->ulid, 'message' => $message->id]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summaryRow(StaffCallRecording $recording, User $user): array
    {
        $call  = $recording->call;
        $other = $call->conversation?->type === 'dm' ? $call->conversation->participants->firstWhere('id', '!=', $user->id) : null;

        return [
            'user_id' => $other?->id,
            'who'    => $other?->chatName() ?? $call->conversation?->name ?? $call->meeting?->title ?? __('Meeting'),
            'avatar' => $this->avatar($other),
            'where'  => __('Call summary'),
            'text'   => $recording->status === StaffCallRecording::STATUS_FAILED
                ? __('No summary for this call')
                : Str::limit(Str::squish((string) ($recording->summary['summary'] ?? '')), self::EXCERPT_CHARACTERS),
            'url'    => route('grp.chat.staff.calls.index', ['summary' => $call->ulid]),
        ];
    }

    private function avatar(?User $user): ?array
    {
        return $user?->image_id ? User::chatAvatarOf($user->imageSources(0, 64)) : null;
    }

    /**
     * @return array{items: list<array<string, mixed>>, next_before: string|null}
     */
    public function asController(ActionRequest $request): array
    {
        $before = $request->validated('before');
        if (self::seenAt($request->user()) === null) {
            MarkVerbaActivitySeen::run($request->user());
        }

        return $this->handle($request->user(), $request->validated('kind', 'all'), $before ? Carbon::parse($before) : null);
    }

    /**
     * @return array{unread: int, call_summaries: int, missed_calls: int}
     */
    public function inUnread(ActionRequest $request): array
    {
        return ['unread' => $this->unreadCount($request->user()), 'call_summaries' => StaffCallRecording::unreadCountFor($request->user()), 'missed_calls' => IndexStaffCalls::unseenMissedCount($request->user())];
    }
}
