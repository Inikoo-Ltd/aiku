<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Apr 2024 16:54:01 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\RecurringBill\UI;

use App\Actions\Fulfilment\Fulfilment\UI\ShowFulfilment;
use App\Actions\Fulfilment\FulfilmentCustomer\ShowFulfilmentCustomer;
use App\Actions\Fulfilment\PalletReturn\ChargePlatformFulfilmentOrder;
use App\Actions\Fulfilment\RecurringBill\WithRecurringBillsSubNavigation;
use App\Actions\Fulfilment\WithFulfilmentCustomerSubNavigation;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentShopAuthorisation;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Http\Resources\Fulfilment\RecurringBillsResource;
use App\InertiaTable\InertiaTable;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\RecurringBill;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexRecurringBills extends OrgAction
{
    use WithFulfilmentCustomerSubNavigation;
    use WithRecurringBillsSubNavigation;
    use WithFulfilmentShopAuthorisation;

    private Fulfilment|FulfilmentCustomer $parent;
    private string $bucket;



    public function asController(Organisation $organisation, Fulfilment $fulfilment, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $fulfilment;
        $this->bucket = 'all';
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle(parent: $fulfilment, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function current(Organisation $organisation, Fulfilment $fulfilment, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $fulfilment;
        $this->bucket = 'current';
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle(parent: $fulfilment, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function former(Organisation $organisation, Fulfilment $fulfilment, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $fulfilment;
        $this->bucket = 'former';
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle(parent: $fulfilment, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function monthEndCheck(Organisation $organisation, Fulfilment $fulfilment, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $fulfilment;
        $this->bucket = 'month_end_check';
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle(parent: $fulfilment, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilmentCustomer(Organisation $organisation, Fulfilment $fulfilment, FulfilmentCustomer $fulfilmentCustomer, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $fulfilmentCustomer;
        $this->bucket = 'all';
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle(parent: $fulfilmentCustomer, bucket: $this->bucket);
    }

    public function handle(Fulfilment|FulfilmentCustomer $parent, $prefix = null, $bucket = null): LengthAwarePaginator
    {

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereAnyWordStartWith('recurring_bills.reference', $value)
                    ->orWhereStartWith('recurring_bills.slug', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(RecurringBill::class);

        if ($parent instanceof FulfilmentCustomer) {
            $queryBuilder->where('recurring_bills.fulfilment_customer_id', $parent->id);
        } elseif ($bucket == 'current' || $bucket == 'month_end_check') {
            $queryBuilder->where('recurring_bills.fulfilment_id', $parent->id)
                ->where('recurring_bills.status', RecurringBillStatusEnum::CURRENT);
        } elseif ($bucket == 'former') {
            $queryBuilder->where('recurring_bills.fulfilment_id', $parent->id)
                ->where('recurring_bills.status', RecurringBillStatusEnum::FORMER);
        } else {
            $queryBuilder->where('recurring_bills.fulfilment_id', $parent->id);
        }
        $queryBuilder->join('recurring_bill_stats', 'recurring_bill_stats.recurring_bill_id', '=', 'recurring_bills.id');

        $queryBuilder->join('fulfilment_customers', 'recurring_bills.fulfilment_customer_id', '=', 'fulfilment_customers.id');
        $queryBuilder->join('customers', 'fulfilment_customers.customer_id', '=', 'customers.id');
        $queryBuilder->join('currencies', 'recurring_bills.currency_id', '=', 'currencies.id');

        $queryBuilder->select([
                'recurring_bills.id',
                'recurring_bills.slug',
                'recurring_bills.status',
                'recurring_bills.reference',
                'recurring_bills.start_date',
                'recurring_bills.end_date',
                'recurring_bills.net_amount',
                'recurring_bill_stats.number_transactions',
                'fulfilment_customers.slug as fulfilment_customer_slug',
                'customers.name as customer_name',
                'currencies.code as currency_code',
                'currencies.symbol as currency_symbol',
            ]);

        $allowedSorts = ['reference', 'number_transactions', 'net_amount', 'start_date', 'end_date'];

        if ($bucket == 'month_end_check') {
            $this->addMonthEndCheckColumns($queryBuilder);
            $allowedSorts = [...$allowedSorts, 'customer_name', 'orders_dispatched', 'items_dispatched', 'orders_not_charged', 'labels', 'storage_amount', 'services_amount'];
        }

        return $queryBuilder
            ->defaultSort('reference')
            ->allowedSorts($allowedSorts)
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    /**
     * What the dispatched orders and the storage on each next bill add up to, so the bill can be checked
     * before it is invoiced. An order not charged is a dispatched order with nothing priced above zero on it.
     * Shopify and TikTok orders packed outside aiku have no picked lines: their items are the pick charge.
     */
    private function addMonthEndCheckColumns(QueryBuilder $queryBuilder): void
    {
        $dispatchedOrders = "from pallet_returns where pallet_returns.recurring_bill_id = recurring_bills.id and pallet_returns.state = 'dispatched' and pallet_returns.deleted_at is null";

        $platformItemsPicked = "(select coalesce(sum(fulfilment_transactions.quantity), 0) from pallet_returns
            join customer_sales_channels on customer_sales_channels.id = pallet_returns.customer_sales_channel_id
            join fulfilment_transactions on fulfilment_transactions.parent_type = 'PalletReturn' and fulfilment_transactions.parent_id = pallet_returns.id
            join assets on assets.id = fulfilment_transactions.asset_id and assets.code = customer_sales_channels.settings->'".ChargePlatformFulfilmentOrder::CHARGES."'->>'pick'
            where pallet_returns.recurring_bill_id = recurring_bills.id and pallet_returns.state = 'dispatched' and pallet_returns.deleted_at is null)";

        $queryBuilder->selectRaw("(select count(*) $dispatchedOrders) as orders_dispatched")
            ->selectRaw("(select coalesce(sum(pallet_return_items.quantity_dispatched), 0) from pallet_return_items where pallet_return_items.pallet_return_id in (select pallet_returns.id $dispatchedOrders)) + $platformItemsPicked as items_dispatched")
            ->selectRaw("(select count(*) $dispatchedOrders and not exists (select 1 from fulfilment_transactions where fulfilment_transactions.parent_type = 'PalletReturn' and fulfilment_transactions.parent_id = pallet_returns.id and fulfilment_transactions.net_amount > 0)) as orders_not_charged")
            ->selectRaw("(select count(*) from model_has_shipments where model_has_shipments.model_type = 'PalletReturn' and model_has_shipments.model_id in (select pallet_returns.id $dispatchedOrders)) as labels")
            ->selectRaw("(select coalesce(sum(recurring_bill_transactions.net_amount), 0) from recurring_bill_transactions where recurring_bill_transactions.recurring_bill_id = recurring_bills.id and recurring_bill_transactions.item_type in ('Pallet', 'Space')) as storage_amount")
            ->selectRaw("(select coalesce(sum(recurring_bill_transactions.net_amount), 0) from recurring_bill_transactions where recurring_bill_transactions.recurring_bill_id = recurring_bills.id and recurring_bill_transactions.item_type not in ('Pallet', 'Space')) as services_amount");
    }

    public function tableStructure(Fulfilment|FulfilmentCustomer $parent, ?array $modelOperations = null, $prefix = null, ?string $bucket = null): Closure
    {
        return function (InertiaTable $table) use ($parent, $modelOperations, $prefix, $bucket) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table
                ->withModelOperations($modelOperations)
                ->withGlobalSearch()
                ->withEmptyState(
                    match (class_basename($parent)) {
                        'Fulfilment' => [
                            'title'       => __("You don't have any recurring bill yet").' 😭',
                            'description' => __("Dont worry soon you will be pretty busy"),
                            'count'       => $parent->stats->number_recurring_bills,

                        ],
                        'FulfilmentCustomer' => [
                            'title' => __("This customer don't have any recurring bill yet").' 😭',
                            'count' => $parent->number_recurring_bills
                        ]
                    }
                );
            $table->column(key: 'status_icon', label: '', canBeHidden: false, type: 'icon');
            $table->column(key: 'reference', label: __('Reference'), canBeHidden: false, sortable: true, searchable: true);
            if ($parent instanceof Fulfilment) {
                $table->column(key: 'customer_name', label: __('customer'), canBeHidden: false, sortable: true, searchable: true);
            }
            if ($bucket == 'month_end_check') {
                $table
                    ->column(key: 'end_date', label: __('end date'), canBeHidden: false, sortable: true, type: 'number')
                    ->column(key: 'orders_dispatched', label: __('orders'), canBeHidden: false, sortable: true, type: 'number')
                    ->column(key: 'items_dispatched', label: __('items'), canBeHidden: false, sortable: true, type: 'number')
                    ->column(key: 'orders_not_charged', label: __('not charged'), tooltip: __('Dispatched orders with nothing charged on them'), canBeHidden: false, sortable: true, type: 'number')
                    ->column(key: 'labels', label: __('labels'), tooltip: __('Shipping labels made in Aiku'), canBeHidden: false, sortable: true, type: 'number')
                    ->column(key: 'storage_amount', label: __('storage'), canBeHidden: false, sortable: true, type: 'currency')
                    ->column(key: 'services_amount', label: __('services'), canBeHidden: false, sortable: true, type: 'currency')
                    ->column(key: 'net_amount', label: __('net'), canBeHidden: false, sortable: true, type: 'currency');

                return;
            }
            $table
                ->column(key: 'number_transactions', label: __('items'), canBeHidden: false, sortable: true, searchable: true, type: 'currency')
                ->column(key: 'net_amount', label: __('net'), canBeHidden: false, sortable: true, searchable: true, type: 'currency')
                ->column(key: 'start_date', label: __('start date'), canBeHidden: false, sortable: true, searchable: true, type: 'currency')
                ->column(key: 'end_date', label: __('end date'), canBeHidden: false, sortable: true, searchable: true, type: 'currency');
        };
    }

    public function jsonResponse(LengthAwarePaginator $recurringBills): AnonymousResourceCollection
    {
        return RecurringBillsResource::collection($recurringBills);
    }

    public function htmlResponse(LengthAwarePaginator $recurringBills, ActionRequest $request): Response
    {
        $subNavigation = [];

        $icon       = ['fal', 'fa-receipt'];
        $title      = __('Recurring bills');
        $afterTitle = null;
        $iconRight  = null;

        if ($this->parent instanceof FulfilmentCustomer) {
            $subNavigation = $this->getFulfilmentCustomerSubNavigation($this->parent, $request);
            $icon          = ['fal', 'fa-user'];
            $title         = $this->parent->customer->name;
            $iconRight     = [
                'icon' => 'fal fa-receipt',
            ];
            $afterTitle    = [

                'label' => __('recurring bills')
            ];
        } elseif ($this->parent instanceof Fulfilment) {
            $subNavigation = $this->getRecurringBillsNavigation($this->parent, $request);
            if ($this->bucket == 'current') {
                $title = __('Next bills');
            } elseif ($this->bucket == 'former') {
                $title = __('Former bills');
            } elseif ($this->bucket == 'month_end_check') {
                $title = __('Month-end check');
            }
        }

        return Inertia::render(
            'Org/Fulfilment/RecurringBills',
            [
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'       => $title,
                'pageHead'    => [
                    'title'         => $title,
                    'afterTitle'    => $afterTitle,
                    'iconRight'     => $iconRight,
                    'icon'          => $icon,
                    'subNavigation' => $subNavigation,
                ],
                'data'        => RecurringBillsResource::collection($recurringBills)
            ]
        )->table(
            $this->tableStructure(
                parent: $this->parent,
                bucket: $this->bucket,
            )
        );
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        $headCrumb = function (array $routeParameters = []) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Recurring bills'),
                        'icon'  => 'fal fa-bars'
                    ],
                ],
            ];
        };


        return match ($routeName) {
            'grp.org.fulfilments.show.operations.recurring_bills.index' => array_merge(
                ShowFulfilment::make()->getBreadcrumbs(
                    $routeParameters
                ),
                $headCrumb(
                    [
                        'name'       => 'grp.org.fulfilments.show.operations.recurring_bills.index',
                        'parameters' => $routeParameters
                    ]
                )
            ),
            'grp.org.fulfilments.show.operations.recurring_bills.current.index' => array_merge(
                ShowFulfilment::make()->getBreadcrumbs(
                    $routeParameters
                ),
                $headCrumb(
                    [
                        'name'       => 'grp.org.fulfilments.show.operations.recurring_bills.current.index',
                        'parameters' => $routeParameters
                    ]
                )
            ),
            'grp.org.fulfilments.show.operations.recurring_bills.month_end_check.index' => array_merge(
                ShowFulfilment::make()->getBreadcrumbs(
                    $routeParameters
                ),
                $headCrumb(
                    [
                        'name'       => 'grp.org.fulfilments.show.operations.recurring_bills.month_end_check.index',
                        'parameters' => $routeParameters
                    ]
                )
            ),
            'grp.org.fulfilments.show.operations.recurring_bills.former.index' => array_merge(
                ShowFulfilment::make()->getBreadcrumbs(
                    $routeParameters
                ),
                $headCrumb(
                    [
                        'name'       => 'grp.org.fulfilments.show.operations.recurring_bills.former.index',
                        'parameters' => $routeParameters
                    ]
                )
            ),

            'grp.org.fulfilments.show.crm.customers.show.recurring_bills.index' => array_merge(
                ShowFulfilmentCustomer::make()->getBreadcrumbs(
                    $routeParameters
                ),
                $headCrumb(
                    [
                        'name'       => 'grp.org.fulfilments.show.crm.customers.show.recurring_bills.index',
                        'parameters' => Arr::only($routeParameters, ['organisation', 'fulfilment', 'fulfilmentCustomer'])
                    ]
                )
            ),
        };
    }
}
