<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\WonBackCustomer\UI;

use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\CRM\WonBackCustomer\RefreshWonBackCustomers;
use App\Actions\OrgAction;
use App\Http\Resources\CRM\WonBackCustomersResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Shop;
use App\Models\CRM\WonBackCustomer;
use App\Models\CRM\WonBackCustomerMonth;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * A shop's customers won back month by month. Everybody who sees the shop sees the counts; the customers behind them
 * are for those who may see the shop's customers or the organisation's reports.
 */
class IndexWonBackCustomers extends OrgAction
{
    private Shop $parent;
    private string $month;
    private bool $showNew = false;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->canSeeShop($this->shop) || $request->user()->authTo("org-reports.{$this->organisation->id}");
    }

    public function rules(): array
    {
        return [
            'month' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'show'  => ['sometimes', 'nullable', 'in:won_back,new'],
        ];
    }

    public function handle(Shop $shop, string $month, bool $isNew): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereWith('customers.reference', $value)
                    ->orWhereWith('customers.name', $value)
                    ->orWhereWith('won_back_customers.order_reference', $value);
            });
        });

        return QueryBuilder::for(WonBackCustomer::class)
            ->join('won_back_customer_months', 'won_back_customer_months.id', 'won_back_customers.won_back_customer_month_id')
            ->leftJoin('customers', 'customers.id', 'won_back_customers.customer_id')
            ->leftJoin('orders', 'orders.id', 'won_back_customers.order_id')
            ->leftJoin('shops as previous_shops', 'previous_shops.id', 'won_back_customers.previous_shop_id')
            ->where('won_back_customer_months.shop_id', $shop->id)
            ->where('won_back_customer_months.month', $month.'-01')
            ->where('won_back_customers.is_new', $isNew)
            ->select([
                'won_back_customers.*',
                'customers.name as customer_name',
                'customers.reference as customer_reference',
                'customers.slug as customer_slug',
                'orders.slug as order_slug',
                'previous_shops.code as previous_shop_code',
            ])
            ->defaultSort('ordered_at')
            ->allowedSorts(['customer_name', 'order_reference', 'ordered_at', 'net_amount', 'previous_ordered_at', 'days_since_previous'])
            ->allowedFilters([$globalSearch])
            ->withPaginator(null, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(bool $isNew): Closure
    {
        return function (InertiaTable $table) use ($isNew) {
            $table
                ->withGlobalSearch()
                ->withEmptyState(['title' => $isNew ? __('No new customers in this month') : __('No customers won back in this month')])
                ->column(key: 'customer_name', label: __('Customer'), canBeHidden: false, sortable: true)
                ->column(key: 'order_reference', label: __('Order'), canBeHidden: false, sortable: true)
                ->column(key: 'ordered_at', label: __('Order date'), canBeHidden: false, sortable: true)
                ->column(key: 'net_amount', label: __('Net'), canBeHidden: false, sortable: true, type: 'number', align: 'right');

            if (!$isNew) {
                $table
                    ->column(key: 'previous_ordered_at', label: __('Previous order'), canBeHidden: false, sortable: true)
                    ->column(key: 'days_since_previous', label: __('Days since'), canBeHidden: false, sortable: true, type: 'number', align: 'right');
            }

            $table->defaultSort('ordered_at');
        };
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): ?LengthAwarePaginator
    {
        $this->initialisationFromShop($shop, $request);
        $this->parent  = $shop;
        $this->month   = $this->validatedData['month'] ?? now($organisation->timezone->name)->format('Y-m');
        $this->showNew = ($this->validatedData['show'] ?? null) === 'new';

        return $this->canSeeCustomers($request) ? $this->handle($shop, $this->month, $this->showNew) : null;
    }

    private function canSeeCustomers(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            "crm.{$this->shop->id}.view",
            "org-reports.{$this->organisation->id}",
            "org-admin.{$this->organisation->id}",
            "org-supervisor.{$this->organisation->id}",
            "accounting.{$this->organisation->id}.view",
        ]);
    }

    /**
     * @return list<array{month: string, won_back: int, new: int, locks_on: string, is_locked: bool}>
     */
    private function months(): array
    {
        $timezone = $this->organisation->timezone->name;
        $selected = Carbon::parse($this->month.'-01', $timezone);
        $last     = now($timezone)->startOfMonth()->min($selected->copy()->addMonths(11));

        return WonBackCustomerMonth::where('shop_id', $this->parent->id)
            ->where('month', '>', $last->copy()->subMonths(12)->toDateString())
            ->where('month', '<=', $last->toDateString())
            ->orderBy('month')
            ->get()
            ->map(fn (WonBackCustomerMonth $month) => [
                'month'     => $month->month->format('Y-m'),
                'won_back'  => $month->number_won_back,
                'new'       => $month->number_new,
                'locks_on'  => RefreshWonBackCustomers::lockDate($month->month)->toDateString(),
                'is_locked' => $month->locked_at !== null,
            ])
            ->all();
    }

    public function htmlResponse(?LengthAwarePaginator $customers, ActionRequest $request): Response
    {
        $response = Inertia::render('Org/Reports/WonBackCustomers', [
            'title'         => __('Customers won back').' '.$this->parent->code,
            'breadcrumbs'   => $this->getBreadcrumbs($request->route()->originalParameters()),
            'pageHead'      => [
                'title' => __('Customers won back'),
                'model' => $this->parent->code,
                'icon'  => ['icon' => ['fal', 'fa-user-check'], 'title' => __('Customers won back')],
            ],
            'months'        => $this->months(),
            'selectedMonth' => $this->month,
            'show'          => $this->showNew ? 'new' : 'won_back',
            'rules'         => ['min_net_amount' => RefreshWonBackCustomers::MIN_NET_AMOUNT, 'min_days' => RefreshWonBackCustomers::MIN_DAYS_AWAY],
            'currencyCode'  => $this->organisation->currency->code,
            'timezone'      => $this->organisation->timezone->name,
            'data'          => $customers ? WonBackCustomersResource::collection($customers) : null,
        ]);

        return $customers ? $response->table($this->tableStructure($this->showNew)) : $response;
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowShop::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-user-check',
                        'label' => __('Customers won back'),
                        'route' => [
                            'name'       => 'grp.org.shops.show.dashboard.customers_won_back',
                            'parameters' => $routeParameters,
                        ],
                    ],
                ],
            ]
        );
    }
}
