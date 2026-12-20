<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 27 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\UI;

use App\Actions\Catalogue\Shop\UI\GetShopLanguageReach;
use App\Actions\CRM\Customer\UI\GetCustomerFlow;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\OrgAction;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\UI\Group\DropshippingCommandCentreTabsEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Currency;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use App\InertiaTable\InertiaTable;
use Closure;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowDropshippingCommandCentre extends OrgAction
{
    private const array CACHE_FRESH_AND_STALE_SECONDS = [600, 1800];

    /**
     * Open dropshipping shops of the group the user can see.
     *
     * @return Collection<int, Shop>
     */
    public static function visibleShops(Group $group, User $user): Collection
    {
        return Shop::where('group_id', $group->id)
            ->where('type', ShopTypeEnum::DROPSHIPPING)
            ->where('state', ShopStateEnum::OPEN)
            ->with(['organisation.country', 'currency', 'dropshippingStats'])
            ->orderBy('id')
            ->get()
            ->filter(fn (Shop $shop) => $user->canSeeShop($shop))
            ->values();
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::visibleShops($this->group, $request->user())->isNotEmpty();
    }

    public function asController(ActionRequest $request): Collection
    {
        $this->initialisationFromGroup(app('group'), $request)->withTab(DropshippingCommandCentreTabsEnum::values());

        return self::visibleShops($this->group, $request->user());
    }

    /**
     * The rows of one tab: a row per shop (per shop and platform, language or currency where the tab splits it), then a total row.
     *
     * @param  Collection<int, Shop>  $shops
     * @return list<array<string, mixed>>
     */
    public function handle(Group $group, Collection $shops, DropshippingCommandCentreTabsEnum $tab, ?Carbon $today = null): array
    {
        $today = ($today ?? now('UTC'))->copy()->startOfDay();

        $rows = match ($tab) {
            DropshippingCommandCentreTabsEnum::OVERVIEW   => $this->overviewRows($group, $shops, $today),
            DropshippingCommandCentreTabsEnum::CUSTOMERS  => $this->customerRows($shops, $today),
            DropshippingCommandCentreTabsEnum::CHANNELS   => $this->channelRows($shops),
            DropshippingCommandCentreTabsEnum::LANGUAGES  => $this->languageRows($shops),
            DropshippingCommandCentreTabsEnum::CURRENCIES => $this->currencyRows($shops),
            DropshippingCommandCentreTabsEnum::SALES      => $this->salesRows($group, $shops, $today),
        };

        return $rows ? [...$rows, $this->totalRow($rows)] : [];
    }

    /**
     * @param  Collection<int, Shop>  $shops
     */
    private function overviewRows(Group $group, Collection $shops, Carbon $today): array
    {
        $customers = collect($this->customerRows($shops, $today))->keyBy('shop_id');
        $sales     = collect($this->salesRows($group, $shops, $today))->keyBy('shop_id');
        $stores    = collect($this->channelRows($shops))->groupBy('shop_id');

        return $shops->map(fn (Shop $shop) => [
            ...$this->shopColumns($shop, 'grp.org.shops.show.dashboard.show'),
            'sales_30d'        => $sales[$shop->id]['sales_30d'],
            'orders_30d'       => $sales[$shop->id]['orders_30d'],
            'active_customers' => $customers[$shop->id]['active'],
            'stores'           => (int) $stores->get($shop->id)?->sum('stores'),
            'not_working'      => (int) $stores->get($shop->id)?->sum('not_working'),
            'portfolios'       => (int) ($shop->dropshippingStats?->number_current_portfolios ?? 0),
        ])->all();
    }

    /**
     * @param  Collection<int, Shop>  $shops
     */
    private function customerRows(Collection $shops, Carbon $today): array
    {
        $flows = GetCustomerFlow::make()->handle($shops->pluck('id')->all(), $today);

        return $shops->map(fn (Shop $shop) => [
            ...$this->shopColumns($shop, 'grp.org.shops.show.crm.customers.index'),
            ...$flows[$shop->id],
        ])->all();
    }

    /**
     * Open stores per shop and platform, the ones whose connection stopped working, and the different products in them.
     *
     * @param  Collection<int, Shop>  $shops
     */
    private function channelRows(Collection $shops): array
    {
        $stores = DB::table('customer_sales_channels')
            ->join('platforms', 'platforms.id', '=', 'customer_sales_channels.platform_id')
            ->whereIn('customer_sales_channels.shop_id', $shops->pluck('id'))
            ->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)
            ->whereNull('customer_sales_channels.deleted_at')
            ->groupBy('customer_sales_channels.shop_id', 'platforms.id')
            ->selectRaw('customer_sales_channels.shop_id, platforms.id as platform_id, count(*) as stores, count(*) filter (where not customer_sales_channels.platform_status and platforms.type != ?) as not_working', [PlatformTypeEnum::MANUAL->value])
            ->get()
            ->keyBy(fn ($row) => $row->shop_id.'-'.$row->platform_id);

        $products = DB::table('shop_platform_stats')
            ->whereIn('shop_id', $shops->pluck('id'))
            ->get(['shop_id', 'platform_id', 'number_products'])
            ->keyBy(fn ($row) => $row->shop_id.'-'.$row->platform_id);

        $platforms = DB::table('platforms')->orderBy('id')->get(['id', 'slug', 'name', 'type']);

        return $shops->flatMap(fn (Shop $shop) => $platforms
            ->filter(fn ($platform) => isset($stores[$shop->id.'-'.$platform->id]) || ($products[$shop->id.'-'.$platform->id]->number_products ?? 0) > 0)
            ->map(fn ($platform) => [
                ...$this->shopColumns($shop, 'grp.org.shops.show.crm.platforms.show', ['platform' => $platform->slug]),
                'platform'    => $platform->name,
                'stores'      => (int) ($stores[$shop->id.'-'.$platform->id]->stores ?? 0),
                'not_working' => $platform->type === PlatformTypeEnum::MANUAL->value ? null : (int) ($stores[$shop->id.'-'.$platform->id]->not_working ?? 0),
                'products'    => (int) ($products[$shop->id.'-'.$platform->id]->number_products ?? 0),
            ]))->values()->all();
    }

    /**
     * Customers using each language of a shop, whether the shop offers it live or in preview, its stores and how much of the catalogue has its names translated.
     *
     * @param  Collection<int, Shop>  $shops
     */
    private function languageRows(Collection $shops): array
    {
        return $shops->flatMap(function (Shop $shop) {
            $reach  = GetShopLanguageReach::run($shop);
            $stores = collect($reach['channels']['by_language'])->keyBy('code');

            return collect($reach['languages'])->map(fn (array $language) => [
                ...$this->shopColumns($shop, $language['customers_route']['name'], ['filter[language]' => $language['code']]),
                'language'   => $language['language'],
                'status'     => match (true) {
                    !$language['is_offered'] => null,
                    $language['is_preview']  => 'preview',
                    default                  => 'live',
                },
                'customers'  => (int) $language['customers'],
                'stores'     => (int) ($stores[$language['code']]['channels'] ?? 0),
                'translated' => $language['readiness']['products'] > 0 ? (int) floor(100 * $language['readiness']['names'] / $language['readiness']['products']) : null,
            ]);
        })->sortByDesc('customers')->values()->all();
    }

    /**
     * Display currencies each shop offers and how many customers picked each one.
     *
     * @param  Collection<int, Shop>  $shops
     */
    private function currencyRows(Collection $shops): array
    {
        $picks = DB::table('web_users')
            ->whereIn('shop_id', $shops->pluck('id'))
            ->whereNull('deleted_at')
            ->whereNotNull(DB::raw("settings->>'display_currency'"))
            ->groupBy('shop_id', DB::raw("settings->>'display_currency'"))
            ->selectRaw("shop_id, settings->>'display_currency' as code, count(*) as number")
            ->get()
            ->keyBy(fn ($row) => $row->shop_id.'-'.$row->code);

        return $shops->flatMap(fn (Shop $shop) => collect($shop->displayCurrencyCodes())
            ->merge($picks->where('shop_id', $shop->id)->pluck('code'))
            ->unique()
            ->sort()
            ->map(fn (string $code) => [
                ...$this->shopColumns($shop, 'grp.org.shops.show.settings.edit'),
                'currency'  => $code,
                'customers' => (int) ($picks[$shop->id.'-'.$code]->number ?? 0),
            ]))->values()->all();
    }

    /**
     * @param  Collection<int, Shop>  $shops
     */
    private function salesRows(Group $group, Collection $shops, Carbon $today): array
    {
        $from30 = $today->copy()->subDays(29)->toDateString();
        $totals = DB::table('shop_time_series_records')
            ->join('shop_time_series', 'shop_time_series.id', '=', 'shop_time_series_records.shop_time_series_id')
            ->whereIn('shop_time_series.shop_id', $shops->pluck('id'))
            ->where('shop_time_series.frequency', TimeSeriesFrequencyEnum::DAILY->value)
            ->where('shop_time_series_records.frequency', TimeSeriesFrequencyEnum::DAILY->singleLetter())
            ->whereBetween('shop_time_series_records.period', [$today->copy()->subDays(364)->toDateString(), $today->toDateString()])
            ->groupBy('shop_time_series.shop_id')
            ->selectRaw('shop_time_series.shop_id,
                coalesce(sum(orders) filter (where period >= ?), 0) as orders_30d,
                coalesce(sum(orders), 0) as orders_12m,
                coalesce(sum(invoices) filter (where period >= ?), 0) as invoices_30d,
                coalesce(sum(invoices), 0) as invoices_12m,
                coalesce(sum(sales_external) filter (where period >= ?), 0) as sales_30d,
                coalesce(sum(sales_external), 0) as sales_12m,
                coalesce(sum(sales_grp_currency_external) filter (where period >= ?), 0) as sales_grp_30d,
                coalesce(sum(sales_grp_currency_external), 0) as sales_grp_12m', [$from30, $from30, $from30, $from30])
            ->get()
            ->keyBy('shop_id');

        $grpCode  = $group->currency->code;
        $grpToEur = GetCurrencyExchange::make()->cachedOrStored($group->currency, Currency::where('code', 'EUR')->firstOrFail());

        $amounts = function (Shop $shop, string $period) use ($totals, $grpCode, $grpToEur): array {
            $amount = (float) ($totals[$shop->id]->{'sales_'.$period} ?? 0);
            $grp    = (float) ($totals[$shop->id]->{'sales_grp_'.$period} ?? 0);

            return [
                $grpCode => round($grp, 2),
                'EUR'    => $shop->currency->code === 'EUR' ? round($amount, 2) : ($grpToEur ? round($grp * $grpToEur, 2) : null),
            ];
        };

        return $shops->map(fn (Shop $shop) => [
            ...$this->shopColumns($shop, 'grp.org.shops.show.ordering.invoices.index'),
            'sales_30d'    => $amounts($shop, '30d'),
            'sales_12m'    => $amounts($shop, '12m'),
            'orders_30d'   => (int) ($totals[$shop->id]->orders_30d ?? 0),
            'orders_12m'   => (int) ($totals[$shop->id]->orders_12m ?? 0),
            'invoices_30d' => (int) ($totals[$shop->id]->invoices_30d ?? 0),
            'invoices_12m' => (int) ($totals[$shop->id]->invoices_12m ?? 0),
        ])->all();
    }

    /**
     * Sums every figure of the rows; money is summed per currency and left empty when a shop has no amount in it.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function totalRow(array $rows): array
    {
        $total = ['is_total' => true];
        foreach (array_keys($rows[0]) as $key) {
            if (in_array($key, ['shop_id', 'shop_code', 'shop_name', 'route', 'translated', 'products'], true)) {
                continue;
            }
            $values = array_column($rows, $key);
            if (is_array($values[0])) {
                foreach (array_keys($values[0]) as $code) {
                    $amounts             = array_column($values, $code);
                    $total[$key][$code] = in_array(null, $amounts, true) ? null : round(array_sum($amounts), 2);
                }
            } elseif (array_filter($values, 'is_int')) {
                $total[$key] = array_sum($values);
            }
        }

        return $total;
    }

    private function shopColumns(Shop $shop, string $routeName, array $extra = []): array
    {
        return [
            'shop_id'   => $shop->id,
            'shop_code' => $shop->code,
            'shop_name' => $shop->name,
            'route'     => [
                'name'       => $routeName,
                'parameters' => [
                    'organisation' => $shop->organisation->slug,
                    'shop'         => $shop->slug,
                    ...$extra,
                ],
            ],
        ];
    }

    /**
     * @param  Collection<int, Shop>  $shops
     */
    private function rows(Collection $shops, DropshippingCommandCentreTabsEnum $tab): array
    {
        $cacheKey = 'dropshipping-command-centre:v9:'.$tab->value.':'.app()->getLocale().':'.$this->group->id.':'.$shops->pluck('id')->implode('-');

        return Cache::flexible($cacheKey, self::CACHE_FRESH_AND_STALE_SECONDS, fn () => $this->handle($this->group, $shops, $tab));
    }

    public function htmlResponse(Collection $shops, ActionRequest $request): Response
    {
        $props = [
            'breadcrumbs' => array_merge(
                ShowGroupDashboard::make()->getBreadcrumbs(),
                [['type' => 'simple', 'simple' => ['route' => ['name' => 'grp.dropshipping.dashboard'], 'label' => __('Dropshipping'), 'icon' => 'fal fa-parachute-box']]]
            ),
            'title'       => __('Dropshipping'),
            'pageHead'    => [
                'title' => __('Dropshipping'),
                'icon'  => ['fal', 'fa-parachute-box'],
            ],
            'tabs'        => [
                'current'    => $this->tab,
                'navigation' => DropshippingCommandCentreTabsEnum::navigation(),
            ],
            'currency_codes' => array_values(array_unique([$this->group->currency->code, 'EUR'])),
        ];

        foreach (DropshippingCommandCentreTabsEnum::cases() as $tab) {
            $rows                = fn () => JsonResource::collection(new LengthAwarePaginator($tabRows = $this->rows($shops, $tab), max(0, count($tabRows) - 1), max(1, count($tabRows))));
            $props[$tab->value] = match (true) {
                $this->tab === $tab->value                                   => Inertia::defer($rows),
                $this->tab === DropshippingCommandCentreTabsEnum::OVERVIEW->value => Inertia::defer($rows, $tab === DropshippingCommandCentreTabsEnum::LANGUAGES ? 'languages' : 'summaries'),
                default                                                      => Inertia::optional($rows),
            };
        }

        $response = Inertia::render('Dropshipping/DropshippingCommandCentre', $props);
        foreach (DropshippingCommandCentreTabsEnum::cases() as $tab) {
            if ($tab === DropshippingCommandCentreTabsEnum::OVERVIEW) {
                continue;
            }
            $response->table($this->tableStructure($tab));
        }

        return $response;
    }

    public function tableStructure(DropshippingCommandCentreTabsEnum $tab): Closure
    {
        return function (InertiaTable $table) use ($tab) {
            $table->name($tab->value)->pageName($tab->value.'Page')->column(key: 'shop_code', label: __('Shop'), canBeHidden: false);

            $columns = match ($tab) {
                DropshippingCommandCentreTabsEnum::OVERVIEW,
                DropshippingCommandCentreTabsEnum::CUSTOMERS  => ['customers' => __('Customers'), 'active' => __('Active'), 'new' => __('New'), 'new_ordered' => __('New who ordered')],
                DropshippingCommandCentreTabsEnum::CHANNELS   => ['platform' => __('Platform'), 'stores' => __('Open stores'), 'not_working' => __('Not working'), 'products' => __('Products')],
                DropshippingCommandCentreTabsEnum::LANGUAGES  => ['language' => __('Language'), 'status' => __('Status'), 'customers' => __('Customers'), 'stores' => __('Open stores'), 'translated' => __('Names translated')],
                DropshippingCommandCentreTabsEnum::CURRENCIES => ['currency' => __('Currency'), 'customers' => __('Customers who picked it')],
                DropshippingCommandCentreTabsEnum::SALES      => [
                    'sales_30d'    => __('Sales, last 30 days'),
                    'sales_12m'    => __('Sales, last 12 months'),
                    'orders_30d'   => __('Orders, last 30 days'),
                    'orders_12m'   => __('Orders, last 12 months'),
                    'invoices_30d' => __('Invoices, last 30 days'),
                    'invoices_12m' => __('Invoices, last 12 months'),
                ],
            };

            foreach ($columns as $key => $label) {
                $table->column(key: $key, label: $label, canBeHidden: false, align: in_array($key, ['platform', 'language', 'status', 'currency'], true) ? 'left' : 'right');
            }
        };
    }
}
