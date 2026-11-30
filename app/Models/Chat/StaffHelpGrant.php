<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 01:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Http\Middleware\ApplyBorrowedPermissions;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * "Let a colleague help me" (INI-496): the granter lends their whole access to one colleague for a few minutes, like
 * handing over the keyboard. The helper stays logged in as themselves (so the granter's sign-in and private chats stay
 * out of reach) and every change they make is audited under both names. One open grant per granter
 * (staff_help_grants_one_open_per_granter).
 *
 * @property int $id
 * @property string $ulid
 * @property int $group_id
 * @property int $granter_user_id
 * @property int $helper_user_id
 * @property int|null $staff_conversation_id
 * @property int $minutes
 * @property string $mode
 * @property array|null $mode_log
 * @property int|null $staff_call_id
 * @property Carbon|null $sight_until
 * @property string|null $helper_session
 * @property Carbon $granted_at
 * @property Carbon|null $started_at
 * @property Carbon $expires_at
 * @property Carbon|null $ended_at
 * @property string|null $end_reason
 * @property-read User $granter
 * @property-read User $helper
 */
class StaffHelpGrant extends Model
{
    public const int DEFAULT_MINUTES = 15;

    public const array MINUTES = [15, 30, 60];

    /** The helper acts only while the granter really sees the helper's screen, in the call the help started in */
    public const string MODE_SEEN = 'seen';

    /** The granter chose to let the helper carry on when the picture, the call or the connection is lost */
    public const string MODE_TRUST = 'trust';

    public const array MODES = [self::MODE_SEEN, self::MODE_TRUST];

    /** How long one "I can see it" lasts. After that help is on hold, and after HOLD_SECONDS more it ends. */
    public const int SIGHT_SECONDS = 5;

    public const int HOLD_SECONDS = 60;

    public const int PULSE_SECONDS = 2;

    public const string STATE_OFFERED = 'offered';
    public const string STATE_ACTIVE = 'active';
    public const string STATE_HOLD = 'hold';
    public const string STATE_ENDED = 'ended';

    public const string REQUEST_ATTRIBUTE = 'staff_help_grant_id';

    public const string CALL_ENDED = 'call_ended';
    public const string SIGHT_LOST = 'sight_lost';
    public const string ENDED_BY_GRANTER = 'ended_by_granter';
    public const string STOPPED_BY_HELPER = 'stopped_by_helper';
    public const string HELPER_LOGGED_OUT = 'helper_logged_out';
    public const string ACCOUNT_DEACTIVATED = 'account_deactivated';
    public const string REPLACED = 'replaced';
    public const string EXPIRED = 'expired';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'granted_at' => 'datetime',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at'   => 'datetime',
            'sight_until' => 'datetime',
            'mode_log'   => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (StaffHelpGrant $grant) {
            $grant->ulid ??= Str::ulid()->toBase32();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granter_user_id');
    }

    public function helper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'helper_user_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(StaffConversation::class, 'staff_conversation_id');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }

    /**
     * Why this grant may not lend the granter's access to $helper right now, or null when it may. Checked on every
     * request, so deactivating either account or reaching the time limit takes effect at once.
     */
    public function refusalFor(User $helper): ?string
    {
        if ($this->ended_at !== null) {
            return $this->end_reason ?? self::EXPIRED;
        }
        if (!$this->expires_at->isFuture()) {
            return self::EXPIRED;
        }
        if ($this->helper_user_id !== $helper->id || $this->group_id !== $helper->group_id) {
            return 'not_the_helper';
        }
        if (!$helper->status || !$this->granter?->status) {
            return self::ACCOUNT_DEACTIVATED;
        }
        if ($this->started_at !== null && $this->mode === self::MODE_SEEN) {
            if (!$this->callIsOn()) {
                return self::CALL_ENDED;
            }
            if (!$this->sight_until || $this->sight_until->copy()->addSeconds(self::HOLD_SECONDS)->isPast()) {
                return self::SIGHT_LOST;
            }
        }

        return null;
    }

    /**
     * Only asked once refusalFor() is null. Nothing has to run for help to stop: without a fresh "I can see it" the
     * time simply passes.
     */
    public function isOnHold(): bool
    {
        return $this->mode === self::MODE_SEEN && !$this->sight_until?->isFuture();
    }

    public function state(): string
    {
        return match (true) {
            $this->ended_at !== null    => self::STATE_ENDED,
            $this->started_at === null  => self::STATE_OFFERED,
            $this->isOnHold()           => self::STATE_HOLD,
            default                     => self::STATE_ACTIVE,
        };
    }

    /**
     * Ends the grant in the database if it may no longer lend anything, so what people read matches what is enforced.
     */
    public function settle(): self
    {
        $refusal = $this->refusalFor($this->helper);
        if ($refusal !== null) {
            $this->end($refusal);
        }

        return $this;
    }

    /**
     * Who may act is never read from a replica: one that lags would keep ended help going.
     */
    public static function current(int $id): ?self
    {
        return self::onWriteConnection()->with(['granter', 'helper'])->find($id);
    }

    /**
     * The live call of the help's own direct conversation with both people in it, the helper from this very browser:
     * the screen the granter watches has to belong to the browser that gets the access.
     */
    public function sharedCall(?string $helperSession): ?StaffCall
    {
        return $this->callsWithBoth($helperSession)->where('staff_conversation_id', $this->staff_conversation_id)->first();
    }

    private function callIsOn(): bool
    {
        return $this->staff_call_id !== null && $this->callsWithBoth($this->helper_session)->whereKey($this->staff_call_id)->exists();
    }

    private function callsWithBoth(?string $helperSession): Builder
    {
        return StaffCall::onWriteConnection()
            ->whereNull('ended_at')
            ->whereNotNull('staff_conversation_id')
            ->whereHas('presentUsers', fn (Builder $query) => $query->where('users.id', $this->granter_user_id))
            ->whereHas('presentUsers', fn (Builder $query) => $query->where('users.id', $this->helper_user_id)->where('staff_call_participants.browser_session', $helperSession ?? ''));
    }

    /**
     * Somebody left the call or it ended: rejoining a moment later must not bring the help back.
     */
    public static function endForCall(StaffCall $call, ?User $whoLeft = null): void
    {
        self::onWriteConnection()
            ->where('staff_call_id', $call->id)
            ->where('mode', self::MODE_SEEN)
            ->whereNotNull('started_at')
            ->whereNull('ended_at')
            ->when($whoLeft, fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->where('granter_user_id', $whoLeft->id)->orWhere('helper_user_id', $whoLeft->id)
            ))
            ->get()
            ->each(fn (StaffHelpGrant $grant) => $grant->end(self::CALL_ENDED));
    }

    public static function sessionHash(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /**
     * @return array<int, array{mode: string, at: string}>
     */
    public function modeLogWith(string $mode): array
    {
        return [...($this->mode_log ?? []), ['mode' => $mode, 'at' => now()->toIso8601ZuluString()]];
    }

    /**
     * The grant the current request is using, null when nobody is helping.
     */
    public static function currentId(): ?int
    {
        return Context::getHidden(ApplyBorrowedPermissions::AUDIT_CONTEXT_KEY)['help_grant_id'] ?? null;
    }

    /**
     * @param iterable<User> $users whose sign-in, permissions or job positions are about to change
     */
    public static function wouldOutlastHelp(iterable $users): bool
    {
        $grant = ($grantId = self::currentId()) ? self::find($grantId) : null;

        return $grant && collect($users)->pluck('id')->intersect([$grant->granter_user_id, $grant->helper_user_id])->isNotEmpty();
    }

    /**
     * Call it before the first write, so a refused change leaves nothing half done.
     *
     * @param iterable<User> $users
     */
    public static function refuseLastingChange(iterable $users): void
    {
        abort_if(self::wouldOutlastHelp($users), 403, __('Not while helping: this would last after the help ends'));
    }

    public function end(string $reason): void
    {
        if ($this->ended_at !== null) {
            return;
        }

        $endedAt = $reason === self::SIGHT_LOST ? ($this->sight_until ?? $this->started_at)->copy()->addSeconds(self::HOLD_SECONDS)->min(now()) : now();
        if ($this->expires_at->lte($endedAt)) {
            $endedAt = $this->expires_at;
            $reason  = self::EXPIRED;
        }

        self::whereKey($this->id)->whereNull('ended_at')->update(['ended_at' => $endedAt, 'end_reason' => $reason]);
        $this->setRawAttributes(self::onWriteConnection()->find($this->id)->getAttributes(), true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toBanner(): array
    {
        return [
            'ulid'         => $this->ulid,
            'state'        => $this->state(),
            'mode'         => $this->mode,
            'end_reason'   => $this->end_reason,
            'pulse_seconds' => self::PULSE_SECONDS,
            'conversation_ulid' => $this->conversation?->ulid,
            'granter'      => $this->granter->only(['id', 'username', 'contact_name']),
            'helper'       => $this->helper->only(['id', 'username', 'contact_name']),
            'started_at'   => $this->started_at?->toIso8601ZuluString(),
            'expires_at'   => $this->expires_at->toIso8601ZuluString(),
            'record_url'   => route('grp.chat.staff.help.show', $this->ulid),
        ];
    }
}
