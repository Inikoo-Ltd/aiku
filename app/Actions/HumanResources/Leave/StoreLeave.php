<?php

namespace App\Actions\HumanResources\Leave;

use App\Actions\SysAdmin\User\GetUserCurrentEmployee;
use App\Actions\OrgAction;
use App\Enums\HumanResources\Leave\LeaveStatusEnum;
use App\Enums\HumanResources\Leave\LeaveTypeEnum;
use App\Http\Resources\HumanResources\LeaveResource;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\EmployeeLeaveBalance;
use App\Models\HumanResources\Holiday;
use App\Models\HumanResources\Leave;
use App\Models\HumanResources\LeaveApprovalRecord;
use App\Notifications\LeaveApprovedNotification;
use App\Notifications\LeaveRequestedNotification;
use Illuminate\Support\Facades\Notification;
use App\Models\HumanResources\LeaveType;
use App\Models\HumanResources\Timesheet;
use App\Services\HumanResources\LeaveConcurrencyService;
use App\Services\HumanResources\LeaveTypeResolver;
use App\Services\HumanResources\RestrictedPeriodService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Contracts\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class StoreLeave extends OrgAction
{
    private ?Employee $employee = null;
    private ?LeaveType $selectedLeaveType = null;

    private function resolveEmployee(Request $request): ?Employee
    {
        return GetUserCurrentEmployee::fromRequest($request);
    }

    public function handle(Employee $employee, array $modelData): Leave
    {
        $startDate = Carbon::parse($modelData['start_date']);
        $endDate = Carbon::parse($modelData['end_date']);
        $isHalfDay = (bool)($modelData['is_half_day'] ?? false);
        $session = $modelData['session'] ?? 'Full';
        $durationDays = $isHalfDay ? 1 : $this->calculateDurationDays($startDate, $endDate, $employee);

        $this->selectedLeaveType ??= LeaveTypeResolver::findForOrganisationByCode(
            organisationId: $employee->organisation_id,
            code: (string) $modelData['type'],
            onlyActive: true
        );

        // A leave type that does not require approval is approved as soon as it is requested.
        $autoApproved = $this->selectedLeaveType && !$this->selectedLeaveType->requires_approval;

        $leave = Leave::create([
            'group_id' => $employee->group_id,
            'organisation_id' => $employee->organisation_id,
            'employee_id' => $employee->id,
            'employee_name' => $employee->contact_name,
            'type' => $modelData['type'],
            'leave_type_id' => $this->selectedLeaveType?->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'duration_days' => $durationDays,
            'is_half_day' => $isHalfDay,
            'session' => $session,
            'reason' => $modelData['reason'] ?? null,
            'status' => $autoApproved ? LeaveStatusEnum::APPROVED : LeaveStatusEnum::PENDING,
            'approved_at' => $autoApproved ? now() : null,
        ]);

        if (isset($modelData['attachments'])) {
            foreach ($modelData['attachments'] as $file) {
                $leave->addMedia($file)
                    ->withProperties([
                        'group_id' => $leave->group_id,
                        'type' => 'attachment',
                        'ulid' => (string)Str::ulid(),
                    ])
                    ->toMediaCollection('attachments');
            }
        }

        if ($autoApproved) {
            $balance = ApproveLeave::make()->applyBalanceDeduction($leave);

            if ($leave->organisation->email) {
                Notification::route('mail', $leave->organisation->email)
                    ->notify(new LeaveApprovedNotification($leave, $balance));
            }

            return $leave;
        }

        foreach (LeaveRequestedNotification::sendToApprovers($leave) as $approver) {
            LeaveApprovalRecord::create([
                'leave_id' => $leave->id,
                'approver_id' => $approver->user_id,
                'sequence_number' => $approver->sequence_number,
                'status' => 'pending',
            ]);
        }

        return $leave;
    }

    public function calculateDurationDays(Carbon $startDate, Carbon $endDate, Employee $employee): int
    {
        $days = 0;
        $current = $startDate->copy();

        $holidays = Holiday::query()
            ->where('organisation_id', $employee->organisation_id)
            ->whereDate('from', '<=', $endDate->toDateString())
            ->whereDate('to', '>=', $startDate->toDateString())
            ->get()
            ->flatMap(function ($holiday) {
                $dates = [];
                $day = Carbon::parse($holiday->from);
                $end = Carbon::parse($holiday->to);
                while ($day->lte($end)) {
                    $dates[$day->toDateString()] = true;
                    $day->addDay();
                }

                return $dates;
            });

        while ($current->lte($endDate)) {
            if ($current->isWeekday() && !isset($holidays[$current->toDateString()])) {
                $days++;
            }
            $current->addDay();
        }

        return $days;
    }

    private function leaveTypeValue(?LeaveType $leaveType): float
    {
        if (!$leaveType) {
            return 1.0;
        }

        return $leaveType->deductionValue();
    }

    private function leaveDeduction(Leave $leave): float
    {
        $value = $this->leaveTypeValue($leave->leaveType);
        $deduction = (float) $leave->duration_days * $value;

        if ($leave->is_half_day && $value === 1.0) {
            return 0.5;
        }

        return $deduction;
    }

    public function rules(): array
    {
        $this->employee = $this->resolveEmployee(request());

        $typeRules = ['required', 'string'];
        if ($this->employee) {
            $typeRules[] = Rule::exists('leave_types', 'code')
                ->where(function ($query) {
                    $query
                        ->where('organisation_id', $this->employee->organisation_id)
                        ->where('is_active', true);
                });
        }

        return [
            'organisation' => ['nullable', 'string'],
            'type' => $typeRules,
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_half_day' => ['sometimes', 'boolean'],
            'session' => ['sometimes', Rule::in(['Morning', 'Afternoon', 'Full'])],
            'reason' => ['nullable', 'string', 'max:1000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['nullable', File::types(['pdf', 'jpg', 'jpeg', 'png'])->max(5 * 1024)],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->employee) {
            return;
        }

        if ($validator->errors()->has('start_date') || $validator->errors()->has('end_date')) {
            return;
        }

        $startDate = Carbon::parse(request()->input('start_date'));
        $endDate = Carbon::parse(request()->input('end_date'));
        $type = request()->input('type');

        $this->selectedLeaveType = null;
        if ($type) {
            $this->selectedLeaveType = LeaveTypeResolver::findForOrganisationByCode(
                organisationId: $this->employee->organisation_id,
                code: (string)$type,
                onlyActive: true
            );
        }

        if (!$this->selectedLeaveType) {
            $validator->errors()->add('type', __('The selected leave type is invalid.'));
            return;
        }

        if ($endDate->lt($startDate)) {
            return;
        }

        if ($this->selectedLeaveType->isHalfDay() && !$startDate->isSameDay($endDate)) {
            $validator->errors()->add('end_date', __('A half day leave is for one date only.'));
            return;
        }

        $isHalfDay = (bool)request()->boolean('is_half_day');
        $session = request()->input('session', 'Full');
        if ($isHalfDay && !$startDate->isSameDay($endDate)) {
            $validator->errors()->add('end_date', __('Half day leave must be a single date.'));
            return;
        }
        if ($isHalfDay && !in_array($session, ['Morning', 'Afternoon'], true)) {
            $validator->errors()->add('session', __('Please select Morning or Afternoon for half day leave.'));
            return;
        }

        $requestedPart    = $this->partOfDay((string) $type, $isHalfDay, $session, $this->selectedLeaveType);
        $conflictingLeave = $this->conflictingLeave($this->employee, $startDate, $endDate, $requestedPart);

        if ($conflictingLeave) {
            if ($isHalfDay && $this->partOfDayOf($conflictingLeave) === $requestedPart) {
                $validator->errors()->add('session', __('You already have a :session half-day leave on this date.', ['session' => $session]));
            } elseif ($startDate->isSameDay($endDate)) {
                $validator->errors()->add('start_date', __('You already have a leave request on this date.'));
            } else {
                $validator->errors()->add('start_date', __('You already have a leave request in this period.'));
            }

            return;
        }

        $concurrencyService = new LeaveConcurrencyService();
        $concurrencyConflicts = $concurrencyService->checkOverlap(
            $this->employee,
            $type,
            $startDate,
            $endDate,
            $this->selectedLeaveType
        );

        foreach ($concurrencyConflicts as $conflict) {
            $validator->errors()->add('start_date', $conflict['message']);
            break;
        }

        $hasTimesheet = Timesheet::where('subject_type', 'Employee')
            ->where('subject_id', $this->employee->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->whereNotNull('start_at')
            ->exists();

        if ($hasTimesheet) {
            $validator->errors()->add('start_date', __('You have existing attendance records in this period. Please request an adjustment instead.'));
        }

        $holidayOverlap = Holiday::query()
            ->where('organisation_id', $this->employee->organisation_id)
            ->whereDate('from', '<=', $endDate->toDateString())
            ->whereDate('to', '>=', $startDate->toDateString())
            ->orderBy('from')
            ->first();

        if ($holidayOverlap) {
            $label = $holidayOverlap->label ?: __('Public holiday');
            $validator->errors()->add(
                'start_date',
                __('Leave cannot be submitted for holiday dates. Overlaps with :label (:from - :to).', [
                    'label' => $label,
                    'from' => $holidayOverlap->from->format('Y-m-d'),
                    'to' => $holidayOverlap->to->format('Y-m-d'),
                ])
            );
        }

        $restrictedPeriodService = new RestrictedPeriodService();
        $restrictedPeriodViolation = $restrictedPeriodService->checkRestrictedPeriod(
            $this->employee,
            $type,
            $startDate,
            $endDate,
            $this->selectedLeaveType
        );

        if ($restrictedPeriodViolation) {
            if ($restrictedPeriodViolation['strictness'] === 'block') {
                $validator->errors()->add('start_date', $restrictedPeriodViolation['message']);
            }
        }

        $hasActiveContract = $this->employee->contracts()
            ->where('start_date', '<=', $startDate->toDateString())
            ->where(function ($q) use ($startDate) {
                $q->whereNull('end_date')
                  ->orWhere('end_date', '>=', $startDate->toDateString());
            })
            ->exists();

        if (!$hasActiveContract) {
            $validator->errors()->add(
                'start_date',
                __('You do not have an active contract for the requested leave period.')
            );

            return;
        }

        $durationDays = $this->calculateDurationDays($startDate, $endDate, $this->employee);
        $requestedDays = (float) $durationDays * $this->leaveTypeValue($this->selectedLeaveType);
        if ($isHalfDay && $requestedDays === (float) $durationDays) {
            $requestedDays = 0.5;
        }
        $bucket = LeaveTypeResolver::bucketFromLeaveType($this->selectedLeaveType, (string) $type);

        $balance = EmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('period_start', '<=', $startDate->toDateString())
            ->where(function ($q) use ($startDate) {
                $q->whereNull('period_end')
                  ->orWhere('period_end', '>=', $startDate->toDateString());
            })
            ->whereNotNull('employee_contract_id')
            ->first();

        if (!$balance) {
            $contract = $this->employee->contracts()
                ->where('start_date', '<=', $startDate->toDateString())
                ->where(function ($q) use ($startDate) {
                    $q->whereNull('end_date')
                      ->orWhere('end_date', '>=', $startDate->toDateString());
                })
                ->orderByDesc('id')
                ->first();

            if ($contract) {
                $balance = GenerateEmployeeLeaveBalance::run($contract, GenerateEmployeeLeaveBalance::make()->periodStartFor($contract, $startDate));
            }
        }

        $submittedDaysByBucket = Leave::query()
            ->where('employee_id', $this->employee->id)
            ->when($balance?->period_start, fn ($q) => $q->where('start_date', '>=', $balance->period_start->toDateString()))
            ->when($balance?->period_end, fn ($q) => $q->where('start_date', '<=', $balance->period_end->toDateString()))
            ->with('leaveType')
            ->get()
            ->filter(function (Leave $leave) {
                return $leave->status?->value !== LeaveStatusEnum::REJECTED->value;
            })
            ->sum(function (Leave $leave) use ($bucket) {
                if (LeaveTypeResolver::bucketFromLeaveType($leave->leaveType, $leave->type) !== $bucket) {
                    return 0;
                }

                return $this->leaveDeduction($leave);
            });

        $bucketAllowance = match ($bucket) {
            'annual' => (float) ($balance?->contract?->annual_leave_days ?? 0),
            default => null,
        };

        if ($bucketAllowance !== null) {
            $bucketRemaining = max(0, $bucketAllowance - (float) $submittedDaysByBucket);
            if ($bucketRemaining < $requestedDays) {
                $validator->errors()->add(
                    'duration_days',
                    __('Insufficient leave balance. Remaining balance: :remaining days.', [
                        'remaining' => $bucketRemaining,
                    ])
                );
            }
        }

        if ($bucket === 'annual' && !$validator->errors()->has('duration_days')) {
            $leaveTypeMaxDays = (float) ($this->selectedLeaveType->max_days_per_year ?? PHP_INT_MAX);
            $annualAllowance = min((float) ($balance?->contract?->annual_leave_days ?? 0), $leaveTypeMaxDays);
            $annualRemaining = max(0, $annualAllowance - (float) $submittedDaysByBucket);

            if ($annualRemaining < $requestedDays) {
                $maxDays = $annualAllowance % 1 === 0 ? (int) $annualAllowance : $annualAllowance;
                $validator->errors()->add(
                    'duration_days',
                    __('Maximum for the selected leave type is :max days.', [
                        'max' => $maxDays,
                    ])
                );
            }
        }

        if ($this->selectedLeaveType->max_days_per_year !== null && $bucket !== 'annual' && !$validator->errors()->has('duration_days')) {
            $leaveTypeSubmittedDays = Leave::query()
                ->where('employee_id', $this->employee->id)
                ->where('leave_type_id', $this->selectedLeaveType->id)
                ->when($balance->period_start, fn ($q) => $q->where('start_date', '>=', $balance->period_start->toDateString()))
                ->when($balance->period_end, fn ($q) => $q->where('start_date', '<=', $balance->period_end->toDateString()))
                ->where('status', '!=', LeaveStatusEnum::REJECTED->value)
                ->get()
                ->sum(function (Leave $leave) {
                    return $this->leaveDeduction($leave);
                });

            $leaveTypeAvailable = max(0, (float)$this->selectedLeaveType->max_days_per_year - (float)$leaveTypeSubmittedDays);

            if ($leaveTypeAvailable < $requestedDays) {
                $maxDays = $this->selectedLeaveType->max_days_per_year % 1 === 0
                    ? (int)$this->selectedLeaveType->max_days_per_year
                    : $this->selectedLeaveType->max_days_per_year;
                $validator->errors()->add(
                    'duration_days',
                    __('Maximum for the selected leave type is :max days.', [
                        'max' => $maxDays,
                    ])
                );
            }
        }
    }

    /**
     * The pending or approved leave of this person that takes some of the same time: any shared date, unless both are
     * half days of a different part of the day.
     */
    private function conflictingLeave(Employee $employee, Carbon $startDate, Carbon $endDate, string $requestedPart): ?Leave
    {
        return Leave::query()
            ->with('leaveType')
            ->where('employee_id', $employee->id)
            ->whereIn('status', [LeaveStatusEnum::PENDING, LeaveStatusEnum::APPROVED])
            ->whereDate('start_date', '<=', $endDate->toDateString())
            ->whereDate('end_date', '>=', $startDate->toDateString())
            ->orderBy('start_date')
            ->get()
            ->first(function (Leave $leave) use ($requestedPart) {
                $part = $this->partOfDayOf($leave);

                return $part === 'Full' || $requestedPart === 'Full' || $part === $requestedPart;
            });
    }

    private function partOfDayOf(Leave $leave): string
    {
        return $this->partOfDay((string) $leave->type, (bool) $leave->is_half_day, (string) $leave->session, $leave->leaveType);
    }

    /**
     * Half days are asked with a leave type of half a day or with a session. A half day type that does not say which
     * half it is counts as a half of its own, so only a second one of the same type clashes with it.
     */
    private function partOfDay(string $type, bool $isHalfDay, string $session, ?LeaveType $leaveType): string
    {
        return match (true) {
            $type === LeaveTypeEnum::HALFDAY_MORNING->value                      => 'Morning',
            $type === LeaveTypeEnum::HALFDAY_AFTERNOON->value                    => 'Afternoon',
            $isHalfDay && in_array($session, ['Morning', 'Afternoon'], true)     => $session,
            $isHalfDay || $leaveType?->isHalfDay()                               => $type,
            default                                                              => 'Full',
        };
    }

    public function asController(ActionRequest $request): Leave
    {
        $this->employee = $this->resolveEmployee($request);

        if (!$this->employee) {
            abort(404, __('Employee record not found for current user.'));
        }

        $this->initialisation($this->employee->organisation, $request);

        if (!$this->selectedLeaveType) {
            $type = (string)($this->validatedData['type'] ?? '');
            if ($type !== '') {
                $this->selectedLeaveType = LeaveTypeResolver::findForOrganisationByCode(
                    organisationId: $this->employee->organisation_id,
                    code: $type,
                    onlyActive: true
                );
            }
        }

        return $this->handle($this->employee, $this->validatedData);
    }

    public function htmlResponse(Leave $leave, ActionRequest $request): RedirectResponse
    {
        return Redirect::route('grp.clocking_employees.index', ['tab' => 'leaves'])
            ->with('notification', [
                'status' => 'success',
                'title' => __('Success!'),
                'description' => $leave->status === LeaveStatusEnum::APPROVED
                    ? __('Leave request approved.')
                    : __('Leave request submitted successfully.'),
            ]);
    }

    public function jsonResponse(Leave $leave): LeaveResource
    {
        return LeaveResource::make($leave);
    }
}
