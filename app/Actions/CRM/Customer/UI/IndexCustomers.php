<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\UI;

use App\Actions\Accounting\EInvoice\GetCustomersDicStatus;
use App\Actions\Accounting\BankTransaction\UI\IndexBankIncoming;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\Comms\Mailshot\Filters\FilterByOrderValue;
use App\Actions\CRM\Customer\GetCustomerFilterStructure;
use App\Actions\CRM\Customer\GetCustomersQueryByRecipe;
use App\Actions\CRM\TrafficSource\GetAttributionWindow;
use App\Actions\CRM\TrafficSource\WithAttributionWindow;
use App\Actions\OrgAction;
use App\Actions\Overview\ShowGroupOverviewHub;
use App\Actions\Traits\Authorisations\WithCRMAuthorisation;
use App\Actions\Traits\WithCustomersSubNavigation;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Helpers\Tag\TagScopeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\TrafficSource\TrafficSourcesTypeEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Ordering\Transaction\UpcomingTransactionStateEnum;
use App\Enums\UI\CRM\CustomersTabsEnum;
use App\Exports\CRM\CustomersExport;
use App\Http\Resources\CRM\CustomersResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Shop;
use App\Models\Catalogue\Product;
use App\Models\CRM\Customer;
use App\Models\Helpers\Language;
use App\Actions\Retina\UI\Layout\GetPlatformLogo;
use App\Models\CRM\TrafficSource;
use App\Models\Helpers\Tag;
use App\Models\Discounts\Offer;
use App\Models\Ordering\UpcomingTransaction;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\HasSearchableText;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexCustomers extends OrgAction
{
    use WithAttributionWindow;
    use WithCustomersSubNavigation;
    use WithCRMAuthorisation;
    use HasSearchableText;
    use GetPlatformLogo;

    private Group|Shop|Organisation $parent;

    private array $customerFilters = [];

    private int $estimatedRecipients = 0;

    private array $stateFilter = [];

    private array $statusFilter = [];

    private ?string $upcomingFilter = null;



    private ?string $dicStatusFilter = null;

    private ?array $upcomingCounts = null;


    private ?Closure $largestMatchingOrderNetAmount = null;

    protected function recipeHasFilters(array $recipe): bool
    {
        return count(array_diff_key($recipe, ['all_customers' => true])) > 0;
    }

    /**
     * Shows the tag coming from the url (dashboard segments, tags index) as a By Tags chip in the
     * filter panel, so the panel and the export carry it instead of ignoring it.
     *
     * @return array<string, array{value: array<int, int>}>
     */
    protected function tagFilterAsRecipe(Shop $shop, ?string $prefix = null): array
    {
        $tagSlug = request()->input(($prefix ? $prefix.'_' : '').'filter.tag');

        if (!$tagSlug) {
            return [];
        }

        $tagId = Tag::where('slug', $tagSlug)
            ->where(function ($query) use ($shop) {
                $query->where('scope', TagScopeEnum::SYSTEM_CUSTOMER)
                    ->orWhere(function ($query) use ($shop) {
                        $query->whereIn('scope', [TagScopeEnum::ADMIN_CUSTOMER, TagScopeEnum::USER_CUSTOMER])
                            ->where('shop_id', $shop->id);
                    });
            })
            ->value('id');

        return $tagId ? ['by_interest' => ['value' => [$tagId]]] : [];
    }

    protected function getElementGroups($parent): array
    {
        $groups = [
            'state'  => [
                'label'    => __('State'),
                'elements' => array_merge_recursive(
                    CustomerStateEnum::labels(),
                    CustomerStateEnum::count($parent)
                ),
                'engine'   => function ($query, $elements) {
                    $query->whereIn('customers.state', $elements);
                }
            ],
            'status' => [
                'label'    => __('Status'),
                'elements' => array_merge_recursive(
                    CustomerStatusEnum::labels(),
                    CustomerStatusEnum::count($parent)
                ),
                'engine'   => function ($query, $elements) {
                    $query->whereIn('customers.status', $elements);
                }
            ]
        ];

        if ($parent instanceof Shop) {
            unset($groups['state'], $groups['status']);
        }

        return $groups;
    }

    protected function getStateFilter(): array
    {
        $states = request()->input('state', []);

        if (!is_array($states)) {
            $states = [$states];
        }

        return array_values(array_intersect($states, array_keys(CustomerStateEnum::labels())));
    }

    protected function getStatusFilter(): array
    {
        $statuses = request()->input('status', []);

        if (!is_array($statuses)) {
            $statuses = [$statuses];
        }

        return array_values(array_intersect($statuses, array_keys(CustomerStatusEnum::labels())));
    }

    protected function getUpcomingFilter(): ?string
    {
        $value = request()->input('upcoming');

        return in_array($value, ['ready', 'out_of_stock'], true) ? $value : null;
    }

    protected function outOfStockStatuses(): array
    {
        return [
            ProductStatusEnum::OUT_OF_STOCK->value,
            ProductStatusEnum::NOT_FOR_SALE->value,
        ];
    }

    protected function getUpcomingCounts(int $shopId): array
    {
        $base = UpcomingTransaction::query()
            ->where('shop_id', $shopId)
            ->where('state', UpcomingTransactionStateEnum::READY->value);

        return [
            'ready'      => (clone $base)->distinct()->count('customer_id'),
            'outOfStock' => (clone $base)
                ->whereHas('product', fn ($query) => $query->whereIn('status', $this->outOfStockStatuses()))
                ->distinct()
                ->count('customer_id'),
        ];
    }

    protected function applyUpcomingFilter($query, int $shopId): void
    {
        if (!in_array($this->upcomingFilter, ['ready', 'out_of_stock'], true)) {
            return;
        }

        $query->whereIn('customers.id', function ($sub) use ($shopId) {
            $sub->select('customer_id')
                ->from('upcoming_transactions')
                ->where('upcoming_transactions.shop_id', $shopId)
                ->where('upcoming_transactions.state', UpcomingTransactionStateEnum::READY->value);

            if ($this->upcomingFilter === 'out_of_stock') {
                $sub->join('products', 'products.id', '=', 'upcoming_transactions.product_id')
                    ->whereIn('products.status', $this->outOfStockStatuses());
            }
        });
    }

    /**
     * Above shop level a channel is a type rather than a record: every shop keeps its own traffic
     * source row for the same type, so the customers of a channel are gathered across all of them.
     *
     * Matched by existence rather than by joining, because a customer can be credited to the same
     * channel more than once - once per campaign that touched them - and a join would list them once
     * per credit. The shares are summed instead, which is how the dashboard counts them.
     */
    protected function applyChannelTypeFilter($query, TrafficSourcesTypeEnum $channelType): void
    {
        $attributions = fn () => DB::table('model_has_traffic_sources')
            ->join('traffic_sources', 'traffic_sources.id', '=', 'model_has_traffic_sources.traffic_source_id')
            ->whereColumn('model_has_traffic_sources.model_id', 'customers.id')
            ->where('model_has_traffic_sources.model_type', 'Customer')
            ->where('traffic_sources.type', $channelType->value);

        $query
            ->whereExists($attributions()->select(DB::raw(1)))
            ->addSelect(['attribution_share' => $attributions()->selectRaw('SUM(model_has_traffic_sources.share)')])
            ->addSelect(['attributed_revenue' => $this->attributedRevenuePerCustomer(
                (int) config('marketing.attribution_window_days', 90),
                null,
                $channelType->value
            )]);
    }

    protected function getStateOptions(Shop $shop): array
    {
        $labels = CustomerStateEnum::labels();
        $counts = CustomerStateEnum::count($shop);

        return array_map(fn ($value) => [
            'value' => $value,
            'label' => $labels[$value],
            'count' => $counts[$value] ?? 0,
        ], array_keys($labels));
    }

    protected function getStatusOptions(Shop $shop): array
    {
        $labels = CustomerStatusEnum::labels();
        $counts = CustomerStatusEnum::count($shop);

        return array_map(fn ($value) => [
            'value' => $value,
            'label' => $labels[$value],
            'count' => $counts[$value] ?? 0,
        ], array_keys($labels));
    }

    protected function getExportFields(): array
    {
        $definitions = CustomersExport::fieldDefinitions();

        return array_map(fn ($key) => [
            'key'   => $key,
            'label' => __($definitions[$key]['heading']),
        ], array_keys($definitions));
    }

    public function inOrganisation(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $organisation;
        $this->initialisation($organisation, $request)->withTab(CustomersTabsEnum::values());

        return $this->handle($this->parent);
    }

    public function inGroup(ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = group();
        $this->initialisationFromGroup(group(), $request)->withTab(CustomersTabsEnum::values());

        return $this->handle($this->parent);
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request);

        return $this->handle($shop);
    }

    public function globalSearchFilter(?Shop $shop): AllowedFilter
    {
        return AllowedFilter::callback('global', function ($query, $value) use ($shop) {
            $inShop     = fn ($ids) => $ids->when($shop, fn ($ids) => $ids->where('customers.shop_id', $shop->id));
            $normalized = $this->normalizeSearchableText($value);

            $searchTokens = array_values(array_filter(
                explode(' ', trim($normalized)),
                fn ($t) => strlen($t) >= 2
            ));
            $postalCode = str_replace(' ', '', trim($normalized));

            $matchingIds = null;

            if ($searchTokens) {
                $matchingIds = $inShop(DB::table('customers')->select('customers.id'));
                foreach ($searchTokens as $searchToken) {
                    $matchingIds->where('searchable_text', 'ILIKE', "% {$searchToken}%");
                }
            }

            if (strlen($postalCode) >= 2) {
                $byPostalCode = $inShop(DB::table('customers')->select('customers.id'))
                    ->whereIn('customers.address_id', fn ($addressQuery) => $addressQuery->select('addresses.id')
                        ->from('addresses')
                        ->whereRaw("regexp_replace(lower(addresses.postal_code), '[^a-z0-9]', '', 'g') LIKE ?", ["{$postalCode}%"]));
                $matchingIds = $matchingIds ? $matchingIds->union($byPostalCode) : $byPostalCode;
            }

            if ($matchingIds) {
                $query->whereIn('customers.id', $matchingIds);
            }
        });
    }

    public function handle(Group|Organisation|Shop|Product|TrafficSource|Offer $parent, $prefix = null, ?TrafficSourcesTypeEnum $channelType = null): LengthAwarePaginator
    {
        $globalSearch = $this->globalSearchFilter($parent instanceof Shop ? $parent : null);

        $tagFilter = AllowedFilter::callback('tag', function ($query, $value) {
            $query->whereHas('tags', function ($tagQuery) use ($value) {
                $tagQuery->where('tags.slug', $value);
            });
        });

        $countryFilter = AllowedFilter::callback('country', function ($query, $value) {
            $query->whereRaw("customers.location->>0 = ?", [$value]);
        });

        $languageFilter = AllowedFilter::callback('language', function ($query, $value) {
            $query->whereRaw(self::LANGUAGE_CODE_SQL.' = ?', [$value]);
        });

        $hasOrdersFilter = AllowedFilter::callback('has_orders', function ($query, $value) {
            if ($value) {
                $query->where('customer_stats.number_orders', '>', 0);
            } else {
                $query->where(function ($q) {
                    $q->where('customer_stats.number_orders', 0)
                        ->orWhereNull('customer_stats.number_orders');
                });
            }
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(Customer::class);

        if ($parent instanceof Shop) {
            $this->stateFilter = $this->getStateFilter();
            $this->statusFilter = $this->getStatusFilter();
            $this->upcomingFilter = $this->getUpcomingFilter();
            $this->dicStatusFilter = GetCustomersDicStatus::appliesTo($parent) && in_array(request()->input('dic'), GetCustomersDicStatus::STATUSES, true) ? request()->input('dic') : null;

            $recipe = request()->input('filters', []);

            if (is_array($recipe) && $this->recipeHasFilters($recipe)) {
                $this->customerFilters = $recipe;
                $this->largestMatchingOrderNetAmount = (new FilterByOrderValue())->largestMatchingOrderNetAmount($recipe);

                $recipeQuery = GetCustomersQueryByRecipe::run($parent->id, $recipe, false);

                $queryBuilder->whereIn('customers.id', $recipeQuery->select('customers.id'));
            } else {
                $this->customerFilters = $this->tagFilterAsRecipe($parent, $prefix);
            }
        }

        if ($parent instanceof Organisation || $parent instanceof Shop) {
            foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                $queryBuilder->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix
                );
            }
        }

        if ($parent instanceof Shop) {
            if (count($this->stateFilter) > 0) {
                $queryBuilder->whereIn('customers.state', $this->stateFilter);
            }

            if (count($this->statusFilter) > 0) {
                $queryBuilder->whereIn('customers.status', $this->statusFilter);
            }

            $this->applyUpcomingFilter($queryBuilder, $parent->id);

            if ($this->dicStatusFilter) {
                GetCustomersDicStatus::applyFilter($queryBuilder, $this->dicStatusFilter);
            }
        }

        if ($parent instanceof Product) {
            $queryBuilder->whereIn('customers.id', function ($query) use ($parent) {
                $query->select('customer_id')
                    ->from('transactions')
                    ->where('asset_id', $parent->asset_id)
                    ->whereNull('deleted_at')
                    ->distinct();
            });
        }

        if ($parent instanceof Offer) {
            $queryBuilder->whereIn('customers.id', function ($query) use ($parent) {
                $query->select('transactions.customer_id')
                    ->from('transactions')
                    ->join('transaction_has_offer_allowances', 'transactions.id', '=', 'transaction_has_offer_allowances.transaction_id')
                    ->where('transaction_has_offer_allowances.offer_id', $parent->id)
                    ->whereNull('transactions.deleted_at')
                    ->distinct();
            });
            $queryBuilder->where('customers.shop_id', $parent->shop_id);
        }

        $allowedSort = [
            'reference',
            'name',
            'number_current_customer_clients',
            'number_current_portfolios',
            'slug',
            'created_at',
            'number_invoices_type_invoice',
            'last_invoiced_at',
            'expected_date_of_next_order',
            'sales_all',
            'invoiced_org_net_amount',
            'invoiced_grp_net_amount',
            'number_customer_sales_channels',
        ];

        if ($this->largestMatchingOrderNetAmount) {
            $allowedSort[] = 'order_value_net_amount';
        }

        if (class_basename($parent) == 'Shop') {
            $queryBuilder->where('customers.shop_id', $parent->id);
        } elseif (class_basename($parent) == 'Group') {
            $queryBuilder
                ->where('customers.group_id', $parent->id)
                ->select([
                    'shops.name as shop_name',
                    'shops.slug as shop_slug',
                    'organisations.name as organisation_name',
                    'organisations.slug as organisation_slug',
                    'customers.organisation_id',
                    'customers.shop_id',
                ])
                ->leftJoin('organisations', 'organisations.id', 'customers.organisation_id');

            $allowedSort = array_merge(['organisation_name', 'shop_name'], $allowedSort);
        } elseif (class_basename($parent) == 'TrafficSource') {
            /* customers.traffic_source_id was dropped in July 2025 when attribution became
               many-to-many: a customer can be credited to several sources, each with a share. The
               link lives in model_has_traffic_sources now, and the share rides along so the listing
               can show how much of each customer this source actually earned. */
            $queryBuilder
                ->join('model_has_traffic_sources', function ($join) use ($parent) {
                    $join->on('model_has_traffic_sources.model_id', '=', 'customers.id')
                        ->where('model_has_traffic_sources.model_type', '=', 'Customer')
                        ->where('model_has_traffic_sources.traffic_source_id', '=', $parent->id);
                })
                ->addSelect('model_has_traffic_sources.share as attribution_share')
                ->addSelect(['attributed_revenue' => $this->attributedRevenuePerCustomer(
                    GetAttributionWindow::run($parent->shop),
                    $parent->id
                )]);
        } elseif (class_basename($parent) == 'Organisation') {
            $queryBuilder
                ->where('customers.organisation_id', $parent->id)
                ->select([
                    'shops.code as shop_code',
                    'shops.slug as shop_slug',
                ]);
        }

        if ($channelType) {
            $this->applyChannelTypeFilter($queryBuilder, $channelType);
        }

        if ($parent instanceof TrafficSource || $channelType) {
            $allowedSort[] = 'attribution_share';
            $allowedSort[] = 'attributed_revenue';
        }

        if ($parent instanceof TrafficSource) {
            $queryBuilder->withBetweenDates(['last_invoiced_at', 'registered_at']);
        } else {
            $queryBuilder->withBetweenDates(['registered_at']);
        }

        $queryBuilder->with('tags');

        if ($this->upcomingFilter !== null) {
            $queryBuilder->with(['upcomingTransactions' => function ($query) {
                $query->where('state', UpcomingTransactionStateEnum::READY->value)
                    ->with('product:id,code,name,status');
            }]);
        }

        if ($this->largestMatchingOrderNetAmount) {
            $queryBuilder->selectSub($this->largestMatchingOrderNetAmount, 'order_value_net_amount');
        }

        $customers = $queryBuilder
            ->defaultSort('-created_at')
            ->addSelect([
                'customers.location',
                'customers.reference',
                'customers.id',
                'customers.name',
                'customers.slug',
                'customers.created_at',
                'customers.is_vip',
                'customer_stats.number_current_portfolios',
                'customer_stats.number_current_customer_clients',
                'customer_stats.last_invoiced_at',
                'customer_stats.expected_date_of_next_order',
                'customer_stats.number_invoices_type_invoice',
                'customer_stats.sales_all',
                'customer_stats.sales_org_currency_all',
                'customer_stats.sales_grp_currency_all',
                'shops.currency_id',
                'number_customer_sales_channels',
                'currencies.code as currency_code',
                DB::raw(self::LANGUAGE_CODE_SQL.' as language_code'),
            ])
            ->leftJoin('customer_stats', 'customers.id', 'customer_stats.customer_id')
            ->leftJoin('shops', 'customers.shop_id', 'shops.id')
            ->leftJoin('currencies', 'shops.currency_id', 'currencies.id')
            ->allowedSorts($allowedSort)
            ->allowedFilters([$globalSearch, $tagFilter, $countryFilter, $languageFilter, $hasOrdersFilter])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();

        if ($parent instanceof Shop && $parent->type == ShopTypeEnum::DROPSHIPPING) {
            $this->attachChannels($parent, $customers);
        }

        $this->estimatedRecipients = $customers->total();

        return $customers;
    }

    /**
     * The customer's language: its root web user's, else the shop's.
     */
    public const string LANGUAGE_CODE_SQL = "coalesce((select languages.code from web_users join languages on languages.id = web_users.language_id where web_users.customer_id = customers.id and web_users.is_root and web_users.deleted_at is null order by web_users.id limit 1), (select languages.code from languages join shops as customer_shops on customer_shops.language_id = languages.id where customer_shops.id = customers.shop_id))";

    /**
     * Open channels of the customers on this page, per platform with their languages, in one query after pagination
     * (customer_sales_channels has no index on customer_id). A channel's language is its own only while the shop lets
     * customers choose channel languages.
     */
    /**
     * The shop's website languages, main first, plus the language in the address when it is another one
     * (a "Not offered" link from the website Languages tab), so the select shows what is filtered.
     *
     * @return array<string, string>
     */
    private function languageFilterOptions(Shop $shop): array
    {
        $codes = array_values(array_unique(array_filter(array_merge(
            [$shop->language->code],
            $shop->websiteLanguageCodes(),
            [is_string(request()->input('filter.language')) ? request()->input('filter.language') : null]
        ))));

        $names = Language::whereIn('code', $codes)->pluck('name', 'code');

        return collect($codes)->filter(fn ($code) => $names->has($code))->mapWithKeys(fn ($code) => [$code => $names[$code].' ('.$code.')'])->all();
    }

    private function attachChannels(Shop $shop, LengthAwarePaginator $customers): void
    {
        $ids = collect($customers->items())->pluck('id')->all();
        if (!$ids) {
            return;
        }

        $channelLanguage = $shop->customersChooseChannelLanguage() ? 'customer_sales_channels.language_id' : 'null';

        $rows = DB::table('customer_sales_channels')
            ->join('platforms', 'platforms.id', '=', 'customer_sales_channels.platform_id')
            ->join('languages', 'languages.id', '=', DB::raw("coalesce($channelLanguage, ".(int) $shop->language_id.')'))
            ->where('customer_sales_channels.shop_id', $shop->id)
            ->whereIn('customer_sales_channels.customer_id', $ids)
            ->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)
            ->whereNull('customer_sales_channels.deleted_at')
            ->groupBy('customer_sales_channels.customer_id', 'platforms.type', 'languages.code')
            ->selectRaw('customer_sales_channels.customer_id, platforms.type, languages.code, count(*) as channels')
            ->get()
            ->groupBy('customer_id');

        $languageNames = Language::whereIn('code', collect($customers->items())->pluck('language_code')->filter()->unique()->all())->pluck('name', 'code');

        collect($customers->items())->each(fn (Customer $customer) => $customer->setAttribute('language_name', $languageNames[$customer->language_code] ?? null)->setAttribute('language_is_shop', $customer->language_code === $shop->language->code)->setAttribute(
            'channel_platforms',
            ($rows[$customer->id] ?? collect())->groupBy('type')->map(fn ($group, $type) => [
                'type'      => $type,
                'label'     => PlatformTypeEnum::tryFrom($type)?->labels()[$type] ?? $type,
                'logo'      => $this->getPlatformLogo($type),
                'channels'  => (int) $group->sum('channels'),
                'languages' => $shop->customersChooseChannelLanguage() ? $group->pluck('code')->unique()->values()->all() : [],
            ])->sortByDesc('channels')->values()->all()
        ));
    }

    public function tableStructure(Group|Organisation|Shop|Product|TrafficSource|Offer $parent, ?array $modelOperations = null, $prefix = null, ?TrafficSourcesTypeEnum $channelType = null): Closure
    {
        return function (InertiaTable $table) use ($parent, $modelOperations, $prefix, $channelType) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix . 'Page');
            }

            if ($parent instanceof Organisation || $parent instanceof Shop) {
                foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                    $table->elementGroup(
                        key: $key,
                        label: $elementGroup['label'],
                        elements: $elementGroup['elements']
                    );
                }
            }

            /* created_at leads on the channel listings because that is the date the dashboard counts a
               registration on, so a period arriving from there filters the same rows it counted. */
            if ($parent instanceof TrafficSource) {
                $table->betweenDates(['created_at', 'last_invoiced_at', 'registered_at']);
            } elseif ($channelType) {
                $table->betweenDates(['created_at', 'registered_at']);
            } else {
                $table->betweenDates(['registered_at']);
            }

            $isDropshipping = false;

            if ($parent instanceof Shop && $parent->type == ShopTypeEnum::DROPSHIPPING) {
                $isDropshipping = true;
            }

            $table
                ->withModelOperations($modelOperations)
                ->withLabelRecord([__('customer'),__('customers')])
                ->withGlobalSearch()
                ->withEmptyState(
                    match (class_basename($parent)) {
                        'Shop' => [
                            'title'       => __("No customers found"),
                            'description' => ($parent->type == ShopTypeEnum::FULFILMENT || $parent->type == ShopTypeEnum::DROPSHIPPING)
                                ? __("You can add your customer 🤷🏽‍♂️") : null,
                            'count'       => $parent->crmStats->number_customers,
                            'action'      => ($parent->type == ShopTypeEnum::FULFILMENT || $parent->type == ShopTypeEnum::DROPSHIPPING)
                                ? [
                                    'type'    => 'button',
                                    'style'   => 'create',
                                    'tooltip' => __('New customer'),
                                    'label'   => __('Customer'),
                                    'route'   => [
                                        'name'       => 'grp.org.shops.show.crm.customers.create',
                                        'parameters' => [
                                            'organisation' => $parent->organisation->slug,
                                            'shop'         => $parent->slug
                                        ]
                                    ]
                                ]
                                : null
                        ],
                        default => null
                    }
                )
                ->column(key: 'reference', label: __('Ref'), canBeHidden: false, sortable: true, searchable: true);

            if ($parent instanceof Group) {
                $table->column(key: 'organisation_name', label: __('Organisation'), canBeHidden: false, sortable: true, searchable: true)
                    ->column(key: 'shop_name', label: __('Shop'), canBeHidden: false, sortable: true, searchable: true);
            } else {
                $table->column(key: 'location', label: __('Customer location'), canBeHidden: false, searchable: true);
            }

            $table->column(key: 'name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true, className: 'w-[18%] min-w-[160px]');

            if ($this->upcomingFilter !== null) {
                $table->column(
                    key: 'upcoming_products',
                    label: __('Upcoming Products'),
                    canBeHidden: false
                );
            }

            $table->column(key: 'created_at', label: __('Since'), canBeHidden: false, sortable: true, searchable: true, type: 'date');

            if ($isDropshipping) {
                $languageOptions = $this->languageFilterOptions($parent);
                if (count($languageOptions) > 1) {
                    $table->selectFilter('language', $languageOptions, __('Language'), noFilterOptionLabel: __('All languages'));
                }
                $table->column(key: 'language_code', label: __('Language'), tooltip: __("The customer's website language, or the shop's when the customer has no web user"), canBeHidden: true);
                $table->column(
                    key: 'number_current_customer_clients',
                    label: '',
                    icon: 'fal fa-users',
                    tooltip: __('Clients'),
                    canBeHidden: false,
                    sortable: true,
                    searchable: true
                )
                    ->column(
                        key: 'number_current_portfolios',
                        label: '',
                        icon: 'fal fa-chess-board',
                        tooltip: __('Portfolio'),
                        canBeHidden: false,
                        sortable: true,
                        searchable: true
                    )
                    ->column(
                        key: 'number_customer_sales_channels',
                        label: __('Channels'),
                        canBeHidden: false,
                        sortable: true,
                        searchable: true
                    );
            }

            $table
                ->column(key: 'last_invoiced_at', label: __('Last Invoice'), canBeHidden: false, sortable: true, searchable: true, type: 'date')
                ->column(key: 'expected_date_of_next_order', label: __('Next order'), tooltip: __('Estimated from the last invoice and the average time between orders'), canBeHidden: true, sortable: true, type: 'date')
                ->column(key: 'number_invoices_type_invoice', label: __('Invoices'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'sales_all', label: __('Sales'), tooltip: __('Net amount invoiced, refunds deducted. Orders not invoiced yet are not counted.'), canBeHidden: false, sortable: true, searchable: true, align: 'right', tooltipIcon: true);

            if ($this->largestMatchingOrderNetAmount) {
                $table->column(key: 'order_value_net_amount', label: __('Order Net'), tooltip: __('Net amount of the largest order within the By Order Value range, invoiced or not (baskets and cancelled orders excluded).'), canBeHidden: false, sortable: true, align: 'right', tooltipIcon: true);
            }

            /* A customer touched by several channels is only partly this source's, so show the share
               rather than implying the source earned the whole of the sales beside it. */
            if ($parent instanceof TrafficSource || $channelType) {
                /* Sales beside it is everything the customer has ever spent with us, most of it placed
                   long before this channel ever touched them. This column is the only figure that
                   answers what the channel earned, and it is the same rule the channel's own revenue
                   is counted by, so the rows now add up to the total on the channel page. */
                $table->column(key: 'attributed_revenue', label: __('Attributed Revenue'), canBeHidden: false, sortable: true, type: 'currency')
                    ->column(key: 'attribution_share', label: __('Attribution'), canBeHidden: true, sortable: true);
            }

            $table->column(
                key: 'tags',
                label: __('Tags'),
                canBeHidden: false,
                className: 'w-72 !px-3'
            );

            $table->defaultSort('-created_at');
        };
    }

    public function jsonResponse(LengthAwarePaginator $customers): AnonymousResourceCollection
    {
        return CustomersResource::collection($customers);
    }

    public function htmlResponse(LengthAwarePaginator $customers, ActionRequest $request): Response
    {
        $subNavigation = [];

        if ($this->parent instanceof Shop) {
            $subNavigation = $this->getSubNavigation($request);
        }

        $scope  = $this->parent;
        $action = [];

        $filterProps = [];

        if ($this->parent instanceof Shop) {
            $upcomingCounts = fn () => $this->upcomingCounts ??= $this->getUpcomingCounts($this->parent->id);
            $filterProps    = [
                'filtersStructure'    => fn () => GetCustomerFilterStructure::run($this->parent),
                'filters'             => $this->customerFilters,
                'estimatedRecipients' => $this->estimatedRecipients,
                'shop_id'             => $this->parent->id,
                'shop_slug'           => $this->parent->slug,
                'stateOptions'        => fn () => $this->getStateOptions($this->parent),
                'stateFilter'         => $this->stateFilter,
                'statusOptions'       => fn () => $this->getStatusOptions($this->parent),
                'statusFilter'        => $this->statusFilter,
                'upcomingReadyCount'  => fn () => $upcomingCounts()['ready'],
                'upcomingOutOfStockCount' => fn () => $upcomingCounts()['outOfStock'],
                'upcomingFilter'      => $this->upcomingFilter,
                'dicStatus'           => function () {
                    $dicStatus = GetCustomersDicStatus::run($this->parent);

                    return $dicStatus ? [...$dicStatus, 'active' => $this->dicStatusFilter] : null;
                },
                'exportFields'        => fn () => $this->getExportFields(),
            ];
        }

        if (!$scope instanceof Group && $this->canEdit && $this->parent->engine !== ShopEngineEnum::FAIRE) {
            $action[] = [
                'type'    => 'button',
                'style'   => 'create',
                'tooltip' => __('New Customer'),
                'label'   => __('New Customer'),
                'route'   => [
                    'name'       => 'grp.org.shops.show.crm.customers.create',
                    'parameters' => [
                        'organisation' => $scope->organisation->slug,
                        'shop'         => $scope->slug
                    ]
                ]
            ];
        }

        if ($this->parent instanceof Shop && $this->canEdit && filled(data_get($this->parent->settings, 'google_ads.refresh_token'))) {
            $action[] = [
                'type'        => 'button',
                'style'       => 'tertiary',
                'icon'        => ['fab', 'fa-google'],
                'tooltip'     => __('Sync subscribed customers to Google Ads'),
                'label'       => __('Sync to Google Ads'),
                'fullLoading' => true,
                'route'       => [
                    'method'     => 'post',
                    'name'       => 'grp.org.shops.show.crm.customers.sync_to_google_ads',
                    'parameters' => [
                        'organisation' => $this->parent->organisation->slug,
                        'shop'         => $this->parent->slug
                    ]
                ]
            ];
        }

        return Inertia::render(
            'Org/Shop/CRM/Customers',
            [
                'breadcrumbs' => fn () => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'       => __('Customers').' @'.strtolower($this->parent->code) ?? $this->parent->name,
                'pageHead'    => fn () => array_filter([
                    'title'         => $this->parent->code ?? $this->parent->name,
                    'model'         => __('Customers'),
                    'icon'          => [
                        'icon'  => ['fal', 'fa-user'],
                        'title' => __('Customers')
                    ],
                    'actions'       => $action,
                    'subNavigation' => $subNavigation,
                ]),
                'bankPaymentsNotice' => fn () => $this->parent instanceof Shop ? IndexBankIncoming::shopNotice($this->parent, $request->user()) : null,
                'customerFlow'       => $this->parent instanceof Shop ? Inertia::defer(fn () => GetCustomerFlow::make()->forShop($this->parent)) : null,
                // 'data' => CustomersResource::collection($customers),
                'download_route' => [
                    'xlsx' => [
                        'name'       => 'grp.org.shops.show.crm.customers.export',
                        'parameters' => [
                            'organisation' => $this->organisation->slug,
                            'shop'         => $this->shop->slug,
                            'type'         => 'xlsx'
                        ]
                    ],
                    'csv'  => [
                        'name'       => 'grp.org.shops.show.crm.customers.export',
                        'parameters' => [
                            'organisation' => $this->organisation->slug,
                            'shop'         => $this->shop->slug,
                            'type'         => 'csv'
                        ]
                    ]
                ],
                'customers' => CustomersResource::collection($customers),
                ...$filterProps,
            ]
        )->table($this->tableStructure(parent: $this->parent));
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        $headCrumb = function (array $routeParameters = []) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Customers'),
                        'icon'  => 'fal fa-bars'
                    ],
                ],
            ];
        };

        return match ($routeName) {
            'grp.org.shops.show.crm.customers.index' => array_merge(
                ShowShop::make()->getBreadcrumbs($routeParameters),
                $headCrumb([
                    'name'       => 'grp.org.shops.show.crm.customers.index',
                    'parameters' => $routeParameters
                ])
            ),

            'grp.overview.crm.customers.index' => array_merge(
                ShowGroupOverviewHub::make()->getBreadcrumbs(),
                $headCrumb([
                    'name'       => 'grp.overview.crm.customers.index',
                    'parameters' => $routeParameters
                ])
            ),

            default => []
        };
    }
}
