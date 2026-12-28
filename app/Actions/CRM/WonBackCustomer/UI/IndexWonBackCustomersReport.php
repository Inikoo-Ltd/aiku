<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\WonBackCustomer\UI;

use App\Actions\CRM\WonBackCustomer\RefreshWonBackCustomers;
use App\Actions\OrgAction;
use App\Actions\UI\Reports\IndexReports;
use App\Http\Resources\CRM\WonBackCustomersReportResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * Customers won back in every shop of the organisation, one column per month of a year.
 */
class IndexWonBackCustomersReport extends OrgAction
{
    private int $year;
    private bool $showNew = false;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo("org-reports.{$this->organisation->id}");
    }

    public function rules(): array
    {
        return [
            'year' => ['sometimes', 'nullable', 'integer', 'min:'.$this->firstYear(), 'max:'.$this->currentYear()],
            'show' => ['sometimes', 'nullable', 'in:won_back,new'],
        ];
    }

    private function firstYear(): int
    {
        return Carbon::parse(RefreshWonBackCustomers::FIRST_MONTH)->year;
    }

    private function currentYear(): int
    {
        return now($this->organisation->timezone->name)->year;
    }

    public function handle(Organisation $organisation, int $year, bool $isNew): LengthAwarePaginator
    {
        $column = $isNew ? 'number_new' : 'number_won_back';
        $query  = QueryBuilder::for(RefreshWonBackCustomers::shopsQuery($organisation))
            ->leftJoin('won_back_customer_months', fn ($join) => $join->on('won_back_customer_months.shop_id', 'shops.id')
                ->whereBetween('won_back_customer_months.month', ["$year-01-01", "$year-12-31"]))
            ->groupBy('shops.id')
            ->select(['shops.id', 'shops.slug', 'shops.code', 'shops.name'])
            ->selectRaw("coalesce(sum(won_back_customer_months.$column), 0) as total");

        foreach (range(1, 12) as $month) {
            $query->selectRaw("sum(won_back_customer_months.$column) filter (where extract(month from won_back_customer_months.month) = $month) as month_$month");
        }

        return $query
            ->defaultSort('-total')
            ->allowedSorts(['code', 'total', ...array_map(fn (int $month) => "month_$month", range(1, 12))])
            ->withPaginator(null, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(int $year): Closure
    {
        return function (InertiaTable $table) use ($year) {
            $table->column(key: 'code', label: __('Shop'), canBeHidden: false, sortable: true);

            foreach (range(1, 12) as $month) {
                $table->column(
                    key: "month_$month",
                    label: ucfirst(Carbon::create($year, $month)->locale(app()->getLocale())->isoFormat('MMM')),
                    canBeHidden: false,
                    sortable: true,
                    type: 'number',
                    align: 'right'
                );
            }

            $table
                ->column(key: 'total', label: __('Total'), canBeHidden: false, sortable: true, type: 'number', align: 'right')
                ->defaultSort('-total');
        };
    }

    public function asController(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($organisation, $request);
        $this->year    = (int) ($this->validatedData['year'] ?? $this->currentYear());
        $this->showNew = ($this->validatedData['show'] ?? null) === 'new';

        return $this->handle($organisation, $this->year, $this->showNew);
    }

    public function htmlResponse(LengthAwarePaginator $shops, ActionRequest $request): Response
    {
        return Inertia::render('Org/Reports/WonBackCustomersReport', [
            'title'        => __('Customers won back'),
            'breadcrumbs'  => $this->getBreadcrumbs($request->route()->originalParameters()),
            'pageHead'     => [
                'title' => __('Customers won back'),
                'icon'  => ['icon' => ['fal', 'fa-user-check'], 'title' => __('Customers won back')],
            ],
            'year'         => $this->year,
            'years'        => range($this->firstYear(), $this->currentYear()),
            'show'         => $this->showNew ? 'new' : 'won_back',
            'rules'        => ['min_net_amount' => RefreshWonBackCustomers::MIN_NET_AMOUNT, 'min_days' => RefreshWonBackCustomers::MIN_DAYS_AWAY, 'lock_day' => RefreshWonBackCustomers::LOCK_DAY],
            'currencyCode' => $this->organisation->currency->code,
            'data'         => WonBackCustomersReportResource::collection($shops),
        ])->table($this->tableStructure($this->year));
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            IndexReports::make()->getBreadcrumbs('grp.org.reports.index', $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-user-check',
                        'label' => __('Customers won back'),
                        'route' => [
                            'name'       => 'grp.org.reports.customers-won-back',
                            'parameters' => $routeParameters,
                        ],
                    ],
                ],
            ]
        );
    }
}
