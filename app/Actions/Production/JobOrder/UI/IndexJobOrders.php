<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 09 Aug 2026 10:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\JobOrder\UI;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\GetJobOrdersDoneNotReceived;
use App\Actions\Production\Production\UI\ShowOperationsDashboard;
use App\Http\Resources\Production\JobOrdersResource;
use App\InertiaTable\InertiaTable;
use App\Models\Production\JobOrder;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexJobOrders extends OrgAction
{
    /** @var Collection<int, array{done_at: \Illuminate\Support\Carbon, days: int, artefacts: array<int, int>}>|null */
    private ?Collection $doneNotReceived = null;

    public function authorize(ActionRequest $request): bool
    {
        $this->canEdit = $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.orchestrate",
        ]);

        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            'productions-view.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.view",
        ]);
    }

    public function asController(Organisation $organisation, Production $production, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($production);
    }

    public function handle(Production $production, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('job_orders.reference', $value)
                    ->orWhereExists(function ($query) use ($value) {
                        $query->selectRaw('1')
                            ->from('job_order_items')
                            ->join('artefacts', 'artefacts.id', 'job_order_items.artefact_id')
                            ->whereColumn('job_order_items.job_order_id', 'job_orders.id')
                            ->whereNull('job_order_items.deleted_at')
                            ->whereRaw('artefacts.code COLLATE "C" ILIKE ?', [addcslashes($value, '%_\\').'%']);
                    });
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(JobOrder::class)
            ->where('job_orders.production_id', $production->id);

        foreach ($this->getElementGroups($production) as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine'],
                prefix: $prefix
            );
        }

        $doneNotReceived = $this->doneNotReceived($production);

        $jobOrders = $queryBuilder
            ->leftJoin('job_order_item_tasks', 'job_order_item_tasks.job_order_id', 'job_orders.id')
            ->leftJoin('employees', 'employees.id', 'job_orders.employee_id')
            ->select('job_orders.id', 'job_orders.slug', 'job_orders.reference', 'job_orders.state', 'job_orders.date', 'employees.contact_name as artisan')
            ->selectRaw("job_orders.data->'hold'->>'reason' as hold_reason")
            ->selectRaw("(select string_agg(distinct artefacts.code, ', ') from job_order_items join artefacts on artefacts.id = job_order_items.artefact_id where job_order_items.job_order_id = job_orders.id and job_order_items.deleted_at is null) as products")
            ->selectRaw('count(job_order_item_tasks.id) as number_tasks')
            ->selectRaw("count(job_order_item_tasks.id) filter (where job_order_item_tasks.state = 'done') as number_tasks_done")
            ->groupBy('job_orders.id', 'employees.contact_name')
            ->defaultSort('-date')
            ->allowedSorts(['reference', 'date', 'state', 'artisan'])
            ->allowedFilters([
                $globalSearch,
                AllowedFilter::exact('employee_id', 'job_orders.employee_id'),
                AllowedFilter::callback('artisan', fn ($query, $value) => $query->where('employees.slug', $value)),
                AllowedFilter::exact('state', 'job_orders.state'),
            ])
            ->withBetweenDates(['date', 'received_at'], $prefix)
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();

        $jobOrders->getCollection()->each(function (JobOrder $jobOrder) use ($doneNotReceived) {
            $jobOrder->done_not_received_days = $doneNotReceived->get($jobOrder->id)['days'] ?? null;
        });

        return $jobOrders;
    }

    /** @return Collection<int, array{done_at: \Illuminate\Support\Carbon, days: int, artefacts: array<int, int>}> */
    private function doneNotReceived(Production $production): Collection
    {
        return $this->doneNotReceived ??= GetJobOrdersDoneNotReceived::run($production);
    }

    /** @return array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}> */
    public function getElementGroups(Production $production): array
    {
        $onHold          = JobOrder::where('production_id', $production->id)->whereRaw("data->'hold' is not null")->count();
        $doneNotReceived = $this->doneNotReceived($production);

        return [
            'hold' => [
                'label'    => __('Hold'),
                'elements' => [
                    'on_hold'     => [__('On hold'), $onHold],
                    'not_on_hold' => [__('Not on hold'), JobOrder::where('production_id', $production->id)->count() - $onHold],
                ],
                'engine' => function ($query, $elements) {
                    if (in_array('on_hold', $elements) && !in_array('not_on_hold', $elements)) {
                        $query->whereRaw("job_orders.data->'hold' is not null");
                    } elseif (in_array('not_on_hold', $elements) && !in_array('on_hold', $elements)) {
                        $query->whereRaw("job_orders.data->'hold' is null");
                    }
                },
            ],
            'receiving' => [
                'label'    => __('Receiving'),
                'elements' => [
                    'done_not_received' => [__('Done – not received'), $doneNotReceived->count()],
                    'other'             => [__('Other'), JobOrder::where('production_id', $production->id)->count() - $doneNotReceived->count()],
                ],
                'engine' => function ($query, $elements) use ($doneNotReceived) {
                    if (in_array('done_not_received', $elements) && !in_array('other', $elements)) {
                        $ids = $doneNotReceived->keys()->map(fn ($id) => (int) $id)->all() ?: [0];
                        $query->whereIn('job_orders.id', $ids)
                            ->orderByRaw('array_position(array['.implode(',', $ids).']::bigint[], job_orders.id)');
                    } elseif (in_array('other', $elements) && !in_array('done_not_received', $elements)) {
                        $query->whereNotIn('job_orders.id', $doneNotReceived->keys()->all());
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    private function artisanOptions(Production $production): array
    {
        return JobOrder::where('job_orders.production_id', $production->id)
            ->join('employees', 'employees.id', 'job_orders.employee_id')
            ->distinct()
            ->orderBy('employees.contact_name')
            ->pluck('employees.contact_name', 'employees.slug')
            ->all();
    }

    public function tableStructure(Production $production, $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($production, $prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }
            foreach ($this->getElementGroups($production) as $key => $elementGroup) {
                $table->elementGroup(key: $key, label: $elementGroup['label'], elements: $elementGroup['elements']);
            }
            $table
                ->withGlobalSearch(__('Reference or product code'))
                ->selectFilter('artisan', $this->artisanOptions($production), __('For'))
                ->betweenDates(['date', 'received_at'])
                ->withEmptyState(
                    [
                        'title'       => __('No job orders yet'),
                        'description' => $this->canEdit ? __('Create your first job order to feed the manufacture floor') : null,
                        'count'       => $production->stats->number_job_orders,
                    ]
                )
                ->column(key: 'reference', label: __('Reference'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'state', label: __('State'), canBeHidden: false, sortable: true)
                ->column(key: 'artisan', label: __('For'), canBeHidden: false, sortable: true)
                ->column(key: 'products', label: __('Products'), canBeHidden: false)
                ->column(key: 'date', label: __('Date'), canBeHidden: false, sortable: true)
                ->column(key: 'tasks', label: __('Tasks done'), canBeHidden: false)
                ->defaultSort('-date');
        };
    }

    public function jsonResponse(LengthAwarePaginator $jobOrders): AnonymousResourceCollection
    {
        return JobOrdersResource::collection($jobOrders);
    }

    public function htmlResponse(LengthAwarePaginator $jobOrders, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Production/JobOrders',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => __('Job orders'),
                'pageHead'    => [
                    'title'   => __('Job orders'),
                    'icon'    => [
                        'icon'  => ['fal', 'fa-sort-shapes-down'],
                        'title' => __('Job orders'),
                    ],
                    'actions' => [
                        $this->canEdit ? [
                            'type'    => 'button',
                            'style'   => 'create',
                            'tooltip' => __('New job order'),
                            'label'   => __('job order'),
                            'route'   => [
                                'name'       => 'grp.org.productions.show.to_produce.index',
                                'parameters' => [
                                    'organisation' => $this->organisation->slug,
                                    'production'   => $this->production->slug,
                                    'create'       => 1,
                                ],
                            ],
                        ] : null,
                    ],
                ],
                'data'        => JobOrdersResource::collection($jobOrders),
            ]
        )->table($this->tableStructure($this->production));
    }

    public function getBreadcrumbs(array $routeParameters, $suffix = null): array
    {
        $routeParameters = Arr::only($routeParameters, ['organisation', 'production']);

        return array_merge(
            (new ShowOperationsDashboard())->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.productions.show.operations.job-orders.index',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Job orders'),
                    ],
                    'suffix' => $suffix,
                ],
            ]
        );
    }
}
