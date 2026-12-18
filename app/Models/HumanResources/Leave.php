<?php

namespace App\Models\HumanResources;

use App\Enums\HumanResources\Leave\LeaveStatusEnum;
use App\Models\SysAdmin\User;
use App\Models\Traits\InOrganisation;
use App\Services\HumanResources\LeaveTypeResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $employee_id
 * @property string $employee_name
 * @property \Illuminate\Support\Carbon $start_date
 * @property \Illuminate\Support\Carbon $end_date
 * @property int $duration_days
 * @property string|null $reason
 * @property LeaveStatusEnum $status
 * @property int|null $approved_by
 * @property \Illuminate\Support\Carbon|null $approved_at
 * @property string|null $rejection_reason
 * @property array<array-key, mixed>|null $data
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property bool $is_half_day
 * @property string $session
 * @property string $type
 * @property int|null $leave_type_id
 * @property int|null $cover_employee_id
 * @property bool $cover_has_permissions
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\HumanResources\LeaveApprovalRecord> $approvalRecords
 * @property-read User|null $approver
 * @property-read \App\Models\HumanResources\Employee|null $coverEmployee
 * @property-read \App\Models\HumanResources\Employee|null $employee
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \App\Models\HumanResources\LeaveType|null $leaveType
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Leave newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Leave newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Leave onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Leave query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Leave withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Leave withoutTrashed()
 * @mixin \Eloquent
 */
class Leave extends Model implements HasMedia
{
    use InOrganisation;
    use SoftDeletes;
    use InteractsWithMedia;

    protected $casts = [
        'start_date'   => 'date',
        'end_date'     => 'date',
        'approved_at'  => 'datetime',
        'status'       => LeaveStatusEnum::class,
        'data'         => 'array',
        'is_half_day'  => 'boolean',
        'cover_has_permissions' => 'boolean',
    ];

    protected $guarded = [];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function coverEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'cover_employee_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments')
            ->acceptsMimeTypes(['application/pdf', 'image/jpeg', 'image/png']);
    }

    public function approvalRecords(): HasMany
    {
        return $this->hasMany(LeaveApprovalRecord::class);
    }

    public function canBeApprovedBy(User $user): bool
    {
        return $this->status === LeaveStatusEnum::PENDING && $this->approvalLevelForUser($user) !== null;
    }

    /**
     * The employee may add documents to their own medical leave while it is pending, or once it is approved when its
     * type needs no approval: that leave is approved the moment it is requested (HELP-5344).
     */
    public function isEditableByEmployee(): bool
    {
        if (!LeaveTypeResolver::isMedical($this->leaveType, $this->type)) {
            return false;
        }

        return match ($this->status) {
            LeaveStatusEnum::PENDING  => true,
            LeaveStatusEnum::APPROVED => $this->leaveType && !$this->leaveType->requires_approval,
            default                   => false,
        };
    }

    /**
     * The level a user decides this leave at, null when they may not. One approval settles the request, whatever the
     * level: higher levels are the backups of the first. Nobody decides their own request but an organisation admin.
     */
    public function approvalLevelForUser(User $user): ?int
    {
        $isOwnRequest = (int) $this->employee?->user_id === $user->id;

        if ($isOwnRequest && !$user->authTo("org-admin.$this->organisation_id")) {
            return null;
        }

        return $this->activeApproverLevelsForUser($user)[0] ?? null;
    }

    public function totalApprovalSteps(): int
    {
        return $this->approvalLevels() === [] ? 0 : 1;
    }

    public function completedApprovalSteps(): int
    {
        return $this->totalApprovalSteps() === 1 && $this->approvalRecords()->approved()->exists() ? 1 : 0;
    }

    public function currentApprovalStep(): int
    {
        return $this->totalApprovalSteps();
    }

    public function approvalLevels(): array
    {
        return LeaveApprover::query()
            ->where('organisation_id', $this->organisation_id)
            ->where('is_active', true)
            ->forDepartment($this->employee?->department)
            ->orderBy('sequence_number')
            ->pluck('sequence_number')
            ->map(fn ($level) => (int) $level)
            ->unique()
            ->values()
            ->all();
    }

    public function activeApproverLevelsForUser(User $user): array
    {
        return LeaveApprover::query()
            ->where('organisation_id', $this->organisation_id)
            ->where('is_active', true)
            ->forDepartment($this->employee?->department)
            ->where('user_id', $user->id)
            ->orderBy('sequence_number')
            ->pluck('sequence_number')
            ->map(fn ($level) => (int) $level)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Who is asked to decide this leave: the approvers of the lowest level that has someone to ask. Within a level
     * the approvers of the employee's department come first and those of every department stand in for them. An
     * approver on leave today, or the employee, is skipped, so the next level is asked when a level has nobody left.
     *
     * @return Collection<int, LeaveApprover>
     */
    public function approversToAsk(): Collection
    {
        $approvers = LeaveApprover::query()
            ->where('organisation_id', $this->organisation_id)
            ->where('is_active', true)
            ->forDepartment($this->employee?->department)
            ->where('user_id', '!=', (int) $this->employee?->user_id)
            ->whereHas('user', fn ($query) => $query->where('status', true))
            ->with('user')
            ->orderBy('sequence_number')
            ->get();

        $onLeaveUserIds = self::query()
            ->join('employees', 'employees.id', 'leaves.employee_id')
            ->whereIn('employees.user_id', $approvers->pluck('user_id'))
            ->where('leaves.status', LeaveStatusEnum::APPROVED)
            ->whereDate('leaves.start_date', '<=', today())
            ->whereDate('leaves.end_date', '>=', today())
            ->pluck('employees.user_id');

        $available = $approvers->whereNotIn('user_id', $onLeaveUserIds);
        $level     = ($available->isNotEmpty() ? $available : $approvers)->groupBy('sequence_number')->first() ?? new Collection();
        $ofDepartment = $level->whereNotNull('department');

        return ($ofDepartment->isNotEmpty() ? $ofDepartment : $level)->unique('user_id')->values();
    }
}
