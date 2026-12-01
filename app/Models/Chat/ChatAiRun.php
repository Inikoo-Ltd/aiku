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
