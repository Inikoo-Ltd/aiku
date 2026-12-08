<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\HumanResources\Overtime\UI;

use App\Actions\HumanResources\Leave\UI\ShowLeaveReport;
use App\Actions\HumanResources\WithGroupedReport;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithHumanResourcesAuthorisation;
use App\Actions\UI\HumanResources\ShowHumanResourcesDashboard;
use App\Enums\HumanResources\Overtime\OvertimeRequestStatusEnum;
use App\Models\HumanResources\OvertimeRequest;
use App\Models\HumanResources\OvertimeType;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ShowOvertimeReport extends OrgAction
{
    use WithHumanResourcesAuthorisation;
    use WithOvertimeSubNavigation;
    use WithGroupedReport;

    private const array STATUSES = [
        'approved' => [OvertimeRequestStatusEnum::APPROVED, OvertimeRequestStatusEnum::RECORDED],
        'pending'  => [OvertimeRequestStatusEnum::PENDING],
        'rejected' => [OvertimeRequestStatusEnum::REJECTED, OvertimeRequestStatusEnum::CANCELLED],
    ];

    public function rules(): array
    {
        return [
            'from'       => ['sometimes', 'date'],
            'to'         => ['sometimes', 'date'],
            'type'       => ['sometimes', 'nullable', 'integer'],
            'department' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status'     => ['sometimes', 'string', 'in:approved,pending,rejected,all'],
            'group_by'   => ['sometimes', 'string', 'in:'.implode(',', ShowLeaveReport::GROUP_BY)],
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
        $from     = Carbon::parse($filters['from'] ?? now()->startOfMonth())->toDateString();
        $to       = Carbon::parse($filters['to'] ?? now()->endOfMonth())->toDateString();
        $status   = $filters['status'] ?? 'approved';
        $groupBy  = $filters['group_by'] ?? 'employee';
        $timezone = $organisation->timezone->name ?? 'UTC';

        $requests = OvertimeRequest::query()
            ->where('organisation_id', $organisation->id)
            ->whereBetween('requested_date', [$from, $to])
            ->when($status !== 'all', fn ($query) => $query->whereIn('status', self::STATUSES[$status]))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('overtime_type_id', $type))
            ->when($filters['department'] ?? null, fn ($query, $department) => $query->whereHas('employee', fn ($employee) => $employee->where('department', $department)))
            ->with(['employee', 'overtimeType'])
            ->orderBy('requested_date')
            ->orderBy('requested_start_at')
            ->get();

        $rows = $requests->map(fn (OvertimeRequest $request) => [
            'employee'   => $request->employee
                ? $request->employee->contact_name.($request->employee->worker_number ? " ({$request->employee->worker_number})" : '')
                : '',
            'department' => $request->employee?->department ?: __('No department'),
            'type'       => $request->overtimeType?->name ?? __('No type'),
            'date'       => $request->requested_date->format('d M Y'),
            'start'      => $request->requested_start_at?->timezone($timezone)->format('H:i') ?? '',
            'requested'  => round(($request->requested_duration_minutes ?? 0) / 60, 2),
            'recorded'   => round(($request->recorded_duration_minutes ?? 0) / 60, 2),
            'status'     => OvertimeRequestStatusEnum::labels()[$request->status->value],
            'reason'     => $request->reason ?? '',
        ]);

        $report = $this->groupReport($rows, [
            ['key' => 'employee', 'label' => __('Staff member')],
            ['key' => 'department', 'label' => __('Department')],
            ['key' => 'type', 'label' => __('Overtime type')],
            ['key' => 'date', 'label' => __('Date')],
            ['key' => 'start', 'label' => __('Start')],
            ['key' => 'requested', 'label' => __('Requested hours'), 'align' => 'right', 'total' => true, 'decimals' => 2],
            ['key' => 'recorded', 'label' => __('Recorded hours'), 'align' => 'right', 'total' => true, 'decimals' => 2],
            ['key' => 'status', 'label' => __('Status')],
            ['key' => 'reason', 'label' => __('Reason')],
        ], $groupBy);

        $typeName = isset($filters['type']) ? OvertimeType::where('organisation_id', $organisation->id)->find($filters['type'])?->name : null;

        return [
            'title'    => __('Overtime report :from to :to', ['from' => Carbon::parse($from)->format('d M Y'), 'to' => Carbon::parse($to)->format('d M Y')]),
            'subtitle' => implode(' · ', [
                $filters['department'] ?? __('All departments'),
                $typeName ?? __('All overtime types'),
                $status === 'all' ? __('All decisions') : $this->statusOptions()[$status],
            ]),
            'filters'  => [
                'from'       => $from,
                'to'         => $to,
                'type'       => $filters['type'] ?? null,
                'department' => $filters['department'] ?? null,
                'status'     => $status,
                'group_by'   => $groupBy,
            ],
            'report'   => $report,
        ];
    }

    private function statusOptions(): array
    {
        return [
            'approved' => __('Approved or recorded'),
            'pending'  => __('Pending'),
            'rejected' => __('Rejected or cancelled'),
            'all'      => __('All decisions'),
        ];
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
            'title'       => __('Overtime report'),
            'pageHead'    => [
                'title'         => __('Overtime report'),
                'icon'          => ['icon' => ['fal', 'fa-user-hard-hat'], 'title' => __('Human resources')],
                'iconRight'     => ['icon' => ['fal', 'fa-file-alt'], 'title' => __('Report')],
                'subNavigation' => $this->getOvertimeSubNavigation($request),
            ],
            ...$data,
            'routeName' => 'grp.org.hr.overtime.report',
            'options'   => [
                'type'       => OvertimeType::where('organisation_id', $organisation->id)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (OvertimeType $type) => ['value' => $type->id, 'label' => $type->name]),
                'department' => ShowLeaveReport::make()->departmentOptions($organisation),
                'status'     => collect($this->statusOptions())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
                'group_by'   => [
                    ['value' => 'employee', 'label' => __('Staff member')],
                    ['value' => 'department', 'label' => __('Department')],
                    ['value' => 'type', 'label' => __('Overtime type')],
                ],
            ],
            'labels'    => ['type' => __('Overtime type')],
        ]);
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowHumanResourcesDashboard::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => 'grp.org.hr.overtime.report', 'parameters' => $routeParameters],
                        'label' => __('Overtime report'),
                    ],
                ],
            ]
        );
    }
}
