<?php

namespace App\Actions\HumanResources\Employee\UI;

use App\Actions\OrgAction;
use App\Actions\SysAdmin\User\GetUserCurrentEmployee;
use App\Actions\HumanResources\Leave\UI\DashboardLeave;
use App\Enums\HumanResources\Clocking\ClockingEmployeesTabsEnum;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use Illuminate\Support\Facades\Auth;
use App\Services\QueryBuilder;
use App\Models\HumanResources\Timesheet;
use App\Http\Resources\HumanResources\TimesheetsResource;
use App\Http\Resources\HumanResources\LeaveResource;
use App\Http\Resources\HumanResources\LeaveBalanceResource;
use App\Enums\HumanResources\Attendance\AttendanceAdjustmentStatusEnum;
use App\Http\Resources\HumanResources\AttendanceAdjustmentResource;
use App\Models\HumanResources\QrScanLog;
use App\Models\HumanResources\TimeTracker;
use App\Models\HumanResources\Clocking;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\Organisation;
use App\Actions\HumanResources\Leave\RecalculateEmployeeLeaveBalance;
use App\Models\HumanResources\EmployeeLeaveBalance;
use App\Models\HumanResources\Leave;
use App\Models\HumanResources\AttendanceAdjustment;
use App\Models\HumanResources\OvertimeRequest;
use Illuminate\Support\Carbon;
use App\Enums\Helpers\Period\PeriodEnum;
use Closure;
use App\InertiaTable\InertiaTable;
use App\Actions\HumanResources\WithEmployeeSubNavigation;
use App\Enums\HumanResources\Leave\LeaveStatusEnum;
use Spatie\QueryBuilder\AllowedFilter;
use App\Models\HumanResources\OvertimeType;
use App\Models\HumanResources\Holiday;
use App\Models\HumanResources\ClockingMachine;
use App\Enums\HumanResources\ClockingMachine\ClockingMachineTypeEnum;
use App\Services\HumanResources\LeaveTypeResolver;
use Illuminate\Support\Collection;

class IndexClockingEmployees extends OrgAction
{
    use AsAction;
    use WithEmployeeSubNavigation;
    protected ?string $tab = null;
    protected ?Employee $employee = null;

    public function handle(ActionRequest $request): array
    {
        $this->tab = $request->input('tab');
        if (!$this->tab) {
            $this->tab = ClockingEmployeesTabsEnum::CLOCK_IN_OUT->value;
        }
        $tab = $request->input('tab') ?? ClockingEmployeesTabsEnum::CLOCK_IN_OUT->value;

        $user = Auth::user();
        $this->employee = null;
        $organisationScope = $request->input('organisation');

        if ($user && $organisationScope) {
            $organisationScope = (string)$organisationScope;
            $isNumericOrganisationId = ctype_digit($organisationScope);

            $resolvedOrganisationId = Organisation::query()
                ->where('slug', $organisationScope)
                ->when($isNumericOrganisationId, fn ($query) => $query->orWhere('id', (int)$organisationScope))
                ->value('id');

            if ($resolvedOrganisationId) {
                $this->employee = GetUserCurrentEmployee::run($user, $resolvedOrganisationId);
            }
        }

        if (!$this->employee) {
            $this->employee = $user ? GetUserCurrentEmployee::run($user) : null;
        }

        $timesheetsData = collect();
        $statistics = [];
        $leavesData = collect();
        $balance = null;
        $annualSubmittedDays = null;
        $annualRemainingAfterSubmission = null;
        $medicalRequestCount = null;
        $unpaidRequestCount = null;
        $leaveTypeOptions = [];
        $holidayDates = collect();
        $adjustmentsData = collect();
        $overtimeData = collect();
        $todayTimesheet = null;
        $clockingStatus = 'clocked_out';
        $activeTimeTracker = null;
        $lastClockIn = null;
        $lastClockOut = null;
        $clockingSessions = [];
        $timezone = null;
        $availableClockingMethods = [];

        if ($this->employee && $tab == ClockingEmployeesTabsEnum::CLOCK_IN_OUT->value) {
            $timezone = $this->employee->organisation->timezone?->name ?? config('app.timezone');
            $availableClockingMethods = $this->getAvailableClockingMethods($this->employee->organisation_id);

            $todayTimesheet = \App\Models\HumanResources\Timesheet::where('subject_type', 'Employee')
                ->where('subject_id', $this->employee->id)
                ->where('date', now()->timezone($timezone)->toDateString())
                ->first();

            if ($todayTimesheet && $todayTimesheet->number_open_time_trackers > 0) {
                $clockingStatus = 'clocked_in';
                $activeTimeTracker = \App\Models\HumanResources\TimeTracker::where('timesheet_id', $todayTimesheet->id)
                    ->where('status', 'open')
                    ->whereNull('ends_at')
                    ->first();

                if ($activeTimeTracker) {
                    $activeTimeTracker->starts_at = $activeTimeTracker->starts_at->timezone($timezone)->toIso8601String();
                    if ($activeTimeTracker->start_clocking_id) {
                        $lastClockIn = \App\Models\HumanResources\Clocking::find($activeTimeTracker->start_clocking_id);
                        if ($lastClockIn) {
                            $lastClockIn->clocked_at = $lastClockIn->clocked_at->timezone($timezone)->toIso8601String();
                        }
                    }
                }
            }

            if ($todayTimesheet) {
                $closedTimeTracker = \App\Models\HumanResources\TimeTracker::where('timesheet_id', $todayTimesheet->id)
                    ->where('status', 'closed')
                    ->whereNotNull('end_clocking_id')
                    ->orderBy('ends_at', 'desc')
                    ->first();

                if ($closedTimeTracker && $closedTimeTracker->end_clocking_id) {
                    $lastClockOut = \App\Models\HumanResources\Clocking::find($closedTimeTracker->end_clocking_id);
                    if ($lastClockOut) {
                        $lastClockOut->clocked_at = $lastClockOut->clocked_at->timezone($timezone)->toIso8601String();
                    }
                }

                $clockingSessions = $this->getClockingSessions($todayTimesheet, $timezone);
            }
        }

        if ($this->tab == ClockingEmployeesTabsEnum::TIMESHEETS->value && $this->employee) {

            InertiaTable::updateQueryBuilderParameters(ClockingEmployeesTabsEnum::TIMESHEETS->value);

            $query = QueryBuilder::for(Timesheet::class)
                ->where('subject_type', 'Employee')
                ->where('subject_id', $this->employee->id)
                ->with(['subject.jobPositions', 'organisation.timezone']);

            $timezone = $this->employee->organisation->timezone->name ?? 'UTC';

            [$from, $to] = $this->resolvePeriodRange() ?? [null, null];

            if ($from && $to) {
                $query->whereBetween('timesheets.date', [$from, $to]);
            }

            $statsQuery = clone $query;

            $statistics = $this->getStatistics($this->employee, $statsQuery, $timezone, $from, $to);

            $this->applyStatusFilter($query, $this->employee, $timezone);

            $timesheets = $query
                ->withExists(['attendanceAdjustments as has_pending_adjustment' => fn ($adjustments) => $adjustments->where('status', AttendanceAdjustmentStatusEnum::PENDING->value)])
                ->defaultSort('date')
                ->allowedSorts(['date', 'working_duration', 'breaks_duration'])
                ->paginate(request()->input('per_page', 15))
                ->withQueryString();

            $timesheetsData = $timesheets;
        }

        if ($this->tab == ClockingEmployeesTabsEnum::LEAVES->value && $this->employee) {
            InertiaTable::updateQueryBuilderParameters(ClockingEmployeesTabsEnum::LEAVES->value);

            $leavesQuery = QueryBuilder::for(Leave::class)
                ->where('employee_id', $this->employee->id)
                ->with(['media', 'leaveType'])
                ->allowedSorts(['start_date', 'end_date', 'created_at'])
                ->defaultSort('-created_at');

            $leavesData = $leavesQuery->paginate(request()->input('per_page', 10))
                ->withQueryString();

            $organisation = $this->employee->organisation;
            $leaveTypeOptions = LeaveTypeResolver::optionsForOrganisation($organisation->id, true, $organisation->country?->code);
            $today = now()->toDateString();

            $balance = EmployeeLeaveBalance::where('employee_id', $this->employee->id)
                ->where(function ($q) use ($today) {
                    $q->where('period_start', '<=', $today)
                      ->where(function ($q2) use ($today) {
                          $q2->whereNull('period_end')
                             ->orWhere('period_end', '>=', $today);
                      });
                })
                ->whereNotNull('employee_contract_id')
                ->first();

            $leavesQuery = Leave::query()
                ->where('employee_id', $this->employee->id)
                ->with('leaveType');

            if ($balance?->period_start) {
                $leavesQuery->where('start_date', '>=', $balance->period_start->toDateString());
            }
            if ($balance?->period_end) {
                $leavesQuery->where('start_date', '<=', $balance->period_end->toDateString());
            }

            $leaveRequestsInPeriod = $leavesQuery->get();

            $leaveRequestsThisMonth = $leaveRequestsInPeriod->filter(function (Leave $leave) {
                return $leave->start_date->month === now()->month
                    && $leave->start_date->year === now()->year;
            });

            $submittedLeaves = $leaveRequestsInPeriod->filter(function (Leave $leave) {
                return $leave->status?->value !== LeaveStatusEnum::REJECTED->value;
            });
            $approvedLeaves = $leaveRequestsInPeriod->filter(function (Leave $leave) {
                return $leave->status?->value === LeaveStatusEnum::APPROVED->value;
            });
            $submittedLeavesThisMonth = $leaveRequestsThisMonth->filter(function (Leave $leave) {
                return $leave->status?->value !== LeaveStatusEnum::REJECTED->value;
            });
            $approvedLeavesThisMonth = $leaveRequestsThisMonth->filter(function (Leave $leave) {
                return $leave->status?->value === LeaveStatusEnum::APPROVED->value;
            });

            $medicalRequestCount = $this->sumLeaveDaysByBucket($submittedLeavesThisMonth, 'medical');
            $unpaidRequestCount = $this->sumLeaveDaysByBucket($submittedLeavesThisMonth, 'unpaid');

            $annualSubmittedDays = $this->sumLeaveDaysByBucket($submittedLeaves, 'annual');

            $annualDays = (float) ($balance?->contract?->annual_leave_days ?? 0);
            $annualRemainingAfterSubmission = max(0, $annualDays - (float) $annualSubmittedDays);

            if ($balance) {
                $balance = RecalculateEmployeeLeaveBalance::run($balance);
            }

            $upcomingHolidays = Holiday::where('organisation_id', $this->employee->organisation_id)
                ->where('to', '>=', now()->toDateString())
                ->get();

            foreach ($upcomingHolidays as $holiday) {
                $current = Carbon::parse($holiday->from);
                $end = Carbon::parse($holiday->to);
                while ($current->lte($end)) {
                    $holidayDates->push([
                        'date'  => $current->toDateString(),
                        'label' => $holiday->label ?? '',
                    ]);
                    $current->addDay();
                }
            }

            $holidayDates = $holidayDates->unique('date')->values();
        }

        if ($this->tab == ClockingEmployeesTabsEnum::ADJUSTMENTS->value && $this->employee) {
            InertiaTable::updateQueryBuilderParameters(ClockingEmployeesTabsEnum::ADJUSTMENTS->value);

            $adjustmentsQuery = QueryBuilder::for(AttendanceAdjustment::class)
                ->where('employee_id', $this->employee->id)
                ->with(['media'])
                ->allowedSorts(['date', 'created_at'])
                ->defaultSort('-date');

            $adjustmentsData = $adjustmentsQuery->paginate(request()->input('per_page', 10))
                ->withQueryString();
        }

        if ($this->tab == ClockingEmployeesTabsEnum::OVERTIME->value && $this->employee) {
            InertiaTable::updateQueryBuilderParameters(ClockingEmployeesTabsEnum::OVERTIME->value);

            $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
                $query->where(function ($query) use ($value) {
                    $query->whereAnyWordStartWith('overtime_types.name', $value)
                        ->orWhereAnyWordStartWith('overtime_requests.reason', $value);
                });
            });

            $queryBuilder = QueryBuilder::for(OvertimeRequest::class)
                ->where('overtime_requests.employee_id', $this->employee->id)
                ->join('overtime_types', 'overtime_types.id', '=', 'overtime_requests.overtime_type_id')
                ->select([
                    'overtime_requests.id',
                    'overtime_requests.overtime_type_id',
                    'overtime_requests.requested_date',
                    'overtime_requests.requested_start_at',
                    'overtime_requests.requested_end_at',
                    'overtime_requests.requested_duration_minutes',
                    'overtime_requests.recorded_start_at',
                    'overtime_requests.recorded_end_at',
                    'overtime_requests.recorded_duration_minutes',
                    'overtime_requests.lieu_requested_minutes',
                    'overtime_requests.reason',
                    'overtime_requests.status',
                    'overtime_requests.approved_at',
                    'overtime_requests.rejected_at',
                    'overtime_types.name as overtime_type_name',
                ]);

            $requestedDate = $request->input('requested_date');
            $month = $request->input('month');
            $year = $request->input('year');

            if ($requestedDate) {
                $queryBuilder->whereDate('overtime_requests.requested_date', $requestedDate);
            }

            if ($month) {
                $queryBuilder->whereMonth('overtime_requests.requested_date', (int) $month);
            }

            if ($year) {
                $queryBuilder->whereYear('overtime_requests.requested_date', (int) $year);
            }

            $overtimePeriod = $request->input(ClockingEmployeesTabsEnum::OVERTIME->value.'_period');
            if ($overtimePeriod && is_array($overtimePeriod)) {
                [$overtimeFrom, $overtimeTo] = PeriodEnum::toDateRange($overtimePeriod) ?? [null, null];
                if ($overtimeFrom && $overtimeTo) {
                    $queryBuilder->whereBetween('overtime_requests.requested_date', [$overtimeFrom, $overtimeTo]);
                }
            }

            $overtimeData = $queryBuilder
                ->defaultSort('-requested_date')
                ->allowedSorts([
                    'requested_date',
                    'requested_start_at',
                    'requested_end_at',
                    'requested_duration_minutes',
                    'lieu_requested_minutes',
                    'status',
                ])
                ->allowedFilters([
                    $globalSearch,
                    'requested_date',
                    'status',
                ])
                ->paginate(request()->input('per_page', 10))
                ->withQueryString();
        }

        return [
            'tab' =>  $tab,
            'timesheets' => $timesheetsData,
            'statistics' => $statistics,
            'leaves' => $leavesData,
            'balance' => $balance,
            'annual_submitted_days' => $annualSubmittedDays,
            'annual_remaining_after_submission' => $annualRemainingAfterSubmission,
            'medical_request_count' => $medicalRequestCount,
            'unpaid_request_count' => $unpaidRequestCount,
            'leave_type_options' => $leaveTypeOptions,
            'holiday_dates' => $holidayDates,
            'adjustments' => $adjustmentsData,
            'overtime' => $overtimeData,
            'organisation' => $this->employee?->organisation?->slug,
            'active_time_tracker' => $activeTimeTracker,
            'clocking_status' => $clockingStatus,
            'today_timesheet' => $todayTimesheet,
            'last_clock_in' => $lastClockIn,
            'last_clock_out' => $lastClockOut,
            'clocking_sessions' => $clockingSessions,
            'timezone' => $timezone,
            'available_clocking_methods' => $availableClockingMethods,
            'employee_pin' => $this->employee?->pin,
        ];
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     sequence: int,
     *     status: string|null,
     *     is_open: bool,
     *     duration: int|null,
     *     clock_in: array{id: int, clocked_at: string|null, type: string|null, is_late: bool, notes: string|null}|null,
     *     clock_out: array{id: int, clocked_at: string|null, type: string|null, is_late: bool, notes: string|null}|null
     * }>
     */
    /**
     * @return array<int, string>
     */
    public function getAvailableClockingMethods(?int $organisationId): array
    {
        if (!$organisationId) {
            return [];
        }

        $clockingMachines = ClockingMachine::where('organisation_id', $organisationId)
            ->get(['type', 'config']);

        $methods = [];

        if ($clockingMachines->contains(
            fn (ClockingMachine $machine) => $machine->type === ClockingMachineTypeEnum::QR_CODE->value
                && data_get($machine->config, 'qr.enable', false)
        )) {
            $methods[] = 'qr_code';
        }

        if ($clockingMachines->contains(
            fn (ClockingMachine $machine) => $machine->type === ClockingMachineTypeEnum::PIN->value
                && data_get($machine->config, 'pin.enable', false)
        )) {
            $methods[] = 'pin';
        }

        if ($clockingMachines->contains(
            fn (ClockingMachine $machine) => $machine->type === ClockingMachineTypeEnum::BARCODE_SCANNER->value
                && data_get($machine->config, 'barcode.enable', false)
        )) {
            $methods[] = 'barcode';
        }

        if ($clockingMachines->contains(
            fn (ClockingMachine $machine) => $machine->type === ClockingMachineTypeEnum::CAMERA_QR->value
                && data_get($machine->config, 'camera_qr.enable', false)
        )) {
            $methods[] = 'camera_qr';
        }

        return $methods;
    }

    public function getClockingSessions(Timesheet $timesheet, string $timezone): array
    {
        $timeTrackers = TimeTracker::where('timesheet_id', $timesheet->id)
            ->orderBy('starts_at')
            ->get();

        if ($timeTrackers->isEmpty()) {
            return [];
        }

        $clockingIds = $timeTrackers
            ->flatMap(fn (TimeTracker $timeTracker) => [$timeTracker->start_clocking_id, $timeTracker->end_clocking_id])
            ->filter()
            ->unique()
            ->all();

        $clockings = Clocking::whereIn('id', $clockingIds)->get()->keyBy('id');

        return $timeTrackers->values()->map(function (TimeTracker $timeTracker, int $index) use ($clockings, $timezone) {
            $clockIn = $timeTracker->start_clocking_id ? $clockings->get($timeTracker->start_clocking_id) : null;
            $clockOut = $timeTracker->end_clocking_id ? $clockings->get($timeTracker->end_clocking_id) : null;

            $startsAt = $timeTracker->starts_at;
            $endsAt = $timeTracker->ends_at;

            return [
                'id'         => $timeTracker->id,
                'sequence'   => $index + 1,
                'status'     => $timeTracker->status?->value,
                'is_open'    => $endsAt === null,
                'starts_at'  => $startsAt?->timezone($timezone)->toIso8601String(),
                'ends_at'    => $endsAt?->timezone($timezone)->toIso8601String(),
                'duration'   => $timeTracker->duration ?? ($startsAt && $endsAt ? $startsAt->diffInSeconds($endsAt) : null),
                'clock_in'   => $this->transformClocking($clockIn, $timezone),
                'clock_out'  => $this->transformClocking($clockOut, $timezone),
            ];
        })->all();
    }

    protected function transformClocking(?Clocking $clocking, string $timezone): ?array
    {
        if (!$clocking) {
            return null;
        }

        return [
            'id'         => $clocking->id,
            'clocked_at' => $clocking->clocked_at?->timezone($timezone)->toIso8601String(),
            'type'       => $clocking->type?->value,
            'is_late'    => (bool) $clocking->is_late,
            'notes'      => $clocking->notes,
        ];
    }

    public function tableStructure($prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {

            if ($prefix) {
                $table->name($prefix)->pageName($prefix . 'Page');
            }

            foreach ($this->getPeriodFilters() as $periodFilter) {
                $table->periodFilters($periodFilter['elements']);
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState([
                    'title' => __('No timesheets found'),
                    'count' => 0
                ])
                ->column(key: 'date', label: __('Date'), sortable: true)
                ->column(key: 'subject_name', label: __('Name'))
                ->column(key: 'job_position', label: __('Job Position'))
                ->column(key: 'start_at', label: __('Start At'))
                ->column(key: 'end_at', label: __('End At'))
                ->column(key: 'working_duration', label: __('Working'), sortable: true)
                ->column(key: 'breaks_duration', label: __('Breaks'), sortable: true)
                ->column(key: 'clockings', label: __('Clock in / out'))
                ->column(key: 'trackers', label: __('Trackers (open / all)'))
                ->column(key: 'actions', label: '');
            $table->defaultSort('-date');
        };
    }

    public function leavesTableStructure($prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix . 'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState([
                    'title' => __('No leave requests'),
                    'count' => 0
                ])
                ->column(key: 'start_date', label: __('Start Date'), sortable: true)
                ->column(key: 'end_date', label: __('End Date'), sortable: true)
                ->column(key: 'type_label', label: __('Type'))
                ->column(key: 'duration', label: __('Duration'))
                ->column(key: 'approval_progress', label: __('Progress Approval'))
                ->column(key: 'status_label', label: __('Status'))
                ->column(key: 'reason', label: __('Reason'))
                ->column(key: 'actions', label: 'Actions');
            $table->defaultSort('-start_date');
        };
    }

    public function adjustmentsTableStructure($prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix . 'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState([
                    'title' => __('No requests yet'),
                    'count' => 0
                ])
                ->column(key: 'date', label: __('Date'), sortable: true)
                ->column(key: 'original_times', label: __('Recorded'))
                ->column(key: 'requested_times', label: __('Requested'))
                ->column(key: 'status_label', label: __('Status'))
                ->column(key: 'reason', label: __('Reason'))
                ->column(key: 'actions', label: '');
            $table->defaultSort('-date');
        };
    }

    public function overtimeTableStructure($prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix . 'Page');
            }

            foreach ($this->getPeriodFilters() as $periodFilter) {
                $table->periodFilters($periodFilter['elements']);
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState([
                    'title' => __('No overtime requests found'),
                    'count' => 0
                ])
                ->column(
                    key: 'requested_date',
                    label: __('Requested'),
                    canBeHidden: false,
                    sortable: true
                )
                ->column(
                    key: 'overtime_type_name',
                    label: __('Overtime type'),
                    canBeHidden: false,
                    sortable: true,
                    searchable: true
                )
                ->column(
                    key: 'requested_start_at',
                    label: __('Request From'),
                    canBeHidden: true,
                    sortable: true
                )
                ->column(
                    key: 'requested_duration_minutes',
                    label: __('Duration'),
                    canBeHidden: true,
                    sortable: true
                )
                ->column(
                    key: 'recorded_start_at',
                    label: __('Recorded Start At'),
                    canBeHidden: true,
                    sortable: true
                )
                ->column(
                    key: 'recorded_duration_minutes',
                    label: __('Recorded Duration'),
                    canBeHidden: true,
                    sortable: true
                )
                ->column(
                    key: 'lieu_requested_minutes',
                    label: __('Lieu requested'),
                    canBeHidden: true,
                    sortable: true
                )
                ->column(
                    key: 'status',
                    label: __('Status'),
                    canBeHidden: false,
                    sortable: true
                )
                ->column(
                    key: 'reason',
                    label: __('Reason'),
                    canBeHidden: true,
                    sortable: true
                )
                ->column(
                    key: 'actions',
                    label: __('Actions'),
                    canBeHidden: false
                );

            $table->defaultSort('-requested_date');
        };
    }

    protected function sumLeaveDaysByBucket(Collection $leaves, string $bucket): float
    {
        return (float) $leaves->sum(function (Leave $leave) use ($bucket) {
            $leaveBucket = LeaveTypeResolver::bucketFromLeaveType($leave->leaveType, $leave->type);
            if ($leaveBucket !== $bucket) {
                return 0;
            }

            $value = $leave->leaveType?->deductionValue() ?? 1.0;
            $deduction = (float) $leave->duration_days * $value;

            if ($leave->is_half_day && $value === 1.0) {
                return 0.5;
            }

            return $deduction;
        });
    }

    protected function countLeavesByBucket(Collection $leaves, string $bucket): int
    {
        return $leaves->filter(function (Leave $leave) use ($bucket) {
            return LeaveTypeResolver::bucketFromLeaveType($leave->leaveType, $leave->type) === $bucket;
        })->count();
    }

    public function htmlResponse(array $data, ActionRequest $request): Response
    {
        $organisationId = $this->employee?->organisation_id;

        return Inertia::render(
            'Org/HumanResources/ClockingEmployees',
            [
                'title'       => __('Employee Clocking'),
                'employeeId'  => $this->employee?->id,
                'breadcrumbs' => $this->getBreadcrumbs($request),
                'pageHead'    => [
                    'icon'  => [
                        'icon'  => ['fal', 'fa-user-clock'],
                        'title' => __('Employee Clocking')
                    ],
                    'title' => __('In/Out'),
                    'model' => __('Clocking'),
                ],
                'tabs' => [
                    'current'       => $data['tab'],
                    'navigation'    => ClockingEmployeesTabsEnum::navigation(),
                ],
                ClockingEmployeesTabsEnum::CLOCK_IN_OUT->value =>
                $data['tab'] == ClockingEmployeesTabsEnum::CLOCK_IN_OUT->value
                    ? fn () => [
                        'status' => 'ready_to_scan',
                        'active_time_tracker' => $data['active_time_tracker'],
                        'clocking_status' => $data['clocking_status'],
                        'today_timesheet' => $data['today_timesheet'],
                        'last_clock_in' => $data['last_clock_in'],
                        'last_clock_out' => $data['last_clock_out'],
                        'clocking_sessions' => $data['clocking_sessions'],
                        'timezone' => $data['timezone'],
                        'available_methods' => $data['available_clocking_methods'],
                        'pin' => $data['employee_pin'],
                    ]
                    : Inertia::optional(fn () => ['status' => 'loaded_lazy']),

                ClockingEmployeesTabsEnum::TIMESHEETS->value =>
                $data['tab'] === ClockingEmployeesTabsEnum::TIMESHEETS->value
                    ? fn () => [
                        'data' => TimesheetsResource::collection($data['timesheets']),
                        'statistics' => $data['statistics'],
                        'organisation' => $data['organisation'],
                    ]
                    : Inertia::optional(fn () => [
                        'data' => TimesheetsResource::collection($data['timesheets']),
                        'statistics' => $data['statistics'],
                        'organisation' => $data['organisation'],
                    ]),

                ClockingEmployeesTabsEnum::LEAVES->value =>
                $data['tab'] === ClockingEmployeesTabsEnum::LEAVES->value
                    ? fn () => [
                        'data' => LeaveResource::collection($data['leaves']),
                        'balance' => $data['balance'] ? LeaveBalanceResource::make($data['balance']) : null,
                        'type_options' => $data['leave_type_options'],
                        'annual_submitted_days' => $data['annual_submitted_days'],
                        'annual_remaining_after_submission' => $data['annual_remaining_after_submission'],
                        'medical_request_count' => $data['medical_request_count'],
                        'unpaid_request_count' => $data['unpaid_request_count'],
                        'organisation' => $data['organisation'],
                        'holidays' => $data['holiday_dates'],
                    ]
                    : Inertia::optional(fn () => [
                        'data' => LeaveResource::collection($data['leaves']),
                        'balance' => $data['balance'] ? LeaveBalanceResource::make($data['balance']) : null,
                        'type_options' => $data['leave_type_options'],
                        'annual_submitted_days' => $data['annual_submitted_days'],
                        'annual_remaining_after_submission' => $data['annual_remaining_after_submission'],
                        'medical_request_count' => $data['medical_request_count'],
                        'unpaid_request_count' => $data['unpaid_request_count'],
                        'organisation' => $data['organisation'],
                        'holidays' => $data['holiday_dates'],
                    ]),

                ClockingEmployeesTabsEnum::ADJUSTMENTS->value =>
                $data['tab'] === ClockingEmployeesTabsEnum::ADJUSTMENTS->value
                    ? fn () => [
                        'data' => AttendanceAdjustmentResource::collection($data['adjustments']),
                        'organisation' => $data['organisation'],
                    ]
                    : Inertia::optional(fn () => [
                        'data' => AttendanceAdjustmentResource::collection($data['adjustments']),
                        'organisation' => $data['organisation'],
                    ]),

                ClockingEmployeesTabsEnum::OVERTIME->value =>
                $data['tab'] === ClockingEmployeesTabsEnum::OVERTIME->value
                    ? fn () => [
                        'data' => $data['overtime'],
                        'organisation' => $data['organisation'],
                        'overtimeTypeOptions' => $this->getOvertimeTypeOptions($organisationId),
                    ]
                    : Inertia::optional(fn () => [
                        'data' => $data['overtime'],
                        'organisation' => $data['organisation'],
                        'overtimeTypeOptions' => $this->getOvertimeTypeOptions($organisationId),
                    ]),
                ClockingEmployeesTabsEnum::CALENDAR->value =>
                $data['tab'] === ClockingEmployeesTabsEnum::CALENDAR->value
                    ? fn () => $this->getCalendarData($request)
                    : Inertia::optional(fn () => $this->getCalendarData($request)),
            ]
        )
            ->table(
                $this->tableStructure(
                    ClockingEmployeesTabsEnum::TIMESHEETS->value
                )
            )
            ->table(
                $this->leavesTableStructure(
                    ClockingEmployeesTabsEnum::LEAVES->value
                )
            )
            ->table(
                $this->adjustmentsTableStructure(
                    ClockingEmployeesTabsEnum::ADJUSTMENTS->value
                )
            )
            ->table(
                $this->overtimeTableStructure(
                    ClockingEmployeesTabsEnum::OVERTIME->value
                )
            );
    }

    public function asController(ActionRequest $request): array
    {
        return $this->handle($request);
    }


    public function getBreadcrumbs(ActionRequest $request): array
    {
        return array_merge(
            ShowGroupDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'label' => __('Employee Clocking'),
                        'route' => [
                            'name' => 'grp.clocking_employees.index'
                        ]
                    ]
                ]
            ]
        );
    }

    public function getOvertimeTypeOptions(?int $organisationId): Collection
    {
        return OvertimeType::query()
            ->when($organisationId, function ($query, $organisationId) {
                $query->where('organisation_id', $organisationId);
            })
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (OvertimeType $overtimeType) => [
                'value' => $overtimeType->id,
                'label' => $overtimeType->name,
            ])
            ->values();
    }

    protected function getCalendarData(ActionRequest $request): array
    {
        return [
            ...$this->getCalendarDataFor(
                $this->employee,
                (int) $request->input('year', now()->year),
                $request->integer('month') ?: null
            ),
            'team'      => $this->getTeamLeaveGrid($this->employee, $request->input('team_month'), $request->input('team_department')),
            'leaveDays' => $this->getLeaveDays($this->employee, (int) $request->input('year', now()->year), $request->input('team_department')),
        ];
    }

    private function teamDepartment(Employee $employee, ?string $department): ?string
    {
        if ($department === null) {
            return $employee->department ?: null;
        }

        return $department === 'all' ? null : $department;
    }

    /**
     * Day by day, from the year before to the year after: the employee's own leave, and which colleagues of the team are off (names only, never the type), with the team size so the year view can shade busy days by the share of the team away.
     *
     * @return array{mine: array<string, array{status: string|null, label: string}>, team: array<string, list<string>>, team_size: int}|null
     */
    public function getLeaveDays(?Employee $employee, int $year, ?string $department): ?array
    {
        if (!$employee?->organisation) {
            return null;
        }

        $from = Carbon::create($year - 1, 1, 1)->startOfDay();
        $to   = Carbon::create($year + 1, 12, 31)->startOfDay();

        // ponytail: team size counts everyone who worked at any point in these three years; per-day headcount if the shading misleads
        $colleagues = DashboardLeave::make()->employeesQuery($employee->organisation, [
            'from'       => $from,
            'to'         => $to,
            'department' => $this->teamDepartment($employee, $department),
            'sort_by'    => 'first_name',
        ])->where('id', '!=', $employee->id)->pluck('contact_name', 'id');

        $leaves = Leave::query()
            ->where('organisation_id', $employee->organisation_id)
            ->whereIn('employee_id', $colleagues->keys()->push($employee->id))
            ->whereIn('status', [LeaveStatusEnum::APPROVED->value, LeaveStatusEnum::PENDING->value])
            ->whereDate('start_date', '<=', $to->toDateString())
            ->whereDate('end_date', '>=', $from->toDateString())
            ->with('leaveType')
            ->get();

        $mine = [];
        $team = [];

        foreach ($leaves as $leave) {
            $day  = $leave->start_date->copy()->max($from)->copy();
            $last = $leave->end_date->copy()->min($to);

            for (; $day->lte($last); $day->addDay()) {
                $date = $day->toDateString();

                if ($leave->employee_id === $employee->id) {
                    $mine[$date] = [
                        'status' => $leave->status?->value,
                        'label'  => $leave->leaveType?->name ?? $leave->type,
                    ];
                } else {
                    $team[$date][] = (string) $colleagues->get($leave->employee_id);
                }
            }
        }

        return [
            'mine'      => $mine,
            'team'      => array_map(fn (array $names) => array_values(array_unique($names)), $team),
            'team_size' => $colleagues->count(),
        ];
    }

    /**
     * Who is off each day of the month, by colleague: the employee's own department unless another is asked for ('all' for everyone). Leave shows only as off, never its type or reason, so a colleague's sick leave stays private.
     *
     * @return array<string, mixed>|null
     */
    public function getTeamLeaveGrid(?Employee $employee, ?string $month, ?string $department): ?array
    {
        if (!$employee?->organisation) {
            return null;
        }

        $monthStart = preg_match('/^\d{4}-\d{2}$/', (string) $month)
            ? Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay()
            : now()->startOfMonth();

        $department = $this->teamDepartment($employee, $department);

        $grid = DashboardLeave::make()->monthGrid($employee->organisation, [
            'year'       => $monthStart->year,
            'month'      => $monthStart->month,
            'department' => $department,
            'sort_by'    => 'first_name',
        ]);

        $grid['rows'] = array_map(fn (array $row) => [
            ...$row,
            'cells' => array_map(fn (array $cell) => [
                ...$cell,
                'leave' => $cell['leave'] ? [
                    'start_date' => $cell['leave']['start_date'],
                    'end_date'   => $cell['leave']['end_date'],
                    'status'     => $cell['leave']['status'],
                    'type_label' => __('Off'),
                    'code'       => '',
                    'color'      => '#94a3b8',
                    'text_color' => '#ffffff',
                ] : null,
            ], $row['cells']),
        ], $grid['rows']);
        $grid['legend'] = [];

        return [
            ...$grid,
            'month'       => $monthStart->format('Y-m'),
            'department'  => $department ?? 'all',
            'departments' => DashboardLeave::make()->workedBetween($employee->organisation->employees(), $monthStart, $monthStart->copy()->endOfMonth())
                ->whereNotNull('department')
                ->where('department', '!=', '')
                ->distinct()
                ->orderBy('department')
                ->pluck('department')
                ->values()
                ->all(),
        ];
    }

    public function getCalendarDataFor(?Employee $employee, int $year, ?int $month): array
    {
        if (!$employee || !$employee->organisation_id) {
            return [
                'year' => $year,
                'month' => $month,
                'holidays' => [],
                'holidayRanges' => [],
                'holidayYearPeriod' => null,
                'allHolidayYears' => [],
                'defaultPeriod' => [
                    'start_date' => sprintf('%d-01-01', $year),
                    'end_date'   => sprintf('%d-12-31', $year),
                ],
            ];
        }

        $activeHolidayYear = \DB::table('holiday_years')
            ->where('organisation_id', $employee->organisation_id)
            ->where('is_active', true)
            ->select(['id', 'label', 'start_date', 'end_date'])
            ->first();

        $allHolidayYears = \DB::table('holiday_years')
            ->where('organisation_id', $employee->organisation_id)
            ->orderBy('start_date', 'desc')
            ->select(['id', 'label', 'start_date', 'end_date', 'is_active'])
            ->get();

        $minDate = $allHolidayYears->min('start_date');
        $maxDate = $allHolidayYears->max('end_date');

        $holidaysQuery = Holiday::query()
            ->where('organisation_id', $employee->organisation_id);

        $holidaysQuery->where(function ($query) use ($year, $minDate, $maxDate) {
            $query->where('year', $year);

            if ($minDate && $maxDate) {
                $query->orWhere(function ($q) use ($minDate, $maxDate) {
                    $q->where('from', '<=', $maxDate)
                      ->where('to', '>=', $minDate);
                });
            }
        });

        $holidays = $holidaysQuery->get();

        $holidayDates = [];

        foreach ($holidays as $holiday) {
            $currentDate = $holiday->from->copy();
            while ($currentDate->lte($holiday->to)) {
                $dateKey = $currentDate->format('Y-m-d');

                if (!array_key_exists($dateKey, $holidayDates)) {
                    $holidayDates[$dateKey] = [
                        'date'   => $dateKey,
                        'labels' => [],
                    ];
                }

                if ($holiday->label) {
                    $holidayDates[$dateKey]['labels'][] = $holiday->label;
                }

                $currentDate->addDay();
            }
        }

        $calendarHolidays = array_values(array_map(
            static function (array $item): array {
                return [
                    'date'  => $item['date'],
                    'label' => implode(', ', $item['labels']),
                ];
            },
            $holidayDates
        ));

        $holidayRanges = $holidays->map(
            static function (Holiday $holiday): array {
                return [
                    'from'  => $holiday->from->format('Y-m-d'),
                    'to'    => $holiday->to->format('Y-m-d'),
                    'label' => $holiday->label,
                ];
            }
        )->values();

        return [
            'year' => $year,
            'month' => $month,
            'holidays' => $calendarHolidays,
            'holidayRanges' => $holidayRanges,
            'holidayYearPeriod' => $activeHolidayYear ? [
                'id'         => $activeHolidayYear->id,
                'label'      => $activeHolidayYear->label,
                'start_date' => (string) $activeHolidayYear->start_date,
                'end_date'   => (string) $activeHolidayYear->end_date,
            ] : null,
            'allHolidayYears' => $allHolidayYears,
            'defaultPeriod' => [
                'start_date' => sprintf('%d-01-01', $year),
                'end_date'   => sprintf('%d-12-31', $year),
            ],
        ];
    }

    protected function resolvePeriodRange(): ?array
    {
        $period = request()->input('timesheets_period');

        if (!$period || !is_array($period)) {
            // Default: Month
            return [
                now()->startOfMonth(),
                now()->endOfMonth(),
            ];
        }
        return PeriodEnum::toDateRange($period);
    }

    public function getStatistics($employee, $statsQuery, $timezone, $from, $to): array
    {
        if (!$statsQuery) {
            return [];
        }

        $baseQuery = $statsQuery->clone();

        $total = (clone $baseQuery)->count();
        $noClockOut = (clone $baseQuery)->where('number_open_time_trackers', '>', 0)->count();

        $organisationId = $employee->organisation_id;

        $invalidScanCount = 0;
        if ($organisationId) {
            $invalidQuery = QrScanLog::where('organisation_id', $organisationId)
                ->where('status', 'failed')
                ->where('employee_id', $employee->id);

            if ($from && $to) {
                $invalidQuery->whereBetween('scanned_at', [
                    Carbon::parse($from, $timezone)->startOfDay()->utc(),
                    Carbon::parse($to, $timezone)->endOfDay()->utc(),
                ]);
            }

            $invalidScanCount = $invalidQuery->count();
        }

        // This employee's own week when they have one, the organisation's otherwise: somebody on
        // a four day week is neither late nor absent on the day they do not work.
        $schedule = $employee->getEffectiveWorkSchedule()?->load('days');

        if (!$schedule) {
            return [
                'on_time' => 0,
                'late_clock_in' => 0,
                'early_clock_out' => 0,
                'no_clock_out' => $noClockOut,
                'invalid' => $invalidScanCount,
                'absent' => 0,
                'total' => $total,
            ];
        }

        $scheduleMap = $schedule->days->keyBy('day_of_week');

        $timesheetsQuery = (clone $baseQuery)
            ->setEagerLoads([])
            ->select(['timesheets.date', 'timesheets.start_at', 'timesheets.end_at', 'timesheets.number_open_time_trackers']);

        $lateClockIn = 0;
        $earlyClockOut = 0;
        $onTime = 0;

        foreach ($timesheetsQuery->cursor() as $ts) {

            $dayOfWeek   = $ts->date->dayOfWeekIso;
            $daySchedule = $scheduleMap->get($dayOfWeek);

            if (!$daySchedule || !$daySchedule->is_working_day) {
                continue;
            }

            $startAt = $ts->start_at
                ?->copy()
                ->setTimezone($timezone);

            $endAt = $ts->end_at
                ?->copy()
                ->setTimezone($timezone);

            $scheduledStart = null;
            $scheduledEnd   = null;

            if ($startAt && $daySchedule->start_time && $daySchedule->end_time) {
                $scheduledStart = $startAt->copy()->setTimeFromTimeString($daySchedule->start_time);
                $scheduledEnd   = $startAt->copy()->setTimeFromTimeString($daySchedule->end_time);
            }

            $isLate = false;

            if ($scheduledStart && $startAt && $startAt->gt($scheduledStart->copy()->addMinutes(1))) {
                $lateClockIn++;
                $isLate = true;
            }

            if ($scheduledEnd && $ts->number_open_time_trackers == 0 && $endAt && $endAt->lt($scheduledEnd->copy()->subMinutes(1))) {
                $earlyClockOut++;
            }

            if (!$isLate && $startAt) {
                $onTime++;
            }
        }

        return [
            'on_time' => $onTime,
            'late_clock_in' => $lateClockIn,
            'early_clock_out' => $earlyClockOut,
            'no_clock_out' => $noClockOut,
            'invalid' => $invalidScanCount,
            'absent' => 0,
            'total' => $total,
        ];
    }

    protected function getPeriodFilters(): array
    {
        $elements = array_merge_recursive(
            PeriodEnum::labels(),
            PeriodEnum::date()
        );

        return [
            'employees_period' => [
                'label'    => __('Period'),
                'elements' => $elements
            ],
        ];
    }

    protected function applyStatusFilter(QueryBuilder $query, $employee, string $timezone): void
    {
        $status = request()->input('timesheet_status');

        if (!$status) {
            return;
        }

        if (!in_array($status, ['on_time', 'late_clock_in', 'early_clock_out', 'no_clock_out'], true)) {
            return;
        }

        if ($status === 'no_clock_out') {
            $query->where('timesheets.number_open_time_trackers', '>', 0);

            return;
        }

        $organisationId = $employee->organisation_id;

        if (!$organisationId) {
            return;
        }

        $schedule = $employee->getEffectiveWorkSchedule()?->load('days');

        if (!$schedule) {
            return;
        }

        $scheduleMap = $schedule->days->keyBy('day_of_week');

        $baseQuery = $query->clone()
            ->setEagerLoads([])
            ->select([
                'timesheets.id',
                'timesheets.date',
                'timesheets.start_at',
                'timesheets.end_at',
                'timesheets.number_open_time_trackers',
            ]);

        $matchingIds = [];

        foreach ($baseQuery->cursor() as $ts) {
            $dayOfWeek = $ts->date->dayOfWeekIso;
            $daySchedule = $scheduleMap->get($dayOfWeek);

            if (!$daySchedule || !$daySchedule->is_working_day) {
                continue;
            }

            $startAt = $ts->start_at
                ?->copy()
                ->setTimezone($timezone);

            $endAt = $ts->end_at
                ?->copy()
                ->setTimezone($timezone);

            $scheduledStart = null;
            $scheduledEnd   = null;

            if ($startAt && $daySchedule->start_time && $daySchedule->end_time) {
                $scheduledStart = $startAt->copy()->setTimeFromTimeString($daySchedule->start_time);
                $scheduledEnd   = $startAt->copy()->setTimeFromTimeString($daySchedule->end_time);
            }

            $isLateClockIn = false;
            $isEarlyClockOut = false;

            if ($scheduledStart && $startAt && $startAt->gt($scheduledStart->copy()->addMinutes(1))) {
                $isLateClockIn = true;
            }

            if (
                $scheduledEnd
                && $ts->number_open_time_trackers == 0
                && $endAt
                && $endAt->lt($scheduledEnd->copy()->subMinutes(1))
            ) {
                $isEarlyClockOut = true;
            }

            if ($status === 'late_clock_in' && $isLateClockIn) {
                $matchingIds[] = $ts->id;
            } elseif ($status === 'early_clock_out' && $isEarlyClockOut) {
                $matchingIds[] = $ts->id;
            } elseif ($status === 'on_time' && !$isLateClockIn && $startAt) {
                $matchingIds[] = $ts->id;
            }
        }

        if (!empty($matchingIds)) {
            $query->whereIn('timesheets.id', $matchingIds);
        } else {
            $query->whereRaw('1 = 0');
        }
    }
}
