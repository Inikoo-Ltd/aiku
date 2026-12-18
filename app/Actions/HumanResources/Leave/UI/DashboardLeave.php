<?php

namespace App\Actions\HumanResources\Leave\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithHumanResourcesAuthorisation;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\HumanResources\Leave\LeaveStatusEnum;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\Leave;
use App\Models\HumanResources\LeaveApprover;
use App\Models\HumanResources\LeaveType;
use App\Models\SysAdmin\Organisation;
use App\Services\HumanResources\LeaveTypeResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\UI\HumanResources\ShowHumanResourcesDashboard;

class DashboardLeave extends OrgAction
{
    use WithHumanResourcesAuthorisation;
    use WithLeaveSubNavigation;

    /**
     * @var array<int, string|null>
     */
    private array $approverDepartments = [];

    private bool $canDeleteLeaves = false;

    /**
     * @param Organisation $organisation
     * @param ActionRequest $request
     *
     * @return Response
     */
    public function handle(Organisation $organisation, ActionRequest $request): Response
    {
        $this->initialisation($organisation, $request);

        $this->approverDepartments = LeaveApprover::query()
            ->where('organisation_id', $organisation->id)
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->pluck('department')
            ->all();
        $this->canDeleteLeaves = $request->user()->authTo(["human-resources.{$organisation->id}.edit", "org-supervisor.{$organisation->id}.human-resources"]);

        $year = (int)$request->input('year', now()->year);
        $month = (int)$request->input('month', now()->month);
        $employeeId = $request->input('employee_id');
        $type = $request->input('type');
        $department = $request->input('department');
        $search = $request->input('search');
        $sortBy = $request->input('sort_by', 'last_name');
        $view = $request->input('view') === 'week' ? 'week' : 'month';
        $weekStartInput = $request->input('week_start');

        $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth()->endOfDay();

        if ($view === 'week') {
            $weekStart = $startOfMonth->copy()->startOfWeek(Carbon::MONDAY);

            if ($weekStartInput) {
                try {
                    $weekStart = Carbon::parse($weekStartInput)->startOfWeek(Carbon::MONDAY)->startOfDay();
                } catch (\Throwable) {
                    $weekStart = $startOfMonth->copy()->startOfWeek(Carbon::MONDAY);
                }
            }

            $visibleStart = $weekStart;
            $visibleEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay();
        } else {
            $visibleStart = $startOfMonth->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
            $visibleEnd = $endOfMonth->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay();
            $weekStart = null;
        }

        $periodStart = $view === 'month' ? $startOfMonth : $visibleStart;
        $periodEnd = $view === 'month' ? $endOfMonth : $visibleEnd;

        $employeesQuery = $this->employeesQuery($organisation, [
            'from' => $periodStart,
            'to' => $periodEnd,
            'employee_id' => $employeeId,
            'department' => $department,
            'search' => $search,
            'sort_by' => $sortBy,
        ]);

        $employees = $employeesQuery->get()->load(Employee::AVATAR_RELATIONS);

        $leavesQuery = Leave::query()
            ->where('organisation_id', $organisation->id)
            ->whereIn('status', [
                LeaveStatusEnum::APPROVED->value,
                LeaveStatusEnum::PENDING->value,
            ])
            ->whereDate('start_date', '<=', $visibleEnd->toDateString())
            ->whereDate('end_date', '>=', $visibleStart->toDateString())
            ->with(['employee', 'leaveType']);

        if ($type) {
            $leavesQuery->where('type', $type);
        }

        if ($employeeId) {
            $leavesQuery->where('employee_id', $employeeId);
        }

        $leaves = $leavesQuery->get()->groupBy('employee_id');

        // Get public holidays for the visible date range
        $holidays = $organisation->holidays()
            ->forDateRange($visibleStart, $visibleEnd)
            ->get();

        $calendarData = $employees->map(function (Employee $employee) use ($leaves, $visibleStart, $visibleEnd) {
            $employeeLeaves = $leaves->get($employee->id, collect());

            $visibleLeaves = $employeeLeaves->filter(function ($leave) use ($visibleStart, $visibleEnd) {
                $leaveStart = Carbon::parse($leave->start_date);
                $leaveEnd = Carbon::parse($leave->end_date);

                return $leaveStart->lte($visibleEnd) && $leaveEnd->gte($visibleStart);
            });

            return [
                'id' => $employee->id,
                'name' => $employee->contact_name,
                'avatar' => $employee->avatarUrl(),
                'job_title' => $employee->job_title,
                'department' => $employee->department ? __($employee->department) : null,
                'leaves' => $visibleLeaves->map(function ($leave) {
                    return [
                        'id' => $leave->id,
                        'employee_name' => $leave->employee_name,
                        'start_date' => $leave->start_date?->format('Y-m-d'),
                        'end_date' => $leave->end_date?->format('Y-m-d'),
                        'type' => $leave->type,
                        'type_label' => $leave->leaveType?->name ?? $leave->type,
                        'code' => $leave->leaveType?->code ?? $leave->type,
                        'color' => $leave->leaveType?->color ?? 'gray',
                        'duration_days' => $leave->duration_days,
                        'reason' => $leave->reason,
                        'status' => $leave->status?->value,
                        'can_edit' => $this->canEditLeave($leave),
                        'can_delete' => $this->canDeleteLeaves || $this->canEditLeave($leave),
                        'can_approve' => $this->canApproveLeave($leave),
                    ];
                }),
            ];
        });

        $weeks = $this->buildWeeks(
            $visibleStart,
            $visibleEnd,
            $view === 'month' ? $startOfMonth : null,
            $view === 'month' ? $endOfMonth : null,
        );

        $departmentOptions = $this->workedBetween($organisation->employees(), $periodStart, $periodEnd)
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department')
            ->map(fn ($dept) => [
                'value' => $dept,
                'label' => __($dept),
            ]);

        $typeCapsules = Leave::query()
            ->where('leaves.organisation_id', $organisation->id)
            ->whereIn('leaves.status', [LeaveStatusEnum::APPROVED->value, LeaveStatusEnum::PENDING->value])
            ->whereDate('leaves.start_date', '<=', $periodEnd->toDateString())
            ->whereDate('leaves.end_date', '>=', $periodStart->toDateString())
            ->join('leave_types', 'leave_types.id', '=', 'leaves.leave_type_id')
            ->select('leave_types.code', 'leave_types.name', 'leave_types.color')
            ->distinct()
            ->orderBy('leave_types.name')
            ->get()
            ->when($type, fn ($capsules) => $capsules->contains('code', $type) ? $capsules : $capsules->push(
                LeaveType::where('organisation_id', $organisation->id)->where('code', $type)->first(['code', 'name', 'color']) ?? (object)['code' => $type, 'name' => $type, 'color' => null]
            ))
            ->map(fn ($leaveType) => [
                'value' => $leaveType->code,
                'label' => $leaveType->name,
                'color' => $this->leaveHexColor($leaveType->color),
            ])
            ->values();

        return Inertia::render('Org/HumanResources/DashboardLeave', [
            'breadcrumbs' => $this->getBreadcrumbs(
                $request->route()->getName(),
                $request->route()->originalParameters()
            ),
            'title' => __('Leave Dashboard'),
            'pageHead' => [
                'icon' => [
                    'icon' => ['fal', 'fa-user-hard-hat'],
                    'title' => __('Human resources')
                ],
                'iconRight' => [
                    'icon' => ['fal', 'fa-calendar-minus'],
                    'title' => __('Leave')
                ],
                'title' => __('Leave Dashboard'),
                'subNavigation' => $this->getLeaveSubNavigation($request),
            ],
            'filters' => [
                'year' => $year,
                'month' => $month,
                'employee_id' => $employeeId ? (int)$employeeId : null,
                'type' => $type,
                'department' => $department,
                'search' => $search,
                'sort_by' => $sortBy,
                'view' => $view,
                'week_start' => $weekStart?->toDateString(),
            ],
            'calendarData' => $calendarData,
            'can_delete' => $this->canDeleteLeaves,
            'monthGrid' => $view === 'month'
                ? $this->monthGrid($organisation, [
                    'year' => $year,
                    'month' => $month,
                    'employee_id' => $employeeId,
                    'type' => $type,
                    'department' => $department,
                    'search' => $search,
                    'sort_by' => $sortBy,
                ])
                : null,
            'weeks' => $weeks,
            'visibleRange' => [
                'start' => $visibleStart->toDateString(),
                'end' => $visibleEnd->toDateString(),
            ],
            'daysInMonth' => $startOfMonth->daysInMonth,
            'monthName' => $startOfMonth->translatedFormat('F'),
            'typeOptions' => collect(LeaveTypeResolver::optionsForOrganisation($organisation->id, false))
                ->map(function (array $data, string $value) {
                    return [
                        'value' => $value,
                        'label' => $data['label'],
                    ];
                })
                ->values(),
            'type_options' => LeaveTypeResolver::optionsForOrganisation($organisation->id, false),
            'status_options' => LeaveStatusEnum::labels(),
            'departmentOptions' => $departmentOptions,
            'typeCapsules' => $typeCapsules,
            'holidays' => $holidays->map(function ($holiday) {
                return [
                    'id' => $holiday->id,
                    'label' => $holiday->label,
                    'from' => $holiday->from->format('Y-m-d'),
                    'to' => $holiday->to->format('Y-m-d'),
                    'type' => $holiday->type->value,
                ];
            }),
        ]);
    }

    /**
     * Employees who worked at some point between from and to: started by the end (or no start date) and not gone before the start. A former employee without a leaving date cannot be placed in time, so is left out.
     */
    public function workedBetween(HasMany $employeesQuery, Carbon $from, Carbon $to): HasMany
    {
        return $employeesQuery
            ->where(fn ($query) => $query->whereNull('employment_start_at')->orWhereDate('employment_start_at', '<=', $to->toDateString()))
            ->where(fn ($query) => $query->whereDate('employment_end_at', '>=', $from->toDateString())
                ->orWhere(fn ($query) => $query->whereNull('employment_end_at')->where('state', '!=', EmployeeStateEnum::LEFT->value)));
    }

    /**
     * @param array{from: Carbon, to: Carbon, employee_id?: int|string|null, department?: string|null, search?: string|null, sort_by?: string|null} $filters
     */
    public function employeesQuery(Organisation $organisation, array $filters): HasMany
    {
        $employeesQuery = $this->workedBetween($organisation->employees(), $filters['from'], $filters['to']);

        if (!empty($filters['employee_id'])) {
            $employeesQuery->where('id', $filters['employee_id']);
        }

        if (!empty($filters['department'])) {
            $employeesQuery->where('department', $filters['department']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $employeesQuery->where(function ($query) use ($search) {
                $query->whereWith('contact_name', $search)
                    ->orWhereWith('work_email', $search)
                    ->orWhereWith('department', $search)
                    ->orWhereWith('job_title', $search)
                    ->orWhereHas('jobPositions', fn ($query) => $query->whereWith('name', $search));
            });
        }

        match ($filters['sort_by'] ?? 'last_name') {
            'last_name' => $employeesQuery
                ->orderByRaw("(string_to_array((trim(coalesce(contact_name, '')) COLLATE \"C\"), ' '))[array_length(string_to_array((trim(coalesce(contact_name, '')) COLLATE \"C\"), ' '), 1)]")
                ->orderBy('contact_name'),
            'first_name' => $employeesQuery
                ->orderByRaw("split_part((trim(coalesce(contact_name, '')) COLLATE \"C\"), ' ', 1)")
                ->orderBy('contact_name'),
            'department' => $employeesQuery
                ->orderByRaw('department is null')
                ->orderBy('department')
                ->orderByRaw("(string_to_array((trim(coalesce(contact_name, '')) COLLATE \"C\"), ' '))[array_length(string_to_array((trim(coalesce(contact_name, '')) COLLATE \"C\"), ' '), 1)]")
                ->orderBy('contact_name'),
            default => $employeesQuery->orderBy('contact_name'),
        };

        return $employeesQuery;
    }

    /**
     * One row per working employee, one column per day of the month; a leave covering several days in a row is one span.
     *
     * @param array{year: int, month: int, employee_id?: int|string|null, type?: string|null, department?: string|null, search?: string|null, sort_by?: string|null} $filters
     *
     * @return array{title: string, days: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>, legend: array<int, array{label: string, code: string, color: string}>}
     */
    public function monthGrid(Organisation $organisation, array $filters): array
    {
        $monthStart = Carbon::createFromDate((int)$filters['year'], (int)$filters['month'], 1)->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $today = now()->setTimezone($organisation->timezone?->name ?? config('app.timezone'))->toDateString();

        $employees = $this->employeesQuery($organisation, [...$filters, 'from' => $monthStart, 'to' => $monthEnd])->get()->load(Employee::AVATAR_RELATIONS);

        $leaves = Leave::query()
            ->where('organisation_id', $organisation->id)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereIn('status', [LeaveStatusEnum::APPROVED->value, LeaveStatusEnum::PENDING->value])
            ->whereDate('start_date', '<=', $monthEnd->toDateString())
            ->whereDate('end_date', '>=', $monthStart->toDateString())
            ->when(!empty($filters['type']), fn ($query) => $query->where('type', $filters['type']))
            ->with(['leaveType', 'employee'])
            ->orderByRaw("case when status = ? then 0 else 1 end", [LeaveStatusEnum::APPROVED->value])
            ->orderBy('start_date')
            ->get()
            ->groupBy('employee_id');

        $holidays = $organisation->holidays()->forDateRange($monthStart, $monthEnd)->get();

        $days = [];
        for ($date = $monthStart->copy(); $date->lte($monthEnd); $date->addDay()) {
            $dateKey = $date->toDateString();
            $holiday = $holidays->first(fn ($holiday) => $dateKey >= $holiday->from->toDateString() && $dateKey <= $holiday->to->toDateString());

            $days[] = [
                'date' => $dateKey,
                'day' => $date->day,
                'weekday' => $date->isoFormat('dd'),
                'is_weekend' => $date->isWeekend(),
                'is_today' => $dateKey === $today,
                'holiday' => $holiday?->label,
            ];
        }

        $legend = [];
        $rows = $employees->map(function (Employee $employee) use ($leaves, $days, &$legend) {
            $employeeLeaves = $leaves->get($employee->id, collect());
            $cells = [];

            foreach ($days as $day) {
                $leave = $employeeLeaves->first(fn (Leave $leave) => $day['date'] >= $leave->start_date->toDateString() && $day['date'] <= $leave->end_date->toDateString());
                $previous = $cells ? $cells[count($cells) - 1] : null;

                if ($leave && $previous && ($previous['leave']['id'] ?? null) === $leave->id) {
                    $cells[count($cells) - 1]['span']++;
                    continue;
                }

                $cells[] = [
                    'date' => $day['date'],
                    'span' => 1,
                    'kind' => $leave ? 'leave' : ($day['holiday'] ? 'holiday' : ($day['is_weekend'] ? 'weekend' : 'day')),
                    'is_today' => $day['is_today'],
                    'leave' => $leave ? $this->monthGridLeave($leave) : null,
                ];

                if ($leave) {
                    $legend[$leave->leaveType?->name ?? $leave->type] = [
                        'label' => $leave->leaveType?->name ?? $leave->type,
                        'code' => $this->leaveShortCode($leave->leaveType?->name ?? $leave->type),
                        'color' => $this->leaveHexColor($leave->leaveType?->color),
                        'text_color' => $this->leaveTextColor($this->leaveHexColor($leave->leaveType?->color)),
                    ];
                }
            }

            return [
                'id' => $employee->id,
                'name' => $employee->contact_name,
                'surname_first' => $this->surnameFirst((string)$employee->contact_name),
                'avatar' => $employee->avatarUrl(),
                'job_title' => $employee->job_title,
                'department' => $employee->department ? __($employee->department) : null,
                'cells' => $cells,
            ];
        })->values()->all();

        ksort($legend);

        return [
            'title' => $organisation->name.' - '.$monthStart->isoFormat('MMM YYYY'),
            'days' => $days,
            'rows' => $rows,
            'legend' => array_values($legend),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function monthGridLeave(Leave $leave): array
    {
        $color = $this->leaveHexColor($leave->leaveType?->color);

        return [
            'id' => $leave->id,
            'employee_name' => $leave->employee_name,
            'start_date' => $leave->start_date->format('Y-m-d'),
            'end_date' => $leave->end_date->format('Y-m-d'),
            'type' => $leave->type,
            'type_label' => $leave->leaveType?->name ?? $leave->type,
            'code' => $this->leaveShortCode($leave->leaveType?->name ?? $leave->type),
            'color' => $color,
            'text_color' => $this->leaveTextColor($color),
            'duration_days' => $leave->duration_days,
            'reason' => $leave->reason,
            'status' => $leave->status?->value,
            'can_edit' => $this->canEditLeave($leave),
            'can_delete' => $this->canDeleteLeaves || $this->canEditLeave($leave),
            'can_approve' => $this->canApproveLeave($leave),
        ];
    }

    private function canApproveLeave(Leave $leave): bool
    {
        $user = Auth::user();

        return $user !== null && $leave->canBeApprovedBy($user);
    }

    private function canEditLeave(Leave $leave): bool
    {
        if (!in_array($leave->status, [LeaveStatusEnum::PENDING, LeaveStatusEnum::APPROVED], true)) {
            return false;
        }

        $department = $leave->employee?->department;

        return collect($this->approverDepartments)->contains(fn (?string $approverDepartment) => $approverDepartment === null || $approverDepartment === $department);
    }

    private function leaveHexColor(?string $color): string
    {
        $color = strtolower(trim((string)$color));

        if (str_starts_with($color, '#')) {
            return $color;
        }

        return [
            'indigo' => '#6366f1',
            'green' => '#22c55e',
            'blue' => '#3b82f6',
            'gray' => '#6b7280',
            'grey' => '#6b7280',
            'red' => '#ef4444',
            'purple' => '#a855f7',
            'amber' => '#f59e0b',
            'yellow' => '#eab308',
            'orange' => '#f97316',
            'teal' => '#14b8a6',
            'cyan' => '#06b6d4',
            'pink' => '#ec4899',
            'lime' => '#84cc16',
            'emerald' => '#10b981',
            'black' => '#111827',
            'white' => '#e5e7eb',
        ][$color] ?? '#94a3b8';
    }

    private function surnameFirst(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return count($parts) > 1 ? array_pop($parts).', '.implode(' ', $parts) : $name;
    }

    private function leaveShortCode(?string $name): string
    {
        preg_match_all('/\p{L}+/u', (string)$name, $words);

        return collect($words[0])->take(2)->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
    }

    private function leaveTextColor(string $hex): string
    {
        if (!preg_match('/^#([0-9a-f]{6})$/i', $hex, $match)) {
            return '#ffffff';
        }

        $value = hexdec($match[1]);
        $luminance = (0.299 * (($value >> 16) & 255) + 0.587 * (($value >> 8) & 255) + 0.114 * ($value & 255)) / 255;

        return $luminance > 0.62 ? '#1f2937' : '#ffffff';
    }

    /**
     * @param Carbon $visibleStart
     * @param Carbon $visibleEnd
     * @param Carbon|null $monthStart
     * @param Carbon|null $monthEnd
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildWeeks(
        Carbon  $visibleStart,
        Carbon  $visibleEnd,
        ?Carbon $monthStart = null,
        ?Carbon $monthEnd = null,
    ): array {
        $weeks = [];
        $weekIndex = 0;

        $currentWeekStart = $visibleStart->copy()->startOfWeek(Carbon::MONDAY);
        $lastWeekStart = $visibleEnd->copy()->startOfWeek(Carbon::MONDAY);

        while ($currentWeekStart->lte($lastWeekStart)) {
            $days = [];

            for ($i = 0; $i < 7; $i++) {
                $date = $currentWeekStart->copy()->addDays($i);

                $isCurrentMonth = true;
                if ($monthStart && $monthEnd) {
                    $isCurrentMonth = $date->betweenIncluded($monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay());
                }

                $days[] = [
                    'date' => $date->toDateString(),
                    'day_of_month' => $date->day,
                    'is_current_month' => $isCurrentMonth,
                    'is_weekend' => $date->isWeekend(),
                    'week_index' => $weekIndex,
                ];
            }

            $weeks[] = [
                'week_index' => $weekIndex,
                'start' => $currentWeekStart->toDateString(),
                'end' => $currentWeekStart->copy()->endOfWeek(Carbon::SUNDAY)->toDateString(),
                'days' => $days,
            ];

            $currentWeekStart->addWeek();
            $weekIndex++;
        }

        return $weeks;
    }

    /**
     * @param string $routeName
     * @param array $routeParameters
     *
     * @return array
     */
    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        $headCrumb = function (string $routeName, array $routeParameters) {
            return [
                [
                    'type' => 'simple',
                    'simple' => [
                        'route' => [
                            'name' => $routeName,
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Dashboard'),
                        'icon' => 'fal fa-bars',
                    ],
                ],
            ];
        };

        return match ($routeName) {
            'grp.org.hr.leaves.dashboard' =>
            array_merge(
                ShowHumanResourcesDashboard::make()->getBreadcrumbs($routeParameters),
                $headCrumb($routeName, $routeParameters)
            ),
            default => [],
        };
    }
}
