<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 10 Nov 2026 09:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Production;

use App\Enums\Production\ManufactureOvertime\ManufactureOvertimeCompensationEnum;
use App\Enums\Production\ManufactureOvertime\ManufactureOvertimeDecisionEnum;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A manager's decision on an artisan's overtime for a day, taken ahead with the planned times or after the day: approved,
 * paid or as time off in lieu (TOIL), or not authorised with a reason. Weekend overtime approved as paid is paid at 1.5 x
 * band 0, and so is weekday overtime in a slot the manager set at 1.5 x (HELP-5180); TOIL hours are not paid but owed to the
 * artisan as time off.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $production_id
 * @property int $employee_id
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon $date
 * @property \Illuminate\Support\Carbon|null $planned_start
 * @property \Illuminate\Support\Carbon|null $planned_end
 * @property array<int, array{start: string, end: string, rate: string}>|null $slots the planned slots in UTC, each paid at its rate; null on decisions taken before HELP-5180
 * @property ManufactureOvertimeDecisionEnum $decision
 * @property ManufactureOvertimeCompensationEnum|null $compensation
 * @property string|null $toil_ratio
 * @property string|null $reason
 * @property int|null $decided_clocked_minutes
 * @property int $expected_minutes the shift less its unpaid break when decided
 * @property int|null $approved_minutes
 * @property int|null $decided_by_user_id
 * @property \Illuminate\Support\Carbon|null $decided_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Production $production
 * @property-read Employee $employee
 * @property-read User|null $user
 * @property-read User|null $decidedBy
 * @mixin \Eloquent
 */
class ManufactureOvertime extends Model implements Auditable
{
    use HasHistory;

    public const float WEEKEND_MULTIPLIER = 1.5;

    public const float DEFAULT_TOIL_RATIO = 1.0;

    public const string RATE_NORMAL = 'normal';

    public const string RATE_TIME_AND_HALF = 'time_and_half';

    protected $guarded = [];

    protected array $auditInclude = [
        'planned_start',
        'planned_end',
        'slots',
        'decision',
        'compensation',
        'toil_ratio',
        'reason',
        'approved_minutes',
        'decided_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'date'          => 'date',
            'planned_start' => 'datetime',
            'planned_end'   => 'datetime',
            'slots'         => 'array',
            'decision'      => ManufactureOvertimeDecisionEnum::class,
            'compensation'  => ManufactureOvertimeCompensationEnum::class,
            'decided_at'    => 'datetime',
        ];
    }

    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    public function isPlanned(): bool
    {
        return $this->planned_start !== null && $this->planned_end !== null;
    }

    public function isApproved(): bool
    {
        return $this->decision == ManufactureOvertimeDecisionEnum::APPROVED;
    }

    public function isToil(): bool
    {
        return $this->isApproved() && $this->compensation == ManufactureOvertimeCompensationEnum::TOIL;
    }

    /**
     * The planned slots, earliest first. A decision taken before slots (HELP-5180) has its planned times as one slot, at
     * 1.5 x on a weekend and at the normal rate on a weekday, as it was paid.
     *
     * @return list<array{start: Carbon, end: Carbon, rate: string}>
     */
    public function plannedSlots(): array
    {
        if ($this->slots) {
            return array_map(fn (array $slot) => ['start' => Carbon::parse($slot['start']), 'end' => Carbon::parse($slot['end']), 'rate' => $slot['rate']], $this->slots);
        }

        return $this->isPlanned() ? [['start' => $this->planned_start, 'end' => $this->planned_end, 'rate' => self::defaultRate($this->date->toDateString())]] : [];
    }

    /**
     * Where the working day really ends: approved slots running on from the end of the shift, one after another, move it
     * to the end of the last of them (HELP-5205). A refused decision, or slots apart from the shift end, leave it as it is.
     */
    public function workEndsAt(Carbon $shiftEnd): Carbon
    {
        $end = $shiftEnd->copy();
        if (!$this->isApproved()) {
            return $end;
        }

        foreach ($this->plannedSlots() as $slot) {
            if ($slot['start']->lessThanOrEqualTo($end) && $slot['end']->greaterThan($end)) {
                $end = $slot['end']->copy()->setTimezone($shiftEnd->getTimezone());
            }
        }

        return $end;
    }

    public static function defaultRate(string $date): string
    {
        return Carbon::parse($date)->isWeekend() ? self::RATE_TIME_AND_HALF : self::RATE_NORMAL;
    }

    /**
     * Where the overtime paid at 1.5 x band 0 is: null when all of it is (a weekend day with every slot at 1.5 x or no
     * times planned, as weekend overtime always was), none when it is not paid or every slot is at the normal rate,
     * otherwise the 1.5 x slots, so only the time clocked inside them is at 1.5 x and the rest of the overtime is paid as
     * normal: on a weekday time clocked outside every slot is never at 1.5 x.
     *
     * @return list<array{start: Carbon, end: Carbon, rate: string}>|null
     */
    public function timeAndHalfSlots(): ?array
    {
        if (!$this->isApproved() || $this->compensation != ManufactureOvertimeCompensationEnum::PAID) {
            return [];
        }

        $slots = $this->plannedSlots();
        if (!$slots) {
            return $this->date->isWeekend() ? null : [];
        }

        $timeAndHalf = array_values(array_filter($slots, fn (array $slot) => $slot['rate'] == self::RATE_TIME_AND_HALF));

        return $this->date->isWeekend() && count($timeAndHalf) == count($slots) ? null : $timeAndHalf;
    }

    public function paysTimeAndHalf(): bool
    {
        return $this->timeAndHalfSlots() !== [];
    }

    /**
     * The overtime of a day this decision covers: what was clocked beyond the shift as it was when decided, up to the
     * minutes approved. Time clocked beyond that is paid as normal hours and the day is flagged.
     */
    public function coveredMinutes(int $clockedMinutes): int
    {
        return min(max(0, $clockedMinutes - $this->expected_minutes), (int) $this->approved_minutes);
    }

    public static function toilRatio(Production $production): float
    {
        return (float) ($production->settings['toil_ratio'] ?? self::DEFAULT_TOIL_RATIO);
    }

    /**
     * TOIL owed to each artisan up to a day: the overtime covered on days approved as TOIL, times the ratio set when it was
     * approved, less the TOIL taken. Days are read as last worked out on Daily hours or Payroll, and where a paid time rule limits the
     * day to its shift the overtime is the time outside the shift the approval covers, as payroll has it.
     *
     * @param  array<int, int>|null  $employeeIds
     * @return array<int, int> minutes keyed by employee id
     */
    public static function toilBalances(Production $production, string $upTo, ?array $employeeIds = null): array
    {
        $earned = DB::table('manufacture_overtimes')
            ->join('manufacture_artisan_days', 'manufacture_artisan_days.manufacture_overtime_id', '=', 'manufacture_overtimes.id')
            ->where('manufacture_overtimes.production_id', $production->id)
            ->where('manufacture_overtimes.decision', ManufactureOvertimeDecisionEnum::APPROVED->value)
            ->where('manufacture_overtimes.compensation', ManufactureOvertimeCompensationEnum::TOIL->value)
            ->where('manufacture_overtimes.date', '<=', $upTo)
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('manufacture_overtimes.employee_id', $employeeIds))
            ->groupBy('manufacture_overtimes.employee_id')
            ->selectRaw('manufacture_overtimes.employee_id, sum(coalesce(round(manufacture_artisan_days.paid_overtime_seconds / 60.0), least(greatest(0, coalesce(manufacture_artisan_days.clocked_minutes, 0) - manufacture_overtimes.expected_minutes), coalesce(manufacture_overtimes.approved_minutes, 0))) * manufacture_overtimes.toil_ratio) as minutes')
            ->pluck('minutes', 'employee_id');

        $taken = ManufactureToilTaken::where('production_id', $production->id)
            ->where('date', '<=', $upTo)
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('employee_id', $employeeIds))
            ->groupBy('employee_id')
            ->selectRaw('employee_id, sum(minutes) as minutes')
            ->pluck('minutes', 'employee_id');

        $balances = [];
        foreach ($earned->keys()->merge($taken->keys())->unique() as $employeeId) {
            $balances[(int) $employeeId] = (int) round((float) ($earned[$employeeId] ?? 0)) - (int) ($taken[$employeeId] ?? 0);
        }

        return $balances;
    }
}
