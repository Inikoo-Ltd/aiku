<?php

namespace App\Actions\Dispatching\Reports;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithOrgReportsAuthorisation;
use App\Actions\UI\Reports\IndexReports;
use App\Enums\UI\Dispatching\PerformanceReportTabsEnum;
use App\Http\Resources\Dispatching\Reports\PerformanceReportResource;
use App\InertiaTable\InertiaTable;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexPackerPerformanceReport extends OrgAction
{
    use WithOrgReportsAuthorisation;
    private int $records;

    public function handle(Organisation $organisation, $prefix = null, $dateFilter = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where('users.contact_name', 'like', "%{$value}%");
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        // Subquery to get the oldest and newest packing dates per packer
        $packingDateRangeSubQuery = DB::table('packings')
            ->select(
                'packings.packer_user_id',
                DB::raw('MIN(DATE(packings.created_at)) as first_packing_date'),
                DB::raw('MAX(DATE(packings.created_at)) as last_packing_date')
            )
            ->join('delivery_notes', 'packings.delivery_note_id', '=', 'delivery_notes.id')
            ->where('delivery_notes.organisation_id', $organisation->id);

        // Subquery for metrics packing
        $packingsSubQuery = DB::table('packings')
            ->select(
                'packings.packer_user_id as packer_id',
                DB::raw('COUNT(DISTINCT packings.delivery_note_id) as deliveries'),
                DB::raw('SUM(packings.quantity) as items'),
                DB::raw("COUNT(DISTINCT CONCAT(packings.delivery_note_id, '-', delivery_note_items.org_stock_id)) as dp")
            )
            ->join('delivery_notes', 'packings.delivery_note_id', '=', 'delivery_notes.id')
            ->join('delivery_note_items', 'packings.delivery_note_item_id', '=', 'delivery_note_items.id')
            ->where('delivery_notes.organisation_id', $organisation->id);

        $this->records = QueryBuilder::for(User::class)
            ->joinSub($packingsSubQuery->clone()->groupBy('packings.packer_user_id'), 'packings_metrics', function ($join) {
                $join->on('users.id', '=', 'packings_metrics.packer_id');
            })
            ->distinct()
            ->count('users.contact_name');

        if ($dateFilter && !empty($dateFilter['created_at'])) {
            $raw = $dateFilter['created_at'];
            [$start, $end] = explode('-', $raw);
            $startDate = Carbon::createFromFormat('Ymd', $start)->format('Y-m-d');
            $endDate = Carbon::createFromFormat('Ymd', $end)->format('Y-m-d');

            $packingsSubQuery->whereBetween('packings.created_at', [$startDate, $endDate]);
            $packingDateRangeSubQuery->whereBetween('packings.created_at', [$startDate, $endDate]);
        }

        $packingsSubQuery->groupBy('packings.packer_user_id');
        $packingDateRangeSubQuery->groupBy('packings.packer_user_id');

        // Subquery for timesheet - only count working hours from the first to the last packing date
        $timesheetsSubQuery = DB::table('timesheets')
            ->select(
                'timesheets.subject_id as employee_id',
                DB::raw('SUM(timesheets.working_duration) / 3600 as hours')
            )
            ->join('employees', function ($join) use ($organisation) {
                $join->on('timesheets.subject_id', '=', 'employees.id')
                    ->where('employees.organisation_id', $organisation->id)
                    ->whereNull('employees.employment_end_at');
            })
            ->join('users', 'employees.contact_name', '=', 'users.contact_name')
            ->joinSub($packingDateRangeSubQuery, 'packing_dates', function ($join) {
                $join->on('users.id', '=', 'packing_dates.packer_user_id');
            })
            ->where('timesheets.subject_type', (new Employee())->getMorphClass())
            ->where('timesheets.organisation_id', $organisation->id)
            ->whereRaw('DATE(timesheets.date) BETWEEN packing_dates.first_packing_date AND packing_dates.last_packing_date')
            ->groupBy('timesheets.subject_id');

        $queryBuilder = QueryBuilder::for(User::class)
            ->joinSub($packingsSubQuery, 'packings_metrics', function ($join) {
                $join->on('users.id', '=', 'packings_metrics.packer_id');
            })
            ->leftJoin('employees', function ($join) use ($organisation) {
                $join->on('users.contact_name', '=', 'employees.contact_name')
                    ->where('employees.organisation_id', $organisation->id)
                    ->whereNull('employees.employment_end_at');
            })
            ->leftJoinSub($timesheetsSubQuery, 'timesheets_metrics', function ($join) {
                $join->on('employees.id', '=', 'timesheets_metrics.employee_id');
            })
            ->select(
                DB::raw('MAX(users.id) as id'),
                'users.contact_name as name',
                DB::raw('SUM(packings_metrics.deliveries) as deliveries'),
                DB::raw('SUM(packings_metrics.items) as items'),
                DB::raw('SUM(packings_metrics.dp) as dp'),
                DB::raw('SUM(COALESCE(timesheets_metrics.hours, 0)) as hours'),
                DB::raw('CASE WHEN (SUM(COALESCE(timesheets_metrics.hours, 0)) > 0) THEN (SUM(packings_metrics.dp) / SUM(COALESCE(timesheets_metrics.hours, 0))) ELSE 0 END as dp_per_hour'),
                DB::raw('0 as issues'), // Placeholder
                DB::raw('0 as issues_percentage'), // Placeholder
                DB::raw('0 as cartons'), // Placeholder
                DB::raw('0 as bonus'), // Placeholder
                DB::raw('0 as salary'), // Placeholder
                DB::raw('0 as bonus_net'), // Placeholder
                // DB::raw("COALESCE(CAST(employees.data->'salary'->>'hourly_rate' AS NUMERIC), 0) * COALESCE(timesheets_metrics.hours, 0) as salary"),
                // DB::raw("0 - (COALESCE(CAST(employees.data->'salary'->>'hourly_rate' AS NUMERIC), 0) * COALESCE(timesheets_metrics.hours, 0)) as bonus_net")
            )
            ->groupBy('users.contact_name');

        $totalDpQuery = DB::table('packings')
            ->join('delivery_notes', 'packings.delivery_note_id', '=', 'delivery_notes.id')
            ->join('delivery_note_items', 'packings.delivery_note_item_id', '=', 'delivery_note_items.id')
            ->where('delivery_notes.organisation_id', $organisation->id);

        if ($dateFilter && !empty($dateFilter['created_at'])) {
            $raw = $dateFilter['created_at'];
            [$start, $end] = explode('-', $raw);
            $startDate = Carbon::createFromFormat('Ymd', $start)->format('Y-m-d');
            $endDate = Carbon::createFromFormat('Ymd', $end)->format('Y-m-d');
            $totalDpQuery->whereBetween('packings.created_at', [$startDate, $endDate]);
        }

        $totalDp = $totalDpQuery->distinct()->count(DB::raw("CONCAT(packings.delivery_note_id, '-', delivery_note_items.org_stock_id)"));

        $queryBuilder->addSelect(DB::raw($totalDp > 0 ? "(SUM(packings_metrics.dp) / $totalDp) * 100 as dp_percentage" : '0 as dp_percentage'));

        return $queryBuilder
            ->allowedSorts(['name', 'deliveries', 'items', 'dp', 'dp_percentage', 'hours', 'dp_per_hour'])
            ->allowedFilters([$globalSearch])
            ->withBetweenDates(['created_at'])
            ->defaultSort('name')
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure($prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState(
                    [
                        'title'       => __('No Packer Performance Data'),
                        'description' => __('No data found for the selected period.'),
                        'count'       => $this->records,
                    ]
                )
                ->betweenDates(['created_at']);

            $table->column(key: 'name', label: __('Name'), sortable: true);
            $table->column(key: 'deliveries', label: __('Deliveries'), sortable: true, type: 'number');
            $table->column(key: 'items', label: __('Items'), sortable: true, type: 'number');
            $table->column(key: 'hours', label: __('Hours'), sortable: true, type: 'number');

            if ($prefix == PerformanceReportTabsEnum::OVERVIEW->value) {
                $table->column(key: 'dp', label: __('DP'), sortable: true, type: 'number');
                $table->column(key: 'dp_percentage', label: __('DP %'), sortable: true, type: 'percentage');
                $table->column(key: 'dp_per_hour', label: __('DP/Hour'), sortable: true, type: 'number');
                $table->column(key: 'issues', label: __('Issues'), sortable: true, type: 'number');
                $table->column(key: 'issues_percentage', label: __('Issues %'), sortable: true, type: 'percentage');
            }

            if ($prefix == PerformanceReportTabsEnum::BONUS->value) {
                $table->column(key: 'cartons', label: __('Cartons'), sortable: true, type: 'number');
                $table->column(key: 'bonus', label: __('Bonus'), sortable: true, type: 'currency');
                $table->column(key: 'salary', label: __('Salary'), sortable: true, type: 'currency');
                $table->column(key: 'bonus_net', label: __('Bonus Net'), sortable: true, type: 'currency');
            }
        };
    }

    public function asController(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($organisation, $request)->withTab(PerformanceReportTabsEnum::values());
        $dateFilter = $request->input('between', []);

        return $this->handle($organisation, PerformanceReportTabsEnum::OVERVIEW->value, $dateFilter);
    }

    public function inReports(Organisation $organisation): int
    {
        $this->handle($organisation);

        return $this->records;
    }

    public function htmlResponse(LengthAwarePaginator $data, ActionRequest $request): Response
    {
        $dateFilter = $request->input('between', []);

        return Inertia::render(
            'Org/Reports/PerformanceReport',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->getName(), $request->route()->originalParameters()),
                'title'       => __('Packer Performance Report'),
                'pageHead'    => [
                    'title' => __('Packer Performance Report'),
                    'icon'  => [
                        'title' => __('Packer Performance'),
                        'icon'  => 'fal fa-box-open'
                    ],
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => PerformanceReportTabsEnum::navigation(),
                ],

                PerformanceReportTabsEnum::OVERVIEW->value => $this->tab == PerformanceReportTabsEnum::OVERVIEW->value
                    ? fn () => PerformanceReportResource::collection($data)
                    : Inertia::optional(fn () => PerformanceReportResource::collection($data)),

                PerformanceReportTabsEnum::BONUS->value => $this->tab == PerformanceReportTabsEnum::BONUS->value
                    ? fn () => PerformanceReportResource::collection($this->handle($this->organisation, PerformanceReportTabsEnum::BONUS->value, $dateFilter))
                    : Inertia::optional(fn () => PerformanceReportResource::collection($this->handle($this->organisation, PerformanceReportTabsEnum::BONUS->value, $dateFilter))),
            ]
        )->table($this->tableStructure(PerformanceReportTabsEnum::OVERVIEW->value))
            ->table($this->tableStructure(PerformanceReportTabsEnum::BONUS->value));
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return array_merge(
            IndexReports::make()->getBreadcrumbs($routeName, $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-box-open',
                        'label' => __('Packer Performance'),
                        'route' => [
                            'name'       => 'grp.org.reports.packer-performance',
                            'parameters' => $routeParameters
                        ]
                    ]
                ],
            ],
        );
    }
}
