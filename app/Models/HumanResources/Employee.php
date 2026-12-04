<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Thu, 25 Aug 2022 14:10:34 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia F
 */

namespace App\Models\HumanResources;

use App\Audits\Redactors\EmployeePinRedactor;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\Production\Artisan\ArtisanPayTypeEnum;
use App\Enums\HumanResources\Employee\EmployeeTypeEnum;
use App\Enums\HumanResources\Employee\EmploymentTypeEnum;
use App\Enums\Miscellaneous\GenderEnum;
use App\Models\Production\WorkArea;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasAddress;
use App\Models\Traits\HasAddresses;
use App\Models\Traits\HasAttachments;
use App\Models\Traits\HasHistory;
use App\Models\Traits\HasImage;
use App\Models\Traits\InOrganisation;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use App\Models\Traits\HasSearch;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property string $slug
 * @property string $alias
 * @property string|null $work_email
 * @property string|null $contact_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $identity_document_type
 * @property string|null $identity_document_number
 * @property \Illuminate\Support\Carbon|null $date_of_birth
 * @property GenderEnum|null $gender
 * @property string|null $worker_number
 * @property string|null $job_title
 * @property EmployeeTypeEnum $type
 * @property EmployeeStateEnum $state
 * @property ArtisanPayTypeEnum $artisan_pay_type
 * @property \Illuminate\Support\Carbon|null $guru_since
 * @property \Illuminate\Support\Carbon|null $guru_until
 * @property bool $is_agency_worker
 * @property bool $cares_for_child
 * @property \Illuminate\Support\Carbon|null $employment_start_at
 * @property \Illuminate\Support\Carbon|null $employment_end_at
 * @property array<array-key, mixed>|null $emergency_contact
 * @property array<array-key, mixed>|null $salary
 * @property array<array-key, mixed>|null $working_hours
 * @property numeric $week_working_hours
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $errors
 * @property string|null $pin
 * @property int|null $image_id
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property \Illuminate\Support\Carbon|null $last_fetched_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $delete_comment
 * @property string|null $source_id
 * @property array<array-key, mixed> $migration_data
 * @property int|null $user_id
 * @property int|null $address_id
 * @property string|null $location
 * @property string|null $notes
 * @property int|null $probation_period_days
 * @property string|null $bank_account_name
 * @property string|null $bank_account_number
 * @property string|null $insurance_number
 * @property string|null $religion
 * @property \Illuminate\Support\Carbon|null $contract_start_date
 * @property \Illuminate\Support\Carbon|null $contract_end_date
 * @property string|null $identity_document_issued_by
 * @property bool $allow_shift
 * @property EmploymentTypeEnum $employment_type
 * @property-read \App\Models\HumanResources\EmployeeContract|null $activeContract
 * @property-read \App\Models\Helpers\Address|null $address
 * @property-read Collection<int, \App\Models\Helpers\Address> $addresses
 * @property-read MediaCollection<int, \App\Models\Helpers\Media> $attachments
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Collection<int, \App\Models\HumanResources\Clocking> $clockings
 * @property-read Collection<int, \App\Models\HumanResources\EmployeeContract> $contracts
 * @property-read \App\Models\HumanResources\EmployeeLeaveBalance|null $currentLeaveBalance
 * @property-read string|null $department
 * @property-read Group|null $group
 * @property-read Collection<int, \App\Models\HumanResources\HRAnnouncement> $hrAnnouncements
 * @property-read \App\Models\Helpers\Media|null $image
 * @property-read MediaCollection<int, \App\Models\Helpers\Media> $images
 * @property-read \App\Models\HumanResources\EmployeeHasJobPositions|null $pivot
 * @property-read Collection<int, \App\Models\HumanResources\JobPosition> $jobPositions
 * @property-read \App\Models\HumanResources\EmployeeAnalytics|null $latestAnalytics
 * @property-read Collection<int, \App\Models\HumanResources\EmployeeLeaveBalance> $leaveBalances
 * @property-read MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read Organisation $organisation
 * @property-read \App\Models\Helpers\Media|null $seoImage
 * @property-read \App\Models\HumanResources\EmployeeStats|null $stats
 * @property-read Collection<int, \App\Models\HumanResources\TimeTracker> $timeTrackers
 * @property-read Collection<int, \App\Models\HumanResources\Timesheet> $timesheets
 * @property-read User|null $user
 * @property-read Collection<int, User> $users
 * @property-read Collection<int, \App\Models\HumanResources\Workplace> $workplaces
 * @method static \Database\Factories\HumanResources\EmployeeFactory factory($count = null, $state = [])
 * @method static Builder<static>|Employee newModelQuery()
 * @method static Builder<static>|Employee newQuery()
 * @method static Builder<static>|Employee onlyTrashed()
 * @method static Builder<static>|Employee query()
 * @method static Builder<static>|Employee withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Employee withoutTrashed()
 * @mixin Eloquent
 */
class Employee extends Model implements HasMedia, Auditable
{
    use HasSearch;
    use HasSlug;
    use HasAddress;
    use HasAddresses;
    use SoftDeletes;
    use HasImage;
    use HasAttachments;
    use HasFactory;
    use HasHistory;
    use InOrganisation;
    use InteractsWithMedia;

    public const array AVATAR_RELATIONS = ['image', 'user.image'];

    public const int AVATAR_SIZE = 96;

    protected $casts = [
        'allow_shift' => 'boolean',
        'week_working_hours' => 'decimal:2',
        'data' => 'array',
        'errors' => 'array',
        'salary' => 'array',
        'working_hours' => 'array',
        'migration_data' => 'array',
        'employment_start_at' => 'datetime:Y-m-d',
        'employment_end_at' => 'datetime:Y-m-d',
        'date_of_birth' => 'datetime:Y-m-d',
        'gender' => GenderEnum::class,
        'state' => EmployeeStateEnum::class,
        'type' => EmployeeTypeEnum::class,
        'employment_type' => EmploymentTypeEnum::class,
        'fetched_at' => 'datetime',
        'last_fetched_at' => 'datetime',
        'contract_start_date' => 'date',
        'contract_end_date' => 'date',
        'religion' => 'string',
        'emergency_contact' => 'array',
        'artisan_pay_type' => ArtisanPayTypeEnum::class,
        'guru_since' => 'date',
        'guru_until' => 'date',
        'is_agency_worker' => 'boolean',
        'cares_for_child' => 'boolean',
        'development_on_tablet' => 'boolean',
        'development_on_tablet_until' => 'date',
    ];
    //ss

    protected $attributes = [
        'data' => '{}',
        'errors' => '{}',
        'salary' => '{}',
        'artisan_pay_type' => 'piece_rate',
        'working_hours' => '{}',
        'migration_data' => '{}',
        'emergency_contact' => '{}'
    ];

    protected $guarded = [];

    public function generateTags(): array
    {
        return ['hr'];
    }

    protected array $auditInclude = [
        'alias',
        'work_email',
        'contact_name',
        'email',
        'phone',
        'identity_document_type',
        'identity_document_number',
        'date_of_birth',
        'gender',
        'worker_number',
        'job_title',
        'type',
        'employment_type',
        'state',
        'employment_start_at',
        'employment_end_at',
        'emergency_contact',
        'pin',
        'bank_account_number',
        'bank_account_name',
        'insurance_number',
        'religion',
        'probation_period_days',
        'artisan_pay_type',
        'is_agency_worker',
        'guru_since',
        'guru_until',
        'development_on_tablet',
        'development_on_tablet_until',
        'cares_for_child',
    ];

    protected array $attributeModifiers = [
        'pin' => EmployeePinRedactor::class,
    ];


    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function () {
                return head(explode(' ', trim($this->contact_name)));
            })
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate()
            ->slugsShouldBeNoLongerThan(128);
    }

    public function jobPositions(): BelongsToMany
    {
        return $this->belongsToMany(JobPosition::class, 'employee_has_job_positions')
            ->using(EmployeeHasJobPositions::class)->withTimestamps()->withPivot(['share', 'scopes']);
    }

    public function getUser(): ?User
    {
        return $this->morphToMany(User::class, 'model', 'user_has_models')->wherePivot('status', true)->withTimestamps()->first();
    }

    public function users(): MorphToMany
    {
        return $this->morphToMany(User::class, 'model', 'user_has_models')->withTimestamps()->withPivot('status');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workAreas(): MorphToMany
    {
        return $this->morphedByMany(WorkArea::class, 'artisanable', 'artisan_assignments')
            ->withPivot('position')
            ->withTimestamps()
            ->orderBy('work_areas.name');
    }

    public function avatarUrl(): ?string
    {
        $owner = $this->image ? $this : ($this->user?->image ? $this->user : null);

        return $owner?->imageSources(self::AVATAR_SIZE, self::AVATAR_SIZE)['original'] ?? null;
    }

    /**
     * @param  iterable<int, int|string|null>  $employeeIds
     * @return \Illuminate\Support\Collection<int, string|null>
     */
    public static function avatarUrlsFor(iterable $employeeIds): \Illuminate\Support\Collection
    {
        $employeeIds = collect($employeeIds)->filter()->unique()->values();

        if ($employeeIds->isEmpty()) {
            return collect();
        }

        return self::query()
            ->whereIn('id', $employeeIds)
            ->select(['id', 'image_id', 'user_id'])
            ->with(self::AVATAR_RELATIONS)
            ->get()
            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->avatarUrl()]);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function workplaces(): BelongsToMany
    {
        return $this->belongsToMany(Workplace::class)->withTimestamps();
    }

    public function stats(): HasOne
    {
        return $this->hasOne(EmployeeStats::class);
    }

    public function leaveBalance()
    {
        return $this->currentLeaveBalance();
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(EmployeeLeaveBalance::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(EmployeeContract::class)->orderBy('start_date');
    }

    public function activeContract(): HasOne
    {
        return $this->hasOne(EmployeeContract::class)
            ->where('start_date', '<=', now()->toDateString())
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString());
            })
            ->orderByDesc('start_date');
    }

    public function currentLeaveBalance(): HasOne
    {
        return $this->hasOne(EmployeeLeaveBalance::class)
            ->whereHas('contract', function ($q) {
                $q->where('start_date', '<=', now()->toDateString())
                  ->where(function ($q2) {
                      $q2->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString());
                  });
            })
            ->where(fn ($q) => $q->whereNull('period_start')->orWhere('period_start', '<=', now()->toDateString()))
            ->where(fn ($q) => $q->whereNull('period_end')->orWhere('period_end', '>=', now()->toDateString()))
            ->orderByRaw('period_start DESC NULLS LAST')
            ->orderByDesc('employee_contract_id')
            ->orderByDesc('id');
    }

    public function latestAnalytics(): HasOne
    {
        return $this->hasOne(EmployeeAnalytics::class)->latestOfMany();
    }

    public function timesheets(): MorphMany
    {
        return $this->morphMany(Timesheet::class, 'subject');
    }

    public function timeTrackers(): MorphMany
    {
        return $this->morphMany(TimeTracker::class, 'subject');
    }

    public function clockings(): MorphMany
    {
        return $this->morphMany(Clocking::class, 'subject');
    }

    public function availableShifts()
    {
        return $this->organisation->workSchedules()->shifts()->where('is_active', true);
    }

    public function workSchedules(): MorphMany
    {
        return $this->morphMany(WorkSchedule::class, 'schedulable');
    }

    public function getDefaultWorkSchedule(): ?WorkSchedule
    {
        return $this->workSchedules()->where('type', 'default')->where('is_active', true)->first();
    }

    /**
     * The hours this employee is actually held to: their own when they have any, otherwise the
     * organisation's. An employee schedule with no days at all says nothing, so it does not
     * override - which is what lets somebody be given a four day week without every other
     * screen deciding they work no days at all.
     */
    public function getEffectiveWorkSchedule(): ?WorkSchedule
    {
        $own = $this->getDefaultWorkSchedule();

        if ($own && $own->days()->exists()) {
            return $own;
        }

        return $this->organisation?->getDefaultWorkSchedule();
    }

    /**
     * The shift this employee was working at the moment given, in the schedule's own time zone: the shift of that
     * day, or the night shift of the day before while it is still running. Null when no schedule says anything
     * about that day; an empty window for a day off.
     *
     * @return array{0: Carbon, 1: Carbon}|array{}|null
     */
    public function shiftWindowOn(Carbon $moment, ?WorkSchedule $schedule = null): ?array
    {
        $schedule ??= $this->getEffectiveWorkSchedule();
        if (!$schedule) {
            return null;
        }

        $timezone = $schedule->timezone?->name ?? $this->organisation?->timezone?->name ?? config('app.timezone');
        $local    = $moment->copy()->setTimezone($timezone);

        $previousNight = $this->scheduledShift($schedule, $local->copy()->subDay(), $timezone);
        if ($previousNight && $local->lessThan($previousNight[1])) {
            return $previousNight;
        }

        $day = $schedule->days->firstWhere('day_of_week', $local->dayOfWeekIso);
        if (!$day) {
            return null;
        }

        return $this->scheduledShift($schedule, $local, $timezone) ?? [];
    }

    /**
     * The shift scheduled for a calendar day and its unpaid breaks: null when no schedule says anything, an empty array for a day off.
     *
     * @return array{start: Carbon, end: Carbon, unpaid_break_minutes: int}|array{}|null
     */
    public function scheduledShiftOn(string $date, ?WorkSchedule $schedule = null): ?array
    {
        $schedule ??= $this->getEffectiveWorkSchedule();
        if (!$schedule) {
            return null;
        }

        $timezone = $schedule->timezone?->name ?? $this->organisation?->timezone?->name ?? config('app.timezone');
        $shift    = $this->scheduledShift($schedule, Carbon::parse($date, $timezone), $timezone);
        if (!$shift) {
            return [];
        }

        $unpaidBreakMinutes = $schedule->days->firstWhere('day_of_week', $shift[0]->dayOfWeekIso)->unpaid_break_minutes;

        return ['start' => $shift[0], 'end' => $shift[1], 'unpaid_break_minutes' => (int) $unpaidBreakMinutes];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function scheduledShift(WorkSchedule $schedule, Carbon $localDay, string $timezone): ?array
    {
        $day = $schedule->days->firstWhere('day_of_week', $localDay->dayOfWeekIso);
        if (!$day || !$day->is_working_day || !$day->start_time || !$day->end_time) {
            return null;
        }

        $start = Carbon::parse($localDay->toDateString().' '.$day->start_time, $timezone);
        $end   = Carbon::parse($localDay->toDateString().' '.$day->end_time, $timezone);
        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function hrAnnouncements(): MorphMany
    {
        return $this->morphMany(HRAnnouncement::class, 'employee');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('contracts')
            ->acceptsMimeTypes(['application/pdf']);
    }

    public function isOnProbation(): bool
    {
        if (!$this->employment_start_at || !$this->probation_period_days) {
            return false;
        }
        $probationEnd = \Carbon\Carbon::parse($this->employment_start_at)->addDays($this->probation_period_days);
        return now()->lessThanOrEqualTo($probationEnd);
    }

    public function getLengthOfService(): ?string
    {
        if (!$this->employment_start_at) {
            return null;
        }

        $start = \Carbon\Carbon::parse($this->employment_start_at);
        $now = now();
        $totalMonths = $start->diffInMonths($now);
        $years = floor($totalMonths / 12);
        $months = $totalMonths % 12;

        if ($years > 0) {
            return $years . ' year' . ($years > 1 ? 's' : '') . ($months > 0 ? ', ' . $months . ' month' . ($months > 1 ? 's' : '') : '');
        }

        if ($months > 0) {
            return $months . ' month' . ($months > 1 ? 's' : '');
        }

        return 'Less than a month';
    }

    public function getCurrentJobTitle(): ?string
    {
        $currentJobPosition = $this->jobPositions()->first();
        return $currentJobPosition?->name;
    }

    public function getCurrentDepartment(): ?string
    {
        $currentJobPosition = $this->jobPositions()->first();
        return $currentJobPosition?->department;
    }

    public function getJobTitleAttribute(): ?string
    {
        $dbValue = $this->getAttributes()['job_title'] ?? null;

        if ($dbValue) {
            return $dbValue;
        }

        return $this->getCurrentJobTitle();
    }

    public function getDepartmentAttribute(): ?string
    {
        return $this->getCurrentDepartment();
    }

    /**
     * Today in the organisation's own time, the day a Development switch with a last day is checked against.
     */
    public static function developmentDay(Organisation $organisation): string
    {
        return now()->setTimezone($organisation->timezone?->name ?? config('app.timezone'))->toDateString();
    }

    /**
     * Whether the tablet offers this artisan Development on no job order: switched on by the Production Manager, up to its last day if one was given (HELP-4648).
     */
    public function canStartDevelopment(): bool
    {
        return $this->development_on_tablet
            && (!$this->development_on_tablet_until || self::developmentDay($this->organisation) <= $this->development_on_tablet_until->toDateString());
    }

    public function isGuruOn(?DateTimeInterface $moment): bool
    {
        if (!$moment || !$this->guru_since) {
            return false;
        }

        $day = Carbon::parse($moment)->utc()->toDateString();

        return $day >= $this->guru_since->toDateString()
            && (!$this->guru_until || $day <= $this->guru_until->toDateString());
    }

    public function toSearchableArray(): array
    {
        return [
            'id'              => (string)$this->id,
            'group_id'        => $this->group_id,
            'organisation_id' => $this->organisation_id,
            'alias'           => (string)$this->alias,
            'contact_name'    => (string)$this->contact_name,
            'worker_number'   => (string)$this->worker_number,
            'job_title'       => (string)$this->job_title,
            'email'           => (string)$this->email,
            'phone'           => (string)$this->phone,
            'state'           => $this->state->value,
            'created_at'      => $this->created_at?->timestamp ?? 0,
        ];
    }

}
