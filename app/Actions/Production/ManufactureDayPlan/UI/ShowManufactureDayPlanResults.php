<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan\UI;

use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\UI\IndexJobOrderPlan;
use App\Actions\Production\ManufactureDayPlan\GetDayPlanResults;
use App\Actions\Production\ManufactureDayPlan\WithDayPlanAuthorisation;
use App\InertiaTable\InertiaTable;
use App\Models\Production\ManufactureDayPlan;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use Closure;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * How an approved day went against the plan as it was approved. Hours and quantities only, never pay.
 */
class ShowManufactureDayPlanResults extends OrgAction
{
    use WithDayPlanAuthorisation;

    private string $date;

    public function authorize(ActionRequest $request): bool
    {
        return self::canView($request->user(), $this->production);
    }

    public function asController(Organisation $organisation, Production $production, ActionRequest $request): ?ManufactureDayPlan
    {
        $this->initialisationFromProduction($production, $request);
        $this->date = IndexJobOrderPlan::parseDate($request->query('date'), $production);

        return $this->handle($production, $this->date);
    }

    public function handle(Production $production, string $date): ?ManufactureDayPlan
    {
        return $date > IndexJobOrderPlan::today($production)
            ? null
            : ManufactureDayPlan::where('production_id', $production->id)->whereDate('date', $date)->whereNotNull('approved_steps')->first();
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->withEmptyState(['title' => __('No approved plan to compare for this day')])
                ->column(key: 'name', label: __('Artisan and work'), canBeHidden: false)
                ->column(key: 'planned', label: __('Planned'), canBeHidden: false, align: 'right')
                ->column(key: 'actual', label: __('Actual'), canBeHidden: false, align: 'right')
                ->column(key: 'expected', label: __('Planned for what was made'), canBeHidden: false, align: 'right')
                ->column(key: 'made', label: __('Made'), canBeHidden: false, align: 'right')
                ->column(key: 'result', label: __('Result'), canBeHidden: false);
        };
    }

    public function htmlResponse(?ManufactureDayPlan $plan, ActionRequest $request): Response
    {
        $routeParameters = Arr::only($request->route()->originalParameters(), ['organisation', 'production']);
        $results         = $plan ? GetDayPlanResults::run($plan) : null;
        $artisans        = $results['artisans'] ?? [];

        return Inertia::render(
            'Org/Production/ManufactureDayPlanResults',
            [
                'breadcrumbs' => array_merge(IndexJobOrderPlan::make()->getBreadcrumbs($routeParameters), [[
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => 'grp.org.productions.show.operations.day_plan_results', 'parameters' => $routeParameters],
                        'label' => __('Planned vs actual'),
                    ],
                ]]),
                'title'    => __('Planned vs actual'),
                'pageHead' => [
                    'title'   => __('Planned vs actual'),
                    'icon'    => ['icon' => ['fal', 'fa-balance-scale'], 'title' => __('Planned vs actual')],
                    'actions' => [[
                        'type'  => 'button',
                        'style' => 'tertiary',
                        'icon'  => 'fal fa-calendar-check',
                        'label' => __('Plan the day'),
                        'route' => [
                            'name'       => 'grp.org.productions.show.operations.day_plan_proposal',
                            'parameters' => $routeParameters + ['date' => $this->date],
                        ],
                    ]],
                ],
                'date'    => $this->date,
                'today'   => IndexJobOrderPlan::today($this->production),
                'totals'  => $results['totals'] ?? null,
                'sources' => $results['sources'] ?? [],
                'data'    => JsonResource::collection(new LengthAwarePaginator($artisans, count($artisans), max(1, count($artisans)))),
            ]
        )->table($this->tableStructure());
    }
}
