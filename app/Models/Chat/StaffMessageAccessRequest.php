<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The one way to open another person's Verba and Slack messages (INI-602): asked by a group administrator for a legal
 * obligation or a formal investigation, approved by a second one, open for ACCESS_HOURS, every look recorded in
 * staff_message_access_views. verbaMessages() and slackMessages() are the only definition of what a request opens.
 *
 * @property int $id
 * @property string $ulid
 * @property int $group_id
 * @property int $subject_user_id
 * @property int $requested_by_user_id
 * @property string $reason
 * @property string $reason_details
 * @property array<int, string> $sources
 * @property Carbon $period_from
 * @property Carbon $period_to
 * @property bool $tell_forbidden
 * @property string|null $tell_forbidden_basis
 * @property string $status
 * @property int|null $approved_by_user_id
 * @property Carbon|null $approved_at
 * @property Carbon|null $expires_at
 * @property int|null $ended_by_user_id
 * @property Carbon|null $ended_at
 * @property Carbon|null $subject_told_at
 */
class StaffMessageAccessRequest extends Model
{
    public const int ACCESS_HOURS = 72;

    public const array REASONS = ['legal_obligation', 'formal_investigation'];

    public const array SOURCES = ['verba', 'slack'];

    /**
     * Group administrator accounts that tools sign in with. One operator could hold two of them and be both
     * administrators, so none of them counts (Raul, 29 Nov 2026).
     */
    public const array TOOL_ACCOUNTS = ['aiku', 'wayan'];

    protected $guarded = [];

    protected $attributes = [
        'status'         => 'pending',
        'tell_forbidden' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (StaffMessageAccessRequest $request) {
            $request->ulid ??= (string) Str::ulid();
        });
    }

    protected function casts(): array
    {
        return [
            'sources'         => 'array',
            'period_from'     => 'date',
            'period_to'       => 'date',
            'tell_forbidden'  => 'boolean',
            'approved_at'     => 'datetime',
            'expires_at'      => 'datetime',
            'ended_at'        => 'datetime',
            'subject_told_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /**
     * A group administrator in their own right: hasRole() and authTo() follow borrowed permissions and help grants, so
     * the person's own roles are read and anyone working with somebody else's access is refused.
     */
    public static function isOwnGroupAdmin(User $user): bool
    {
        return $user->status
            && !self::isToolAccount($user)
            && $user->permissionsLender() === null
            && $user->roles()->where('name', RolesEnum::GROUP_ADMIN->value)->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'id'           => $this->ulid,
            'subject'      => $this->subject->contact_name,
            'requested_by' => $this->requestedBy->contact_name,
            'approved_by'  => $this->approvedBy?->contact_name,
            'reason'       => $this->reason,
            'period_from'  => $this->period_from->toDateString(),
            'period_to'    => $this->period_to->toDateString(),
            'status'       => $this->status === 'approved' && $this->expires_at->isPast() ? 'expired' : $this->status,
            'created_at'   => $this->created_at->toIso8601String(),
        ];
    }

    public static function isToolAccount(User $user): bool
    {
        return in_array(Str::lower($user->username), self::TOOL_ACCOUNTS, true);
    }

    /**
     * Who can give the second approval: every other active group administrator, never the person concerned.
     *
     * @return Collection<int, User>
     */
    public function possibleApprovers(): Collection
    {
        return User::where('group_id', $this->group_id)
            ->where('status', true)
            ->whereNotIn('id', [$this->requested_by_user_id, $this->subject_user_id])
            ->whereHas('roles', fn (Builder $query) => $query->where('name', RolesEnum::GROUP_ADMIN->value))
            ->get()
            ->reject(fn (User $user) => self::isToolAccount($user));
    }

    public function reasonLabel(): string
    {
        return $this->reason === 'legal_obligation' ? __('a legal obligation') : __('a formal investigation');
    }

    public function isOpenTo(User $user): bool
    {
        return $this->status === 'approved'
            && $this->expires_at->isFuture()
            && $this->requested_by_user_id === $user->id
            && $this->group_id === $user->group_id
            && self::isOwnGroupAdmin($user);
    }

    /**
     * The person's own Verba messages, and all messages of the conversations they are in, up to when they left; deleted ones included.
     */
    public function verbaMessages(): Builder
    {
        return StaffMessage::withTrashed()
            ->whereIn('staff_conversation_id', StaffConversation::where('group_id', $this->group_id)->select('id'))
            ->where('staff_messages.created_at', '>=', $this->periodStart())
            ->where('staff_messages.created_at', '<', $this->periodEnd())
            ->where(fn (Builder $query) => $query
                ->where('user_id', $this->subject_user_id)
                ->orWhereExists(fn ($participant) => $participant->selectRaw('1')->from('staff_conversation_participants as participant')
                    ->whereColumn('participant.staff_conversation_id', 'staff_messages.staff_conversation_id')
                    ->where('participant.user_id', $this->subject_user_id)
                    ->where(fn ($stillThere) => $stillThere->whereNull('participant.left_at')->orWhereColumn('staff_messages.created_at', '<=', 'participant.left_at'))));
    }

    /**
     * All messages of the private channels, DMs and group DMs the person is in, plus their own words anywhere else that
     * are not open to everyone: deleted ones, and those in private conversations they have left.
     */
    public function slackMessages(): Builder
    {
        $slackIds = self::slackLinks()->where('user_id', $this->subject_user_id)->pluck('slack_id')->all();

        return SlackMessage::withTrashed()
            ->whereIn('slack_channel_id', SlackChannel::where('group_id', $this->group_id)->select('id'))
            ->where('sent_at', '>=', $this->periodStart())
            ->where('sent_at', '<', $this->periodEnd())
            ->where(fn (Builder $query) => $query
                ->whereIn('slack_channel_id', $this->wholeSlackChannelIds($slackIds))
                ->orWhere(fn (Builder $query) => $query
                    ->whereIn('slack_user_id', $slackIds)
                    ->where(fn (Builder $query) => $query->whereNotNull('deleted_at')->orWhereIn('slack_channel_id', SlackChannel::where('is_public', false)->select('id')))));
    }

    /**
     * @param  array<int, string>|null  $slackIds
     */
    public function wholeSlackChannelIds(?array $slackIds = null): Builder
    {
        $slackIds ??= self::slackLinks()->where('user_id', $this->subject_user_id)->pluck('slack_id')->all();

        return SlackChannel::where('is_public', false)
            ->whereIn('id', SlackChannelMember::whereIn('slack_user_id', $slackIds)->select('slack_channel_id'))
            ->select('id');
    }

    /**
     * Which Slack accounts are which aiku person: linked by the same email or by an engineer, or proven by connecting
     * Slack. Leavers are included, and users.slack_user_id (typed by the person) never counts.
     */
    public static function slackLinks(): \Illuminate\Database\Query\Builder
    {
        $linked = SlackUser::query()->toBase()
            ->join('users', 'users.id', '=', 'slack_users.user_id')
            ->where('slack_users.is_bot', false)
            ->where(fn ($query) => $query->whereNotNull('slack_users.link_confirmed_at')->orWhereRaw('lower(slack_users.email) = lower(users.email)'))
            ->select(['slack_users.user_id', 'slack_users.slack_id']);

        return DB::query()->fromSub($linked->union(SlackConnection::query()->toBase()->select(['user_id', 'slack_user_id as slack_id'])), 'links');
    }

    private function periodStart(): Carbon
    {
        return $this->period_from->copy()->startOfDay();
    }

    private function periodEnd(): Carbon
    {
        return $this->period_to->copy()->addDay()->startOfDay();
    }
}
