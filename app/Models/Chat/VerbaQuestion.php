<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Actions\Chat\Staff\Assistant\StartVerbaRoutine;
use App\Models\SysAdmin\McpRequest;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A message sent to @Aiku in Verba (INI-460). Who answers is decided once, when it is asked: the person's own assistant
 * when it is connected to the aiku MCP server, our paid API only for people who are not connected. It holds ids, times,
 * tokens and cost, never what was written: the question and its answer are staff messages like any other.
 *
 * @property int $id
 * @property string $ulid
 * @property int $group_id
 * @property int $user_id
 * @property int $staff_message_id
 * @property string $route
 * @property string $status
 * @property bool $is_private_answer
 * @property int|null $answer_message_id
 * @property int|null $verba_agent_id
 * @property string|null $agent_run_hash
 * @property int|null $shared_message_id
 * @property string|null $failure
 * @property string|null $model
 * @property int $model_calls
 * @property int $prompt_tokens
 * @property int $completion_tokens
 * @property float $cost
 * @property array<string, int> $tools
 * @property \Illuminate\Support\Carbon|null $routine_started_at
 * @property int|null $chat_ai_run_id
 * @property \Illuminate\Support\Carbon|null $opened_at
 * @property \Illuminate\Support\Carbon|null $answered_at
 * @property \Illuminate\Support\Carbon|null $shared_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read User $user
 * @property-read StaffMessage|null $message
 * @property-read StaffMessage|null $answer
 * @property-read VerbaAgent|null $agent
 */
class VerbaQuestion extends Model
{
    public const string ROUTE_OWN_ASSISTANT = 'own_assistant';
    public const string ROUTE_API = 'api';

    public const string ROUTE_AIKU_ROUTINE = 'aiku_routine';

    /** A named agent was mentioned: the Verba agents routine answers, and every look-up runs as the asker */
    public const string ROUTE_AGENT = 'agent';

    /** After this long without an answer the asker is told so, and the routine is no longer started for it */
    public const int AGENT_WAIT_MINUTES = 10;

    /** A run keeps its question this long after its last call before another run may take it */
    public const int AGENT_CLAIM_MINUTES = 3;

    public const string STATUS_WAITING = 'waiting';
    public const string STATUS_WORKING = 'working';
    public const string STATUS_ANSWERED = 'answered';
    public const string STATUS_LIMITED = 'limited';
    public const string STATUS_FAILED = 'failed';

    /** A reply in the chat with Aiku the Aiku chat routine left without an answer, such as a thank you */
    public const string STATUS_SKIPPED = 'skipped';

    /** The account the Aiku chat routine signs in with, the only one that may read and answer its replies */
    public const string AIKU_ROUTINE_USERNAME = 'aiku';

    public const int CONNECTED_DAYS = 30;

    protected $guarded = [];

    protected $hidden = ['agent_run_hash'];

    protected $attributes = [
        'tools' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'is_private_answer'  => 'boolean',
            'cost'               => 'float',
            'tools'              => 'array',
            'routine_started_at' => 'datetime',
            'opened_at'          => 'datetime',
            'answered_at'        => 'datetime',
            'shared_at'          => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VerbaQuestion $question) {
            $question->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(StaffMessage::class, 'staff_message_id');
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(StaffMessage::class, 'answer_message_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(VerbaAgent::class, 'verba_agent_id');
    }

    /**
     * Connected = allowed to use MCP and really using it: an assistant switched on but never connected would leave the
     * question waiting for ever.
     */
    public static function isConnected(User $user): bool
    {
        return $user->can_use_mcp
            && McpRequest::where('user_id', $user->id)->where('created_at', '>', now()->subDays(self::CONNECTED_DAYS))->exists();
    }

    public static function routeFor(User $user): ?string
    {
        if (!$user->status || $user->is_bot) {
            return null;
        }
        if (self::isConnected($user)) {
            return self::ROUTE_OWN_ASSISTANT;
        }

        return $user->can_use_verba_ai ? self::ROUTE_API : null;
    }

    /**
     * @return Builder<VerbaQuestion>
     */
    public static function waitingForAikuRoutine(int $groupId): Builder
    {
        return self::where('group_id', $groupId)->where('route', self::ROUTE_AIKU_ROUTINE)->where('status', self::STATUS_WAITING);
    }

    /**
     * @return Builder<VerbaQuestion>
     */
    public static function waitingForAgents(int $groupId): Builder
    {
        return self::where('group_id', $groupId)->where('route', self::ROUTE_AGENT)->where('status', self::STATUS_WAITING)
            ->where('created_at', '>', now()->subMinutes(self::AGENT_WAIT_MINUTES));
    }

    /**
     * @param  Builder<VerbaQuestion>  $query
     */
    public function scopeNotClaimedByAgentRun(Builder $query): void
    {
        $query->where(fn (Builder $question) => $question->whereNull('opened_at')->orWhere('opened_at', '<=', now()->subMinutes(self::AGENT_CLAIM_MINUTES)));
    }

    /**
     * In the chat with Aiku, a reply nobody would answer by itself (no own assistant routine, no API) goes to the Aiku chat
     * routine instead of waiting unread, because Aiku writes there first (notices, messages sent as Aiku).
     */
    public static function routeInAikuChat(User $user): ?string
    {
        if (!$user->status || $user->is_bot) {
            return null;
        }

        $route = self::routeFor($user);

        return $route === self::ROUTE_API || ($route === self::ROUTE_OWN_ASSISTANT && StartVerbaRoutine::isFor($user)) ? $route : self::ROUTE_AIKU_ROUTINE;
    }
}
