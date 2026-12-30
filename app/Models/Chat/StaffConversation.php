<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Actions\Tasks\GetAikuAssistant;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use App\Models\Traits\HasImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

/**
 * @property int $id
 * @property int $group_id
 * @property string $ulid
 * @property string $type
 * @property string|null $name
 * @property string|null $dm_key
 * @property \Illuminate\Support\Carbon|null $last_message_at
 * @property array<int, string>|null $team_job_position_codes
 * @property array<int, int>|null $team_organisation_ids
 * @property string|null $team_region
 * @property int|null $team_parent_id
 * @property array{colour?: string, icon?: string, initials?: string}|null $crest
 * @property int|null $image_id
 * @property \Illuminate\Support\Carbon|null $team_archived_at
 * @property bool $team_everyone
 * @property array<int, string>|null $team_departments
 * @property array<int, int>|null $team_user_ids
 * @property bool $team_is_project
 * @property bool $is_alerts_feed
 * @property int|null $slack_channel_id
 * @property int|null $created_by_user_id
 * @property bool $members_can_invite
 */
class StaffConversation extends Model implements HasMedia
{
    use HasImage;

    public const array OPS_CONTEXTS = ['StaffTask', 'Order', 'DeliveryNote', 'PickingSession', 'ReturnDeliveryNote', 'Ticket'];

    public const string PRECISE_DATE_FORMAT = 'Y-m-d H:i:s.uP';

    public const array TEAM_CREST_ICONS = ['shield', 'headset', 'truck', 'shopping-cart', 'calculator', 'crown', 'box', 'users', 'star', 'globe', 'heart', 'bolt', 'futbol', 'industry', 'store'];

    protected $guarded = [];

    protected $dateFormat = self::PRECISE_DATE_FORMAT;

    protected $casts = [
        'last_message_at'         => 'datetime',
        'team_job_position_codes' => 'array',
        'team_organisation_ids'   => 'array',
        'crest'                   => 'array',
        'team_archived_at'        => 'datetime',
        'team_everyone'           => 'boolean',
        'team_departments'        => 'array',
        'team_user_ids'           => 'array',
        'team_is_project'         => 'boolean',
        'is_open'                 => 'boolean',
        'is_alerts_feed'          => 'boolean',
        'members_can_invite'      => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (StaffConversation $conversation) {
            $conversation->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'staff_conversation_participants')
            ->withPivot('last_read_at', 'last_delivered_at', 'left_at', 'is_watching', 'wallpaper', 'muted_at')
            ->withTimestamps();
    }

    public function events(): HasMany
    {
        return $this->hasMany(StaffConversationEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function activeParticipants(): BelongsToMany
    {
        return $this->participants()->wherePivotNull('left_at');
    }

    /**
     * Joining again clears a previous leave, so the whole history is theirs to read once more.
     *
     * @param array<int, int> $userIds
     */
    public function addParticipants(array $userIds): void
    {
        $userIds = array_values(array_unique(array_filter($userIds)));
        if (!$userIds) {
            return;
        }

        $this->participants()->syncWithoutDetaching($userIds);
        $this->participants()->newPivotStatement()
            ->where('staff_conversation_id', $this->id)
            ->whereIn('user_id', $userIds)
            ->whereNotNull('left_at')
            ->update(['left_at' => null, 'archived_at' => null, 'stayed_out_at' => null]);
    }

    /**
     * People told about a work chat (asked for help, sent a new ETA) start watching it, joining it if they were never in it.
     * Someone taken off the chat is left out.
     *
     * @param array<int, int> $userIds
     */
    public function watchFor(array $userIds): void
    {
        $userIds = array_values(array_unique(array_filter($userIds)));
        if (!$userIds) {
            return;
        }

        $knownUserIds = $this->participants()->newPivotStatement()
            ->where('staff_conversation_id', $this->id)
            ->whereIn('user_id', $userIds)
            ->pluck('user_id')
            ->all();

        $this->addParticipants(array_diff($userIds, $knownUserIds));

        $this->participants()->newPivotStatement()
            ->where('staff_conversation_id', $this->id)
            ->whereIn('user_id', $userIds)
            ->whereNull('left_at')
            ->update(['is_watching' => true]);
    }

    /**
     * Someone taken off keeps the history up to that moment but gets nothing new and cannot write.
     *
     * @param array<int, int> $userIds
     */
    public function removeParticipants(array $userIds): void
    {
        $userIds = array_values(array_unique(array_filter($userIds)));
        if (!$userIds) {
            return;
        }

        $this->participants()->newPivotStatement()
            ->where('staff_conversation_id', $this->id)
            ->whereIn('user_id', $userIds)
            ->whereNull('left_at')
            ->update(['left_at' => now()->format(self::PRECISE_DATE_FORMAT)]);
    }

    public function leftAtFor(User $user): ?string
    {
        return $this->participants()->where('users.id', $user->id)->first()?->pivot?->left_at;
    }

    public function isActiveParticipant(User $user): bool
    {
        return $this->activeParticipants()->where('users.id', $user->id)->exists();
    }

    /**
     * A direct message with the Aiku assistant carries notifications only: the person reads it and cannot answer.
     */
    public function isBotDirect(): bool
    {
        return $this->type === 'dm' && $this->participants->contains('username', GetAikuAssistant::USERNAME);
    }

    /**
     * One DM system (Raul, 2 Dec 2026, INI-635): someone who has not joined Verba writes no 1:1 message in aiku, on any route
     * (web, mobile, scheduled, assistants). The chat with Aiku stays open. Task actions and automatic messages call
     * SendStaffMessage::handle() directly and are not affected.
     */
    public function isDirectClosedTo(User $user): bool
    {
        return $this->type === 'dm' && !$this->isBotDirect() && \App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::joinPending($user, ignoreJoinLater: true) !== null;
    }

    public function isOpsClosedTo(User $user): bool
    {
        return in_array($this->context_type, self::OPS_CONTEXTS, true) && \App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::opsClosedFor($user);
    }

    public function isWriteClosedTo(User $user): bool
    {
        return $this->isDirectClosedTo($user) || $this->isOpsClosedTo($user);
    }

    public function canBeWrittenToBy(User $user): bool
    {
        return $this->isActiveParticipant($user)
            || ($this->context_type === 'StaffTask' && $this->group_id === $user->group_id && StaffTask::isSupervisor($user))
            || $this->isTaskSentToDepartmentOf($user);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(StaffMessage::class);
    }

    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    public function slackChannel(): BelongsTo
    {
        return $this->belongsTo(SlackChannel::class);
    }

    public function hasParticipant(User $user): bool
    {
        return $this->participants()->where('users.id', $user->id)->exists();
    }

    /**
     * A named group about no record: a private group that only the people invited see, shown on its own Verba tab.
     */
    public function isVerbration(): bool
    {
        return $this->type === 'group' && $this->context_type === null && filled($this->name);
    }

    /**
     * The group's Alerts feed (INI-665): engineers and group admins are in it by their positions, only Aiku starts a
     * message there, and people answer an alert by replying to it.
     */
    public function isAlertsFeed(): bool
    {
        return (bool) $this->is_alerts_feed;
    }

    /**
     * A V·Team: members come only from job positions (SyncStaffTeamMembers), nobody is invited by hand. Someone may leave, and
     * then stays out until they join again (Louis, 29 Dec 2026).
     */
    public function isTeam(): bool
    {
        return $this->team_job_position_codes !== null;
    }

    /**
     * A private V·Desk that lives in aiku (INI-703): its members are invited here, not taken from positions or from a
     * Slack channel.
     */
    public function isAikuDesk(): bool
    {
        return $this->isVerbration() && !$this->isTeam() && !$this->isAlertsFeed() && $this->slack_channel_id === null;
    }

    public function isCreatedBy(User $user): bool
    {
        return $this->created_by_user_id !== null && $this->created_by_user_id === $user->id;
    }

    /**
     * The creator of an aiku V·Desk always invites; the other members only while the creator lets them (INI-761).
     */
    public function mayInvite(User $user): bool
    {
        return $this->isAikuDesk() && $this->isActiveParticipant($user) && ($this->isCreatedBy($user) || $this->members_can_invite !== false);
    }

    /**
     * Only the creator of an aiku V·Desk removes people, changes who may invite and sets its photo (INI-761).
     */
    public function isManagedBy(User $user): bool
    {
        return $this->isAikuDesk() && $this->isCreatedBy($user) && $this->isActiveParticipant($user);
    }

    /**
     * An open channel lives only in aiku: anyone in the group may find and join it, but reading still needs joining,
     * so every read path keeps its membership check. A V·Team is offered only to someone it takes in who left it, also a
     * Verba guest, who finds no open channel.
     */
    public function scopeOpenChannelsJoinableBy(Builder $query, User $user): Builder
    {
        return $query->where('group_id', $user->group_id)
            ->where('type', 'group')
            ->whereNull('context_type')
            ->whereNotNull('name')
            ->where(fn (Builder $joinable) => $joinable
                ->when(self::mayJoinOpenChannels($user), fn (Builder $open) => $open->where(fn (Builder $open) => $open->where('is_open', true)->whereNull('team_job_position_codes')))
                ->orWhere(fn (Builder $team) => $team->whereNotNull('team_job_position_codes')->whereNull('team_archived_at')
                    ->whereHas('participants', fn (Builder $participants) => $participants->where('users.id', $user->id)->whereNotNull('staff_conversation_participants.stayed_out_at'))))
            ->whereDoesntHave('participants', fn (Builder $participants) => $participants->where('users.id', $user->id)->whereNull('staff_conversation_participants.left_at'));
    }

    /**
     * Who may be invited to a V·Desk (INI-703): anyone in aiku with no Slack account, and Slack people only once they have
     * opted in to Verba, so the invite is a reason to opt in rather than a desk they never see.
     */
    public static function isInvitable(User $user): bool
    {
        return SlackChannel::linkedSlackIds($user) === []
            || SlackConnection::where('user_id', $user->id)->whereNotNull('private_consented_at')->whereNull('revoked_at')->exists();
    }

    public static function mayJoinOpenChannels(User $user): bool
    {
        return $user->status && !$user->isVerbaGuest();
    }

    public function scopeTeams(Builder $query): Builder
    {
        return $query->whereNotNull('team_job_position_codes');
    }

    public function scopeLiveTeams(Builder $query): Builder
    {
        return $query->teams()->whereNull('team_archived_at');
    }

    /**
     * Any group can be left: a V·Desk kept in Verba, a V·Team, a group without a name and a V·Ops chat. Not a direct chat, the
     * Alerts feed, nor a closed V·Desk connected to Slack, which is left in Slack. Someone who asked for, does or helps with a task stays in its chat while it is theirs.
     */
    public function mayBeLeftBy(User $user): bool
    {
        if ($this->type !== 'group' || $this->team_archived_at !== null || $this->isAlertsFeed() || ($this->slack_channel_id !== null && !$this->is_open)) {
            return false;
        }

        $task = $this->context_type === 'StaffTask' ? $this->context : null;

        return !$task || !in_array($user->id, [$task->requester_id, $task->assignee_id, ...$task->collaborators->pluck('id')->all()], true);
    }

    /**
     * Supervisors read and write in any task thread without joining it, so they are not notified unless they subscribe.
     */
    public function canBeAccessedBy(User $user): bool
    {
        return $this->hasParticipant($user)
            || ($this->context_type === 'StaffTask' && $this->group_id === $user->group_id && StaffTask::isSupervisor($user))
            || $this->isTaskSentToDepartmentOf($user)
            || $this->isTaskInProjectOf($user);
    }

    /**
     * The owner and team of a project read and write in the threads of its tasks, where the answers the project waits on are given.
     */
    private function isTaskInProjectOf(User $user): bool
    {
        return $this->context_type === 'StaffTask'
            && $this->group_id === $user->group_id
            && StaffTask::query()->whereKey($this->context_id)->whereIn('ticket_project_id', StaffTask::projectIdsOf($user))->exists();
    }

    /**
     * The department a task was sent to reads and writes in its thread before anyone takes it, so they can ask the requester first.
     */
    private function isTaskSentToDepartmentOf(User $user): bool
    {
        return $this->context_type === 'StaffTask'
            && $this->group_id === $user->group_id
            && StaffTask::query()->whereKey($this->context_id)->sentToDepartmentsOf($user)->exists();
    }

    public static function dmKey(array $userIds): string
    {
        sort($userIds);

        return implode('-', $userIds);
    }
}
