<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\HumanResources\Leave\UI;

use App\Actions\HumanResources\Leave\StoreLeave;
use App\Actions\HumanResources\WithGroupedReport;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithHumanResourcesAuthorisation;
use App\Actions\UI\HumanResources\ShowHumanResourcesDashboard;
use App\Enums\HumanResources\Leave\LeaveStatusEnum;
use App\Models\HumanResources\Leave;
use App\Models\HumanResources\LeaveType;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ShowLeaveReport extends OrgAction
{
    use WithHumanResourcesAuthorisation;
    use WithLeaveSubNavigation;
    use WithGroupedReport;

    public const array GROUP_BY = ['employee', 'department', 'type'];

    public function rules(): array
    {
        return [
            'from'       => ['sometimes', 'date'],
            'to'         => ['sometimes', 'date'],
            'type'       => ['sometimes', 'nullable', 'integer'],
            'department' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status'     => ['sometimes', 'string', 'in:approved,pending,rejected,all'],
            'group_by'   => ['sometimes', 'string', 'in:'.implode(',', self::GROUP_BY)],
            'format'     => ['sometimes', 'string', 'in:pdf,xlsx,csv'],
        ];
    }

    /**
     * @param array{from?: string, to?: string, type?: int|null, department?: string|null, status?: string, group_by?: string} $filters
     *
     * @return array{title: string, subtitle: string, filters: array<string, mixed>, report: array<string, mixed>}
     */
    public function handle(Organisation $organisation, array $filters): array
    {
        $from    = Carbon::parse($filters['from'] ?? now()->startOfMonth())->startOfDay();
        $to      = Carbon::parse($filters['to'] ?? now()->endOfMonth())->startOfDay();
        $status  = $filters['status'] ?? LeaveStatusEnum::APPROVED->value;
        $groupBy = $filters['group_by'] ?? 'employee';

        $leaves = Leave::query()
            ->where('organisation_id', $organisation->id)
            ->where('start_date', '<=', $to)
            ->where('end_date', '>=', $from)
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('leave_type_id', $type))
            ->when($filters['department'] ?? null, fn ($query, $department) => $query->whereHas('employee', fn ($employee) => $employee->where('department', $department)))
            ->with(['employee', 'leaveType'])
            ->orderBy('start_date')
            ->get();

        $rows = $leaves->map(fn (Leave $leave) => [
            'employee'   => $this->employeeLabel($leave),
            'department' => $leave->employee?->department ?: __('No department'),
            'type'       => $leave->leaveType?->name ?? $leave->type,
            'from'       => $leave->start_date->format('d M Y'),
            'to'         => $leave->end_date->format('d M Y'),
            'days'       => $this->daysInRange($leave, $from, $to),
            'status'     => LeaveStatusEnum::labels()[$leave->status->value],
            'reason'     => $leave->reason ?? '',
        ]);

        $report = $this->groupReport($rows, [
            ['key' => 'employee', 'label' => __('Staff member')],
            ['key' => 'department', 'label' => __('Department')],
            ['key' => 'type', 'label' => __('Leave type')],
            ['key' => 'from', 'label' => __('From')],
            ['key' => 'to', 'label' => __('To')],
            ['key' => 'days', 'label' => __('Days in range'), 'align' => 'right', 'total' => true, 'decimals' => 1],
            ['key' => 'status', 'label' => __('Status')],
            ['key' => 'reason', 'label' => __('Notes')],
        ], $groupBy);

        $typeName = isset($filters['type']) ? LeaveType::where('organisation_id', $organisation->id)->find($filters['type'])?->name : null;

        return [
            'title'    => __('Leave report :from to :to', ['from' => $from->format('d M Y'), 'to' => $to->format('d M Y')]),
            'subtitle' => implode(' · ', array_filter([
                $filters['department'] ?? __('All departments'),
                $typeName ?? __('All leave types'),
                $status === 'all' ? __('All decisions') : LeaveStatusEnum::labels()[$status],
            ])),
            'filters'  => [
                'from'       => $from->toDateString(),
                'to'         => $to->toDateString(),
                'type'       => $filters['type'] ?? null,
                'department' => $filters['department'] ?? null,
                'status'     => $status,
                'group_by'   => $groupBy,
            ],
            'report'   => $report,
        ];
    }

    private function employeeLabel(Leave $leave): string
    {
        $name = $leave->employee?->contact_name ?: $leave->employee_name;

        return $leave->employee?->worker_number ? "$name ({$leave->employee->worker_number})" : (string)$name;
    }

    private function daysInRange(Leave $leave, Carbon $from, Carbon $to): float
    {
        if ($leave->is_half_day) {
            return 0.5;
        }

        $dayLength = $leave->leaveType?->isHalfDay() ? 0.5 : 1.0;

        if ($leave->start_date->gte($from) && $leave->end_date->lte($to) || !$leave->employee) {
            return (float)$leave->duration_days * $dayLength;
        }

        return StoreLeave::make()->calculateDurationDays(
            $leave->start_date->max($from),
            $leave->end_date->min($to),
            $leave->employee
        ) * $dayLength;
    }

    public function asController(Organisation $organisation, ActionRequest $request): Response|HttpResponse
    {
        $this->initialisation($organisation, $request);

        $data = $this->handle($organisation, $this->validatedData);

        if (isset($this->validatedData['format'])) {
            return $this->downloadGroupedReport($data, $this->validatedData['format']);
        }

        return Inertia::render('Org/HumanResources/HrGroupedReport', [
            'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
            'title'       => __('Leave report'),
            'pageHead'    => [
                'title'         => __('Leave report'),
                'icon'          => ['icon' => ['fal', 'fa-user-hard-hat'], 'title' => __('Human resources')],
                'iconRight'     => ['icon' => ['fal', 'fa-file-alt'], 'title' => __('Report')],
                'subNavigation' => $this->getLeaveSubNavigation($request),
            ],
            ...$data,
            'routeName' => 'grp.org.hr.leaves.report',
            'options'   => [
                'type'       => LeaveType::where('organisation_id', $organisation->id)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (LeaveType $type) => ['value' => $type->id, 'label' => $type->name]),
                'department' => $this->departmentOptions($organisation),
                'status'     => [
                    ['value' => 'approved', 'label' => __('Approved')],
                    ['value' => 'pending', 'label' => __('Pending')],
                    ['value' => 'rejected', 'label' => __('Rejected')],
                    ['value' => 'all', 'label' => __('All decisions')],
                ],
                'group_by'   => [
                    ['value' => 'employee', 'label' => __('Staff member')],
                    ['value' => 'department', 'label' => __('Department')],
                    ['value' => 'type', 'label' => __('Leave type')],
                ],
            ],
            'labels'    => ['type' => __('Leave type')],
        ]);
    }

    public function departmentOptions(Organisation $organisation): array
    {
        return $organisation->employees()
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department')
            ->map(fn (string $department) => ['value' => $department, 'label' => $department])
            ->all();
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowHumanResourcesDashboard::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => 'grp.org.hr.leaves.report', 'parameters' => $routeParameters],
                        'label' => __('Leave report'),
                    ],
                ],
            ]
        );
    }
}
