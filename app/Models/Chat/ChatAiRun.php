<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 23 Oct 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Enums\CRM\Livechat\ChatAiRunKindEnum;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * One pass of the AI customer service sweep over the inboxes, so what it did can be read run by run.
 *
 * @property int $id
 * @property int $group_id
 * @property ChatAiRunKindEnum $kind
 * @property array $teams
 * @property string|null $model
 * @property string|null $account
 * @property int|null $started_by_user_id
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $finished_at
 * @property \Illuminate\Support\Carbon|null $last_activity_at
 * @property array $counts
 * @property list<array<string, int|string>>|null $tokens
 * @property bool $found_nothing
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, ChatAiOutcome> $outcomes
 */
class ChatAiRun extends Model
{
    use HasFactory;

    public const int IDLE_MINUTES = 30;

    public const int MONDAY_MAX_CHATS = 40;

    protected $guarded = [];

    protected $attributes = [
        'teams'  => '[]',
        'counts' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'kind'        => ChatAiRunKindEnum::class,
            'teams'       => 'array',
            'counts'      => 'array',
            'tokens'        => 'array',
            'found_nothing' => 'boolean',
            'started_at'  => 'datetime',
            'finished_at'      => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    /**
     * The most chats this run may hold, or null without a limit. It keeps them until it finishes, so
     * that is the most it works, unless it was quiet for so long that another run took some over.
     */
    public function maxChats(): ?int
    {
        return in_array($this->kind, [ChatAiRunKindEnum::HOURLY, ChatAiRunKindEnum::EARLY_SWEEP], true)
            && ClaudeRoutineJobEnum::isMondayBacklog($this->started_at) ? self::MONDAY_MAX_CHATS : null;
    }

    /**
     * Every call that carries the run_id counts: a run that has made none for IDLE_MINUTES (its
     * account ran out of usage, or the session died) no longer keeps its chats from other runs.
     */
    public function recordActivity(): void
    {
        if (!$this->finished_at) {
            $this->update(['last_activity_at' => now()]);
        }
    }

    /**
     * The count_tokens script of the brief (INI-621), kept here for the routines that cannot read the brief, so text
     * staff can edit never reaches the Verba agents account.
     */
    public const string COUNT_TOKENS_SCRIPT = <<<'PYTHON'
import collections, glob, json, os
root = os.path.join(os.environ.get('CLAUDE_CONFIG_DIR') or os.path.expanduser('~/.claude'), 'projects')
seen, files = {}, {}
for path in glob.glob(root + '/**/*.jsonl', recursive=True):
    by = 'workers' if '/subagents/' in path or os.path.basename(path).startswith('agent-') else 'main'
    for line in open(path, errors='ignore'):
        try:
            message = json.loads(line).get('message')
        except Exception:
            continue
        if isinstance(message, dict) and message.get('id') and isinstance(message.get('usage'), dict):
            seen[message['id']] = (by, message.get('model') or 'unknown', message['usage'])
            files[message['id']] = path
rows = collections.defaultdict(lambda: [set(), 0, 0, 0, 0, 0])
for id, (by, model, u) in seen.items():
    split = u.get('cache_creation') or {}
    written, hour = u.get('cache_creation_input_tokens') or 0, split.get('ephemeral_1h_input_tokens') or 0
    counts = [u.get('input_tokens') or 0, max(0, written - hour), hour, u.get('cache_read_input_tokens') or 0, u.get('output_tokens') or 0]
    if sum(counts):
        row = rows[(by, model)]
        row[0].add(files[id])
        row[1:] = [a + b for a, b in zip(row[1:], counts)]
names = ['input', 'cache_write_5m', 'cache_write_1h', 'cache_read', 'output']
print(json.dumps([{'by': by, 'model': model, 'transcripts': len(r[0]), **dict(zip(names, r[1:]))} for (by, model), r in rows.items()]))
PYTHON;

    public static function countTokensGuide(): string
    {
        return "Run this with Bash exactly as it is, once your work is done. It reads only this run's own transcripts and prints only totals. "
            ."Pass the list it prints, unchanged, as tokens. If it fails or prints an empty list, leave tokens out: never estimate them, never try another way, "
            ."and never print anything else from those files.\n\npython3 - <<'PY'\n".self::COUNT_TOKENS_SCRIPT."\nPY";
    }

    /**
     * Closes a run aiku saved when it started the routine (ChatAiRunKindEnum::startedByAiku), once, with what it did.
     *
     * @param  list<array<string, int|string>>|null  $tokens
     */
    public function finishWith(string $result, string $channel, int $done, ?array $tokens): bool
    {
        return self::whereKey($this->id)->whereNull('finished_at')->update([
            'finished_at'      => now(),
            'last_activity_at' => now(),
            'counts'           => json_encode($done > 0 ? [$result => [$channel => $done]] : []),
            'found_nothing'    => $done === 0,
            'tokens'           => $tokens === null ? null : json_encode($tokens),
        ]) === 1;
    }

    /**
     * Counts work that must leave no outcome, as an outcome settles the customer's message and the
     * team would get no draft for it. Locked, as a run's workers report at the same time.
     */
    public function addToCounts(string $what, string $channel): void
    {
        DB::transaction(function () use ($what, $channel) {
            $run    = self::lockForUpdate()->findOrFail($this->id);
            $counts = $run->counts;

            $counts[$what][$channel] = ($counts[$what][$channel] ?? 0) + 1;
            $run->update(['counts' => $counts]);
        });
    }

    /**
     * Narrows a chat query to the chats no other run is still working: unclaimed, claimed by this
     * run, claimed longer ago than ChatSession::AI_CLAIM_HOURS, or claimed by a run that finished
     * or has been quiet for IDLE_MINUTES.
     */
    public static function whereNotClaimedByAnotherRun(Builder $query, ?int $runId): Builder
    {
        $claimColumn = $query->qualifyColumn('ai_claim_run_id');

        return $query->where(fn ($unclaimed) => $unclaimed->whereNull($claimColumn)
            ->when($runId, fn ($mine) => $mine->orWhere($claimColumn, $runId))
            ->orWhere($query->qualifyColumn('ai_claimed_at'), '<', now()->subHours(ChatSession::AI_CLAIM_HOURS))
            ->orWhereNotExists(fn (QueryBuilder $run) => $run->from('chat_ai_runs')
                ->whereColumn('chat_ai_runs.id', $claimColumn)
                ->whereNull('chat_ai_runs.finished_at')
                ->whereRaw('coalesce(chat_ai_runs.last_activity_at, chat_ai_runs.started_at) >= ?', [now()->subMinutes(self::IDLE_MINUTES)])));
    }

    public function outcomes(): HasMany
    {
        return $this->hasMany(ChatAiOutcome::class, 'run_id');
    }
}
