<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Slack;

use App\Actions\Helpers\MessageForPeople;
use App\Actions\Chat\Staff\Slack\Write\SendSlackMessage;
use App\Actions\Chat\Staff\Slack\Write\UpdateSlackPublicChannel;
use App\Enums\CRM\Livechat\SlackFileStateEnum;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackFile;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackMessageReaction;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageReaction;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The second half of Detach (INI-479): copies a public channel's messages, threads, reactions and files into its
 * conversation in bounded batches, oldest first, so a stopped run carries on where it was (one row per conversation
 * and Slack ts). Then it posts the notice in Slack and archives the channel as the admin who started it, hides the
 * channel from every Slack path, copies what arrived meanwhile and compares the counts. Only then does the open
 * V·Desk appear, with the channel's people in it and their read positions kept. slack_messages rows stay untouched.
 */
class CopyDetachedSlackChannel
{
    use AsAction;

    public const array COPIED_SUBTYPES = ['bot_message', 'thread_broadcast', 'file_share', 'tombstone', 'me_message'];

    public const string STATE_COPYING = 'copying';

    public const string STATE_DONE = 'done';

    public const string STATE_FAILED = 'failed';

    private const int BATCH = 500;

    private const int SECONDS_PER_RUN = 120;

    public string $jobQueue = 'low-priority';

    public int $jobTries = 3;

    public int $jobBackoff = 60;

    public int $jobTimeout = 600;

    public const int STALE_AFTER_MINUTES = 15;

    public function asJob(int $conversationId): void
    {
        $conversation = StaffConversation::with('slackChannel')->find($conversationId);
        if (!$conversation?->slackChannel || ($conversation->slackChannel->detach['state'] ?? null) !== self::STATE_COPYING) {
            return;
        }

        try {
            if (!$this->handle($conversation)) {
                self::dispatch($conversationId);
            }
        } catch (Throwable $exception) {
            $this->report($conversation->slackChannel, ['state' => self::STATE_FAILED, 'reason' => MessageForPeople::of($exception)]);
            if ($conversation->slackChannel->is_private) {
                throw new \RuntimeException('Detach of private channel '.$conversation->slackChannel->id.' stopped: '.$exception::class);
            }

            throw $exception;
        }
    }

    /**
     * True once the channel is detached; false when the time of this run is up and another run carries on. Every step
     * can run again: messages and reactions are copied only where missing, the notice is posted once, and a public
     * channel is hidden from Slack paths only at the very end, so a run that fails leaves it where an admin can start
     * again. Nobody is in the V·Desk before it opens, so the last pass copies every reaction afresh, and one taken back in
     * Slack meanwhile is gone here too. A private channel stays open in Slack (INI-722), so it is hidden as soon as the bulk copy matches, with its
     * readers kept in detach.people: nothing new is stored after that, and the last pass misses nothing.
     */
    public function handle(StaffConversation $conversation, int $secondsPerRun = self::SECONDS_PER_RUN, int $batchSize = self::BATCH): bool
    {
        $channel  = $conversation->slackChannel;
        $deadline = microtime(true) + $secondsPerRun;

        if ($channel->detached_at === null) {
            if (!$this->copyAll($conversation, $channel, $deadline, $batchSize)) {
                return false;
            }
            $this->ensureCountsMatch($conversation, $channel);

            if ($channel->is_private) {
                $this->report($channel, ['people' => $this->peopleJoining($channel->refresh())]);
                $channel->refresh()->update(['detached_at' => now()]);
            } else {
                $this->closeInSlack($conversation, $channel->refresh());
            }
        }
        StaffMessageReaction::whereIn('staff_message_id', StaffMessage::withTrashed()->where('staff_conversation_id', $conversation->id)->select('id'))->delete();
        $this->copyAll($conversation, $channel->refresh(), INF, $batchSize);
        $this->copyChanges($conversation, $channel);
        $this->linkThreads($conversation, $channel);
        $this->ensureCountsMatch($conversation, $channel);

        $this->openToTeam($conversation, $channel);
        if ($channel->detached_at === null) {
            $channel->update(['detached_at' => now()]);
        }
        $this->report($channel, ['state' => self::STATE_DONE, 'finished_at' => now()->toIso8601String(), 'counts' => $this->counts($conversation, $channel)]);

        return true;
    }

    /**
     * Copies whatever is still missing, oldest first: an anti-join rather than a cursor, so a message that reached
     * aiku late with an older ts (history sync, thread backfill) is not skipped. Reactions are filled in for every
     * copied message, also those of a batch that stopped before its reactions.
     */
    private function copyAll(StaffConversation $conversation, SlackChannel $channel, float $deadline, int $batchSize): bool
    {
        do {
            $batch = $this->copyable($channel)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('staff_messages')
                    ->where('staff_messages.staff_conversation_id', $conversation->id)
                    ->whereColumn('staff_messages.slack_ts', 'slack_messages.ts'))
                ->orderBy('ts')
                ->limit($batchSize)
                ->get();
            $this->copyBatch($conversation, $batch);
            $this->report($channel, ['heartbeat_at' => now()->toIso8601String()]);
        } while ($batch->count() === $batchSize && microtime(true) < $deadline);

        if ($batch->count() === $batchSize) {
            return false;
        }
        $this->copyable($channel)->orderBy('id')->chunk($batchSize, fn (Collection $messages) => $this->copyReactions($conversation, $messages));

        return true;
    }

    private function ensureCountsMatch(StaffConversation $conversation, SlackChannel $channel): void
    {
        $counts = $this->counts($conversation, $channel);
        $this->report($channel, ['counts' => $counts]);
        foreach (['messages', 'files'] as $kind) {
            if ($counts[$kind]['slack'] !== $counts[$kind]['aiku']) {
                throw new \RuntimeException("Detach stopped: {$counts[$kind]['slack']} {$kind} in Slack, {$counts[$kind]['aiku']} copied");
            }
        }
    }

    public function copyable(SlackChannel $channel): Builder
    {
        $notice = $channel->detach['notice_ts'] ?? null;

        return SlackMessage::withTrashed()
            ->where('slack_channel_id', $channel->id)
            ->where(fn (Builder $query) => $query->whereNull('subtype')->orWhereIn('subtype', self::COPIED_SUBTYPES))
            ->when($notice, fn (Builder $query) => $query->where('ts', '!=', $notice));
    }

    /**
     * @param  Collection<int, SlackMessage>  $messages
     */
    private function copyBatch(StaffConversation $conversation, Collection $messages): void
    {
        if ($messages->isEmpty()) {
            return;
        }
        $nodes = FormatSlackMessages::make()->handle($messages);
        $files   = SlackFile::whereIn('slack_message_id', $messages->pluck('id'))->where('is_private', (bool) $conversation->slackChannel->is_private)->get()->groupBy('slack_message_id');
        $pinners = $this->aikuUserIds($messages->pluck('pinned_by_slack_user_id')->filter()->unique()->values()->all());

        StaffMessage::insertOrIgnore($messages->map(fn (SlackMessage $message) => $this->row($conversation, $message, $nodes, $files, $pinners))->all());

        $this->copyReactions($conversation, $messages);
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $nodes
     * @param  Collection<int, Collection<int, SlackFile>>  $files
     * @param  array<string, int>  $pinners
     * @return array<string, mixed>
     */
    private function row(StaffConversation $conversation, SlackMessage $message, array $nodes, Collection $files, array $pinners): array
    {
        [$attachments, $missing] = $this->attachments($files->get($message->id, collect()));
        $body = trim(FormatSlackMessages::plainText(self::withLinkAddresses($nodes[$message->id] ?? [])));
        if ($missing !== []) {
            $body = trim($body."\n".implode("\n", array_map(fn (string $name) => __('(:name was not brought over from Slack)', ['name' => $name]), $missing)));
        }

        return [
            'staff_conversation_id' => $conversation->id,
            'user_id'               => $message->user_id,
            'slack_user_id'         => $message->slack_user_id ?? $message->data['bot_id'] ?? $message->data['user'] ?? 'unknown',
            'slack_ts'              => $message->ts,
            'body'                  => $message->subtype === 'tombstone' ? '' : $body,
            'attachments'           => $attachments === [] ? null : json_encode($attachments),
            'is_important'          => false,
            'is_forwarded'          => false,
            'pinned_at'             => $message->pinned_at?->format(StaffConversation::PRECISE_DATE_FORMAT),
            'pinned_by_user_id'     => $pinners[$message->pinned_by_slack_user_id ?? ''] ?? null,
            'created_at'            => $message->sent_at->format(StaffConversation::PRECISE_DATE_FORMAT),
            'updated_at'            => ($message->edited_at ?? $message->sent_at)->format(StaffConversation::PRECISE_DATE_FORMAT),
            'deleted_at'            => $message->deleted_at?->format(StaffConversation::PRECISE_DATE_FORMAT) ?? ($message->subtype === 'tombstone' ? $message->sent_at->format(StaffConversation::PRECISE_DATE_FORMAT) : null),
        ];
    }

    /**
     * What was edited, deleted or pinned in Slack after its message was copied, since the first start: the copy carries the
     * last words, and a deletion there is a deletion here.
     */
    private function copyChanges(StaffConversation $conversation, SlackChannel $channel): void
    {
        $since = $channel->detach['first_started_at'] ?? $channel->detach['started_at'] ?? null;
        if (!$since) {
            return;
        }
        $this->copyable($channel)->where('slack_messages.updated_at', '>', $since)->orderBy('id')->chunk(self::BATCH, function (Collection $messages) use ($conversation) {
            $nodes   = FormatSlackMessages::make()->handle($messages);
            $files   = SlackFile::whereIn('slack_message_id', $messages->pluck('id'))->where('is_private', (bool) $conversation->slackChannel->is_private)->get()->groupBy('slack_message_id');
            $pinners = $this->aikuUserIds($messages->pluck('pinned_by_slack_user_id')->filter()->unique()->values()->all());
            foreach ($messages as $message) {
                $row = Arr::only($this->row($conversation, $message, $nodes, $files, $pinners), ['body', 'attachments', 'pinned_at', 'pinned_by_user_id', 'updated_at', 'deleted_at']);
                StaffMessage::withTrashed()->where('staff_conversation_id', $conversation->id)->where('slack_ts', $message->ts)->toBase()->update($row);
            }
        });
    }

    /**
     * A file copied after its channel was moved (INI-722) joins the message already in the V·Desk. Only the files change:
     * the words may have been edited in Verba since.
     */
    public function refreshFiles(SlackMessage $message): void
    {
        $message      = $message->fresh();
        $conversation = $message?->channel?->staffConversation;
        if (!$conversation) {
            return;
        }
        $files = SlackFile::where('slack_message_id', $message->id)->where('is_private', (bool) $message->channel->is_private)->get()->groupBy('slack_message_id');
        $row   = $this->row($conversation, $message, FormatSlackMessages::make()->handle(collect([$message])), $files, []);
        StaffMessage::withTrashed()->where('staff_conversation_id', $conversation->id)->where('slack_ts', $message->ts)->toBase()->update(['attachments' => $row['attachments']]);
    }

    /**
     * A Slack link with its own label keeps the address next to it, as Verba messages are plain text.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    public static function withLinkAddresses(array $nodes): array
    {
        return array_map(function (array $node) {
            if (($node['type'] ?? null) === 'link' && isset($node['url']) && !in_array($node['text'], [$node['url'], preg_replace('/^mailto:/i', '', $node['url'])], true)) {
                $node['text'] .= ' ('.$node['url'].')';
            }
            foreach (['children', 'blocks', 'footer'] as $key) {
                if (is_array($node[$key] ?? null)) {
                    $node[$key] = self::withLinkAddresses($node[$key]);
                }
            }
            if (is_array($node['items'] ?? null)) {
                $node['items'] = array_map(fn ($item) => is_array($item) ? self::withLinkAddresses($item) : $item, $node['items']);
            }

            return $node;
        }, $nodes);
    }

    /**
     * Files point at their Slack copy rather than being copied again: ShowStaffMessageFile serves them through the
     * message's own member check. Files Slack never let aiku copy are named in the message instead.
     *
     * @param  Collection<int, SlackFile>  $files
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function attachments(Collection $files): array
    {
        $attachments = [];
        $missing     = [];
        foreach ($files as $file) {
            if ($file->state !== SlackFileStateEnum::COPIED) {
                $missing[] = $file->name ?: __('A file');
                continue;
            }
            $attachments[] = [
                'slack_file_id' => $file->id,
                'name'          => $file->name ?: __('File'),
                'size'          => $file->size,
                'mime'          => $file->mime_type,
                'is_image'      => in_array($file->mime_type, CopySlackMessageFile::IMAGE_MIME_TYPES, true),
            ];
        }

        return [$attachments, $missing];
    }

    /**
     * @param  Collection<int, SlackMessage>  $messages
     */
    private function copyReactions(StaffConversation $conversation, Collection $messages): void
    {
        $reactions = SlackMessageReaction::whereIn('slack_message_id', $messages->pluck('id'))->get();
        if ($reactions->isEmpty()) {
            return;
        }
        $staffIds = StaffMessage::withTrashed()->where('staff_conversation_id', $conversation->id)->whereIn('slack_ts', $messages->pluck('ts'))->pluck('id', 'slack_ts');
        $tsById   = $messages->pluck('ts', 'id');
        $emoji    = ResolveSlackEmoji::make()->many($reactions->pluck('name')->unique()->all());
        $userIds  = $this->aikuUserIds($reactions->pluck('slack_user_id')->unique()->all());

        $reactions = $reactions->filter(fn (SlackMessageReaction $reaction) => isset($staffIds[$tsById[$reaction->slack_message_id] ?? '']));
        StaffMessageReaction::insertOrIgnore($reactions->map(function (SlackMessageReaction $reaction) use ($staffIds, $tsById, $emoji, $userIds) {
            $userId = $userIds[$reaction->slack_user_id] ?? null;

            return [
                'staff_message_id' => $staffIds[$tsById[$reaction->slack_message_id]],
                'user_id'          => $userId,
                'slack_user_id'    => $userId ? null : $reaction->slack_user_id,
                'emoji'            => $emoji[$reaction->name]['unicode'] ?? ':'.$reaction->name.':',
                'created_at'       => ($reaction->reacted_at ?? now())->format(StaffConversation::PRECISE_DATE_FORMAT),
                'updated_at'       => ($reaction->reacted_at ?? now())->format(StaffConversation::PRECISE_DATE_FORMAT),
            ];
        })->values()->all());
    }

    /**
     * @param  array<int, string>  $slackUserIds
     * @return array<string, int>
     */
    private function aikuUserIds(array $slackUserIds): array
    {
        return DB::table('slack_users')->whereIn('slack_id', $slackUserIds)->whereNotNull('user_id')->pluck('user_id', 'slack_id')->all()
            + User::whereIn('slack_user_id', $slackUserIds)->pluck('id', 'slack_user_id')->all();
    }

    private function linkThreads(StaffConversation $conversation, SlackChannel $channel): void
    {
        DB::update(
            'update staff_messages reply set parent_id = parent.id
             from slack_messages slack
             join staff_messages parent on parent.staff_conversation_id = ? and parent.slack_ts = slack.thread_ts
             where reply.staff_conversation_id = ? and slack.slack_channel_id = ? and slack.ts = reply.slack_ts
               and slack.thread_ts is not null and slack.thread_ts <> slack.ts and reply.parent_id is null',
            [$conversation->id, $conversation->id, $channel->id]
        );
    }

    /**
     * The notice goes first, so the archive event that follows is the last thing Slack people see in the channel. It is
     * posted once: a run that starts again after Slack refused the archive does not post it twice. Nothing is done in Slack
     * for a private channel (INI-722): no member's token is used without them asking and the bot never stands in, so a Slack
     * owner posts the note and archives it by hand.
     */
    private function closeInSlack(StaffConversation $conversation, SlackChannel $channel): void
    {
        $admin = User::find($channel->detach['by_user_id'] ?? null);
        if ($channel->is_private || $channel->is_archived || !$admin) {
            return;
        }
        if (empty($channel->detach['notice_ts'])) {
            $sent = SendSlackMessage::run($admin, $channel, __('This channel has moved to Verba in aiku: :url. It is archived here; its history is kept in Verba.', ['url' => route('grp.chat.staff.show', $conversation->ulid)]), null, 'detach-'.$channel->id);
            $this->report($channel, ['notice_ts' => $sent['ts'] ?? null]);
        }
        UpdateSlackPublicChannel::run($admin, $channel->refresh(), ['operation' => 'archive']);
    }

    /**
     * The channel's Slack members who are aiku users and may join open V·Desks; for a private channel exactly those who
     * read it today (privateVisibleTo), so nobody gains or loses it by the move. A slack_channel_reads row is no sign of
     * reading: the channel list gives one to every channel it shows, so everyone else joins the open V·Desk themselves.
     *
     * @return list<int>
     */
    public function peopleJoining(SlackChannel $channel): array
    {
        $memberSlackIds = $channel->members()->pluck('slack_user_id')->all();
        $members        = $this->aikuUserIds($memberSlackIds);
        $candidates     = User::whereIn('id', array_values($members))->where('group_id', $channel->group_id)->get();

        if ($channel->is_private) {
            return $candidates->filter(fn (User $user) => $channel->isPrivateVisibleTo($user))->pluck('id')->values()->all();
        }

        return $candidates
            ->filter(fn (User $user) => StaffConversation::mayJoinOpenChannels($user) || ($user->status && array_intersect(SlackChannel::linkedSlackIds($user), $memberSlackIds) !== []))
            ->pluck('id')->values()->all();
    }

    /**
     * What they had read stays read, and someone who never opened it in aiku starts with nothing unread.
     */
    private function openToTeam(StaffConversation $conversation, SlackChannel $channel): void
    {
        $userIds = $channel->is_private ? array_map('intval', $channel->detach['people'] ?? []) : $this->peopleJoining($channel);
        $reads   = DB::table('slack_channel_reads')->where('slack_channel_id', $channel->id)->pluck('last_read_ts', 'user_id');

        $conversation->addParticipants($userIds);
        foreach ($userIds as $userId) {
            $readTs = $reads[$userId] ?? null;
            $conversation->participants()->updateExistingPivot($userId, [
                'last_read_at' => $readTs ? \Illuminate\Support\Carbon::createFromTimestamp((float) $readTs)->format(StaffConversation::PRECISE_DATE_FORMAT) : now()->format(StaffConversation::PRECISE_DATE_FORMAT),
            ]);
        }
        $conversation->update([
            'is_open'         => !$channel->is_private,
            'last_message_at' => $conversation->messages()->max('created_at'),
        ]);
    }

    /**
     * @return array{messages: array{slack: int, aiku: int}, reactions: array{slack: int, aiku: int}, files: array{slack: int, aiku: int}}
     */
    public function counts(StaffConversation $conversation, SlackChannel $channel): array
    {
        $slackIds = $this->copyable($channel)->select('id');
        $aiku     = StaffMessage::withTrashed()->where('staff_conversation_id', $conversation->id)->whereNotNull('slack_ts');

        return [
            'messages'  => ['slack' => $this->copyable($channel)->count(), 'aiku' => (clone $aiku)->count()],
            'reactions' => ['slack' => SlackMessageReaction::whereIn('slack_message_id', $slackIds)->count(), 'aiku' => StaffMessageReaction::whereIn('staff_message_id', (clone $aiku)->select('id'))->count()],
            'files'     => [
                'slack' => SlackFile::whereIn('slack_message_id', $slackIds)->where('is_private', (bool) $channel->is_private)->where('state', SlackFileStateEnum::COPIED)->count(),
                'aiku'  => (int) (clone $aiku)->sum(DB::raw('coalesce(jsonb_array_length(attachments), 0)')),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function report(SlackChannel $channel, array $changes): void
    {
        $channel->refresh()->update(['detach' => [...($channel->detach ?? []), ...$changes]]);
    }
}
