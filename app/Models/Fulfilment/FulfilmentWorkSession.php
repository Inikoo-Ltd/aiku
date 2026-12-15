<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Fulfilment;

use App\Enums\Fulfilment\FulfilmentWorkSession\FulfilmentWorkSessionActivityEnum;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A stretch of time a member of staff spent on fulfilment work (HELP-5242), recorded by a supervisor: ended_at empty
 * means still running, and a person has one running session at most. A session says which part of the time the person
 * clocked went to fulfilment, it is never a clocking: its hours are worked out on every read as the part of it the
 * person was clocked in (SECONDS_SQL), so a lunch off the clock is not counted and a corrected clocking corrects them.
 * Clockings that overlap each other count once. A clock-in never closed runs to now for 18 hours and is ignored after
 * that, so a forgotten clock-out cannot add hours. Somebody with no clocking left during a session counts its whole length.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $fulfilment_id
 * @property int $employee_id
 * @property FulfilmentWorkSessionActivityEnum $activity
 * @property int|null $fulfilment_customer_id
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string|null $note
 * @property int|null $recorded_by_user_id
 * @property Carbon|null $left_running_at closed by aiku with no clock-out to go by: a supervisor sets the real end
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee $employee
 * @property-read Fulfilment $fulfilment
 * @property-read FulfilmentCustomer|null $fulfilmentCustomer
 * @property-read User|null $recordedBy
 */
class FulfilmentWorkSession extends Model
{
    public const string OPEN_CLOCKING_SINCE_SQL = "NOW() - INTERVAL '18 hours'";

    public const string CLOCKED_UNTIL_SQL = 'COALESCE(time_trackers.ends_at, CASE WHEN time_trackers.starts_at >= '.self::OPEN_CLOCKING_SINCE_SQL.' THEN NOW() ELSE time_trackers.starts_at END)';

    public const string SECONDS_SQL = "GREATEST(0, COALESCE(
        (SELECT SUM(EXTRACT(EPOCH FROM (UPPER(clocked) - LOWER(clocked))))
            FROM UNNEST((
                SELECT RANGE_AGG(TSTZRANGE(time_trackers.starts_at, ".self::CLOCKED_UNTIL_SQL."))
                    * TSTZMULTIRANGE(TSTZRANGE(fulfilment_work_sessions.started_at, GREATEST(fulfilment_work_sessions.started_at, COALESCE(fulfilment_work_sessions.ended_at, NOW()))))
                FROM time_trackers
                WHERE time_trackers.subject_type = 'Employee'
                  AND time_trackers.subject_id = fulfilment_work_sessions.employee_id
                  AND time_trackers.deleted_at IS NULL
                  AND time_trackers.starts_at < COALESCE(fulfilment_work_sessions.ended_at, NOW())
                  AND ".self::CLOCKED_UNTIL_SQL." > GREATEST(time_trackers.starts_at, fulfilment_work_sessions.started_at)
            )) AS clocked),
        EXTRACT(EPOCH FROM (COALESCE(fulfilment_work_sessions.ended_at, NOW()) - fulfilment_work_sessions.started_at))
    ))::int";

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'activity'        => FulfilmentWorkSessionActivityEnum::class,
            'started_at'      => 'datetime',
            'ended_at'        => 'datetime',
            'left_running_at' => 'datetime',
            'charged_at'      => 'datetime',
        ];
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNull('fulfilment_work_sessions.ended_at');
    }

    public static function overlapping(int $employeeId, Carbon $startedAt, Carbon $endedAt, ?int $exceptId = null): ?self
    {
        return self::where('employee_id', $employeeId)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where('started_at', '<', $endedAt)
            ->where(fn (Builder $query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', $startedAt))
            ->orderBy('started_at')
            ->first();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function fulfilment(): BelongsTo
    {
        return $this->belongsTo(Fulfilment::class);
    }

    public function fulfilmentCustomer(): BelongsTo
    {
        return $this->belongsTo(FulfilmentCustomer::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function recurringBillTransaction(): BelongsTo
    {
        return $this->belongsTo(RecurringBillTransaction::class);
    }
}
