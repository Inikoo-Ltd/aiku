<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:12 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UI;

use App\Actions\Ordering\Order\UpdateOrderProductionReview;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\CRM\Customer\UI\ShowCustomer;
use App\Actions\CRM\Customer\UI\ShowCustomerClient;
use App\Actions\CRM\Customer\UI\WithCustomerSubNavigation;
use App\Actions\Ordering\Order\WithOrdersSubNavigation;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingAuthorisation;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\PreOrder\PreOrderStateEnum;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Enums\UI\Ordering\OrdersBacklogTabsEnum;
use App\Enums\UI\Ordering\OrdersTabsEnum;
use App\Http\Resources\Ordering\OrdersResource;
use App\InertiaTable\InertiaTable;
use App\Models\Billables\Leaflet;
use App\Models\Billables\Packaging;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Discounts\Offer;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use App\Actions\Helpers\SalesChannel\GetSalesChannelOptions;

class IndexOrders extends OrgAction
{
    use WithOrderingAuthorisation;
    use WithCustomerSubNavigation;
    use WithOrdersSubNavigation;

    private Group|Organisation|Shop|Customer|CustomerClient|Offer|Packaging|Leaflet $parent;
    private CustomerSalesChannel $customerSalesChannel;

    private ?string $bucket = null;

    public const int BACKLOG_STUCK_AFTER_WORKING_DAYS = 2;

    protected const array BACKLOG_STAGE_BUCKETS = ['submitted_unpaid', 'submitted_paid', 'in_warehouse', 'handling', 'handling_blocked', 'picked', 'packing', 'packed', 'finalised'];

    public const array BACKLOG_ATTENTION = ['stuck', 'waiting_stock', 'waiting_cs', 'other_warehouse'];

    protected const string STAGE_SINCE_SQL = "coalesce(case orders.state when 'submitted' then orders.submitted_at when 'in_warehouse' then orders.in_warehouse_at when 'handling' then orders.handling_at when 'handling_blocked' then orders.handling_blocked_at when 'picked' then orders.picked_at when 'packing' then orders.packing_at when 'packed' then orders.packed_at when 'finalised' then orders.finalised_at end, orders.in_warehouse_at, orders.submitted_at)";

    protected const string WAITING_LINES_SQL = "exists (select 1 from delivery_note_order join delivery_notes on delivery_notes.id = delivery_note_order.delivery_note_id join delivery_note_items on delivery_note_items.delivery_note_id = delivery_notes.id where delivery_note_order.order_id = orders.id and delivery_notes.deleted_at is null and delivery_notes.state not in ('cancelled', 'dispatched') and delivery_note_items.%s)";

    public static function stuckCutoff(): Carbon
    {
        return Carbon::now()->subWeekdays(self::BACKLOG_STUCK_AFTER_WORKING_DAYS);
    }

    public function showsStage(?string $bucket): bool
    {
        return in_array($bucket, self::BACKLOG_STAGE_BUCKETS);
    }

    protected function attentionSql(string $element): string
    {
        return match ($element) {
            'waiting_stock' => sprintf(self::WAITING_LINES_SQL, 'has_waiting_warehouse'),
            'waiting_cs'      => sprintf(self::WAITING_LINES_SQL, 'has_waiting_crm'),
            'other_warehouse' => "orders.state = 'submitted' and orders.data->'".SendOrderToWarehouse::OTHER_WAREHOUSE_HOLD."' is not null",
            default           => self::STAGE_SINCE_SQL." < '".self::stuckCutoff()->toDateTimeString()."'",
        };
    }

    protected function attentionEngine($query, array $elements): void
    {
        $query->where(function ($query) use ($elements) {
            foreach ($elements as $element) {
                $query->orWhereRaw($this->attentionSql($element));
            }
        });
    }

    /**
     * How many orders of the bucket sit too long in their stage, hold lines the picker could not pick, or are held for another company's warehouse (INI-485).
     *
     * @param array{scope?: ?string, channel?: ?string, production_review?: ?string} $current
     * @return array{stuck: int, waiting_stock: int, waiting_cs: int, other_warehouse: int, total: int, oldest_since: ?string}
     */
    public function backlogAttentionCounts(Group|Organisation|Shop $parent, string $bucket, array $current = []): array
    {
        $this->bucket = $bucket;
        $query        = $this->baseQuery($parent);
        $this->applyBucket($query, $parent, null);

        if (!empty($current['scope'])) {
            $query->where('orders.is_export', $current['scope'] === 'export');
        }
        if (!empty($current['channel'])) {
            $this->channelEngine($query, [$current['channel']]);
        }
        if (!empty($current['production_review'])) {
            $this->productionReviewEngine($query, [$current['production_review']]);
        }
        if (!empty($current['payment'])) {
            $this->paymentEngine($query, [$current['payment']]);
        }

        $row = $query->toBase()
            ->selectRaw(
                'count(*) filter (where '.$this->attentionSql('stuck').') as stuck, '
                .'count(*) filter (where '.$this->attentionSql('waiting_stock').') as waiting_stock, '
                .'count(*) filter (where '.$this->attentionSql('waiting_cs').') as waiting_cs, '
                .'count(*) filter (where '.$this->attentionSql('other_warehouse').') as other_warehouse, '
                .'count(*) as total, min('.self::STAGE_SINCE_SQL.') as oldest_since'
            )
            ->first();

        return [
            'stuck'         => (int) $row->stuck,
            'waiting_stock' => (int) $row->waiting_stock,
            'waiting_cs'      => (int) $row->waiting_cs,
            'other_warehouse' => (int) $row->other_warehouse,
            'total'           => (int) $row->total,
            'oldest_since'    => $row->oldest_since ? Carbon::parse($row->oldest_since)->toIso8601String() : null,
        ];
    }

    /**
     * The orders nobody is moving: per stage how many are stuck or hold unpickable lines, and the ones waiting longest.
     * Unpaid orders wait on the customer, not on us, so they stay out, except a cash on delivery order held for another warehouse.
     *
     * @return array{stuck_after_working_days: int, stages: array<int, array<string, mixed>>, oldest: array<int, array<string, mixed>>}
     */
    public function backlogAttention(Group|Organisation|Shop $parent): array
    {
        $this->bucket = null;
        $stageSql     = "case when orders.state = 'submitted' then case when coalesce(".self::PAID_ORDER_SQL.", false) then 'submitted_paid' else 'submitted_unpaid' end else orders.state end";
        $rows         = $this->baseQuery($parent)->toBase()
            ->whereIn('orders.state', array_unique(array_map(fn ($bucket) => str_starts_with($bucket, 'submitted') ? OrderStateEnum::SUBMITTED->value : $bucket, self::BACKLOG_STAGE_BUCKETS)))
            ->selectRaw(
                $stageSql.' as stage, '
                .'count(*) filter (where '.$this->attentionSql('stuck').') as stuck, '
                .'count(*) filter (where '.$this->attentionSql('waiting_stock').') as waiting_stock, '
                .'count(*) filter (where '.$this->attentionSql('waiting_cs').') as waiting_cs, '
                .'count(*) filter (where '.$this->attentionSql('other_warehouse').') as other_warehouse, '
                .'count(*) as total, min('.self::STAGE_SINCE_SQL.') as oldest_since'
            )
            ->groupByRaw($stageSql)
            ->get()
            ->keyBy('stage');

        $stages = [];
        foreach (array_diff(self::BACKLOG_STAGE_BUCKETS, ['submitted_unpaid']) as $bucket) {
            $row      = $rows->get($bucket);
            $stages[] = [
                'tab'             => $bucket,
                'stuck'           => (int) ($row->stuck ?? 0),
                'waiting_stock'   => (int) ($row->waiting_stock ?? 0),
                'waiting_cs'      => (int) ($row->waiting_cs ?? 0),
                'other_warehouse' => (int) ($row->other_warehouse ?? 0),
                'total'           => (int) ($row->total ?? 0),
                'oldest_since'    => isset($row->oldest_since) ? Carbon::parse($row->oldest_since)->toIso8601String() : null,
            ];
        }
        $stages[] = ['tab' => 'submitted_unpaid', 'stuck' => 0, 'waiting_stock' => 0, 'waiting_cs' => 0, 'other_warehouse' => (int) ($rows->get('submitted_unpaid')->other_warehouse ?? 0), 'total' => 0, 'oldest_since' => null];

        $oldest       = $this->baseQuery($parent)->toBase()
            ->where(function ($query) {
                $query->whereIn('orders.state', array_diff(self::BACKLOG_STAGE_BUCKETS, ['submitted_unpaid', 'submitted_paid']))
                    ->orWhere(fn ($query) => $query->where('orders.state', OrderStateEnum::SUBMITTED->value)->whereIn('orders.pay_status', Order::PAY_SETTLED_STATUSES));
            })
            ->whereNull('orders.deleted_at')
            ->whereRaw($this->attentionSql('stuck'))
            ->selectRaw('orders.reference, orders.slug, orders.state, customers.name as customer_name, shops.slug as shop_slug, organisations.slug as organisation_slug, '.self::STAGE_SINCE_SQL.' as stage_since')
            ->orderBy('stage_since')
            ->limit(5)
            ->get()
            ->map(fn ($order) => [
                'reference'         => $order->reference,
                'slug'              => $order->slug,
                'tab'               => $order->state === OrderStateEnum::SUBMITTED->value ? 'submitted_paid' : $order->state,
                'customer_name'     => $order->customer_name,
                'shop_slug'         => $order->shop_slug,
                'organisation_slug' => $order->organisation_slug,
                'stage_since'       => Carbon::parse($order->stage_since)->toIso8601String(),
            ])
            ->all();

        return [
            'stuck_after_working_days' => self::BACKLOG_STUCK_AFTER_WORKING_DAYS,
            'stages'                   => $stages,
            'oldest'                   => $oldest,
        ];
    }

    protected function getElementGroups(Group|Organisation|Shop|Customer|CustomerClient $parent): array
    {
        return [
            'state' => [
                'label'    => __('State'),
                'elements' => array_merge_recursive(
                    OrderStateEnum::labels(),
                    OrderStateEnum::count($parent)
                ),

                'engine' => function ($query, $elements) {
                    $query->whereIn('orders.state', $elements);
                }
            ],

            'channel' => [
                'label'    => __('Channel'),
                'elements' => [
                    'direct'  => [__('Direct'), null],
                    'partner' => [__('Partner'), null],
                ],

                'engine' => $this->channelEngine(...)
            ],

        ] + ($this->receivesChannelOrders($parent) ? [
            'delivery' => [
                'label'    => __('Delivery'),
                'elements' => [
                    'deliverable'    => [__('Deliverable'), null],
                    'banned_country' => [__('Banned country'), null],
                ],

                'engine' => $this->bannedDeliveryEngine(...)
            ],
        ] : []) + ($this->usesProductionReview($parent) ? [
            'production_review' => [
                'label'    => __('Production review'),
                'elements' => [
                    'reviewed'   => [__('Production reviewed'), null],
                    'unreviewed' => [__('Unreviewed'), null],
                ],

                'engine' => $this->productionReviewEngine(...)
            ],
        ] : []);
    }

    public function usesProductionReview($parent): bool
    {
        return match (true) {
            $parent instanceof Shop, $parent instanceof Customer, $parent instanceof CustomerClient => UpdateOrderProductionReview::isUsedBy($parent->organisation),
            $parent instanceof Organisation => UpdateOrderProductionReview::isUsedBy($parent),
            default => false,
        };
    }

    protected function productionReviewEngine($query, array $elements): void
    {
        if (in_array('reviewed', $elements)) {
            $query->whereNotNull('orders.production_reviewed_at');
        } else {
            $query->whereNull('orders.production_reviewed_at');
        }
    }

    /**
     * Offers keep no per-state order stats, so the state split is counted live from the orders that used the offer.
     */
    protected function getOfferElementGroups(Offer $offer): array
    {
        $countsByState = $this->baseQuery($offer)->toBase()
            ->selectRaw('orders.state, count(*) as count')
            ->groupBy('orders.state')
            ->pluck('count', 'state')
            ->all();

        $stateCounts = [];
        foreach (OrderStateEnum::cases() as $state) {
            $stateCounts[$state->value] = (int) ($countsByState[$state->value] ?? 0);
        }

        return [
            'state' => [
                'label'    => __('State'),
                'elements' => array_merge_recursive(OrderStateEnum::labels(), $stateCounts),
                'engine'   => function ($query, $elements) {
                    $query->whereIn('orders.state', $elements);
                }
            ],
        ];
    }

    /**
     * A partner order comes from a sister organisation's customer account, whatever channel it was placed through,
     * or through the intercompany channel used when a partner purchase order is sent to the seller.
     */
    protected const string PARTNER_ORDER_SQL = "(customers.as_organisation_id is not null or coalesce(sales_channels.code, '') = 'intercompany')";

    protected const string PAID_ORDER_SQL = "orders.pay_status in ('paid', 'no_need')";

    protected function paymentEngine($query, array $elements): void
    {
        $query->whereRaw((in_array('paid', $elements) ? '' : 'not ').'coalesce('.self::PAID_ORDER_SQL.', false)');
    }

    /**
     * Channel orders to a country the shop does not deliver to: held unpaid, or declined in Shopify
     * as a cancelled order (HELP-4392). No count beside the element: data has no index, and these are
     * a handful a month among hundreds of thousands of orders.
     */
    protected function bannedDeliveryEngine($query, array $elements): void
    {
        if (in_array('banned_country', $elements)) {
            $query->whereNotNull('orders.data->banned_delivery');
        } else {
            $query->whereNull('orders.data->banned_delivery');
        }
    }

    protected function receivesChannelOrders(Group|Organisation|Shop|Customer|CustomerClient $parent): bool
    {
        return match (true) {
            $parent instanceof Shop     => $parent->type === ShopTypeEnum::DROPSHIPPING,
            $parent instanceof Customer => (bool) $parent->is_dropshipping,
            default                     => true,
        };
    }

    protected function channelEngine($query, array $elements): void
    {
        if (in_array('partner', $elements)) {
            $query->whereRaw(self::PARTNER_ORDER_SQL);
        } else {
            $query->whereRaw('not '.self::PARTNER_ORDER_SQL);
        }
    }

    public function handle(Group|Organisation|Shop|Customer|CustomerClient|Offer|Packaging|Leaflet $parent, $prefix = null, $bucket = null): LengthAwarePaginator
    {
        if ($bucket) {
            $this->bucket = $bucket;
        }

        $searchesProducts = $parent instanceof Customer || $parent instanceof CustomerClient;
        $globalSearch     = AllowedFilter::callback('global', function ($query, $value) use ($searchesProducts) {
            $query->where(function ($query) use ($value, $searchesProducts) {
                $query->whereWith('orders.reference', $value)
                    ->orWhereWith('orders.tracking_number', $value);
                if ($searchesProducts) {
                    $query->orWhereExists(
                        Transaction::query()
                            ->selectRaw('1')
                            ->join('historic_assets', 'historic_assets.id', '=', 'transactions.historic_asset_id')
                            ->whereColumn('transactions.order_id', 'orders.id')
                            ->where(function ($query) use ($value) {
                                $query->whereWith('historic_assets.code', $value)
                                    ->orWhereWith('historic_assets.name', $value);
                            })
                    );
                }
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }


        $query = $this->baseQuery($parent);
        $this->applyBucket($query, $parent, $prefix);

        if (isset($this->bucket) && in_array($this->bucket, OrdersBacklogTabsEnum::values())) {
            $query->whereElementGroup(
                key: 'scope',
                allowedElements: ['domestic', 'export'],
                engine: fn ($query, $elements) => $query->where('orders.is_export', in_array('export', $elements)),
                prefix: $prefix
            );
            $query->whereElementGroup(
                key: 'channel',
                allowedElements: ['direct', 'partner'],
                engine: $this->channelEngine(...),
                prefix: $prefix
            );
            $query->whereElementGroup(
                key: 'payment',
                allowedElements: ['paid', 'unpaid'],
                engine: $this->paymentEngine(...),
                prefix: $prefix
            );
            if ($this->usesProductionReview($parent)) {
                $query->whereElementGroup(
                    key: 'production_review',
                    allowedElements: ['reviewed', 'unreviewed'],
                    engine: $this->productionReviewEngine(...),
                    prefix: $prefix
                );
            }
        }

        $showsStage = $this->showsStage($this->bucket);
        if ($showsStage) {
            $query->whereElementGroup(
                key: 'attention',
                allowedElements: self::BACKLOG_ATTENTION,
                engine: $this->attentionEngine(...),
                prefix: $prefix
            );
            $query->leftJoinLateral(
                DB::table('delivery_note_order')
                    ->join('delivery_notes', 'delivery_notes.id', 'delivery_note_order.delivery_note_id')
                    ->leftJoin('delivery_note_items', fn ($join) => $join->on('delivery_note_items.delivery_note_id', 'delivery_notes.id')->where('delivery_note_items.state', '!=', 'cancelled'))
                    ->leftJoin('users as pickers', 'pickers.id', 'delivery_notes.picker_user_id')
                    ->leftJoin('users as packers', 'packers.id', 'delivery_notes.packer_user_id')
                    ->whereColumn('delivery_note_order.order_id', 'orders.id')
                    ->whereNull('delivery_notes.deleted_at')
                    ->whereNotIn('delivery_notes.state', ['cancelled', 'dispatched'])
                    ->selectRaw('count(delivery_note_items.id) as lines, count(*) filter (where delivery_note_items.is_handled) as lines_handled, count(*) filter (where delivery_note_items.quantity_picked > 0) as lines_to_pack, count(*) filter (where delivery_note_items.quantity_packed > 0) as lines_packed, count(*) filter (where delivery_note_items.has_waiting_warehouse) as lines_waiting_stock, count(*) filter (where delivery_note_items.has_waiting_crm) as lines_waiting_cs, max(pickers.contact_name) as picker_name, max(packers.contact_name) as packer_name'),
                'warehouse_progress'
            );
        }

        $showsPreOrder = $this->bucket == OrdersBacklogTabsEnum::PRE_ORDERS->value;

        return $query->defaultSort($showsStage ? 'stage_since' : ($showsPreOrder ? 'estimated_dispatch_to' : '-orders.date'))
            ->select([
                'orders.id',
                'orders.slug',
                'orders.reference',
                'orders.date',
                'orders.submitted_at',
                'orders.dispatched_at',
                'orders.state',
                'orders.created_at',
                'orders.updated_at',
                'orders.is_premium_dispatch',
                'orders.collection_address_id',
                'orders.handled_in_aurora',
                'orders.has_extra_packing',
                'orders.customer_sales_channel_id',
                'orders.has_insurance',
                'orders.is_export',
                'orders.slug',
                'orders.net_amount',
                'orders.total_amount',
                'orders.payment_amount',
                'orders.pay_detailed_status',
                'orders.updated_by_customer_at',
                'customers.name as customer_name',
                'customers.slug as customer_slug',
                'customer_clients.name as client_name',
                'customer_clients.ulid as client_ulid',
                'currencies.code as currency_code',
                'currencies.id as currency_id',
                'shops.name as shop_name',
                'shops.slug as shop_slug',
                'organisations.name as organisation_name',
                'organisations.slug as organisation_slug',
                'customers.slug as customer_slug',
                'customers.name as customer_name',
                'customers.is_vip as is_customer_vip',
                'customers.as_organisation_id as customer_as_organisation_id',
                'orders.customer_notes',
                'orders.internal_notes',
                'orders.public_notes',
                'orders.shipping_notes',
                'orders.private_warehouse_note',
                'orders.to_be_paid_by',
                'orders.tracking_number',
                'orders.shipping_data',
                'orders.with_replacement',
                'orders.organisation_id',
                'orders.production_reviewed_at',
                'production_reviewers.contact_name as production_reviewed_by_name',
                'platforms.type as platform',
                'sales_channels.type as sales_channel_type',
                'sales_channels.name as sales_channel_name',
                'sales_channels.code as sales_channel_code',
                DB::raw('exists(select 1 from pre_orders where pre_orders.order_id = orders.id) as is_pre_order'),
                ...($showsStage ? [
                    DB::raw(self::STAGE_SINCE_SQL.' as stage_since'),
                    'warehouse_progress.lines as warehouse_lines',
                    'warehouse_progress.lines_handled as warehouse_lines_handled',
                    'warehouse_progress.lines_to_pack as warehouse_lines_to_pack',
                    'warehouse_progress.lines_packed as warehouse_lines_packed',
                    'warehouse_progress.lines_waiting_stock as warehouse_lines_waiting_stock',
                    'warehouse_progress.lines_waiting_cs as warehouse_lines_waiting_cs',
                    'warehouse_progress.picker_name',
                    'warehouse_progress.packer_name',
                ] : []),
                ...($showsPreOrder ? [
                    'pre_orders.pre_order_state',
                    'pre_orders.has_back_order',
                    'pre_orders.has_made_to_order',
                    'pre_orders.estimated_dispatch_from',
                    'pre_orders.estimated_dispatch_to',
                    'pre_orders.supplier_ordered_at',
                    'pre_orders.goods_arrived_at',
                    'pre_orders.deferred_amount',
                    'pre_orders.balance_requested_at',
                    'pre_orders.balance_due_at',
                    'pre_orders.balance_paid_at',
                    'pre_orders.released_at',
                ] : []),
            ])
            ->leftJoin('order_stats', 'orders.id', 'order_stats.order_id')
            ->leftJoin('users as production_reviewers', 'orders.production_reviewed_by', 'production_reviewers.id')
            ->allowedSorts(['id', 'reference', 'date', 'net_amount', 'customer_name', 'pay_detailed_status', 'submitted_at', 'updated_by_customer_at', 'production_reviewed_at', ...($showsStage ? ['stage_since'] : []), ...($showsPreOrder ? ['estimated_dispatch_to'] : [])]) // Ensure `id` is the first sort column
            ->withBetweenDates([$this->getBucketDateColumn($this->bucket ?? null)])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    protected function baseQuery(Group|Organisation|Shop|Customer|CustomerClient|Offer|Packaging|Leaflet $parent): QueryBuilder
    {
        $query = QueryBuilder::for(Order::class);

        if (class_basename($parent) == 'Shop') {
            $query->where('orders.shop_id', $parent->id);
        } elseif (class_basename($parent) == 'Organisation') {
            $query->where('orders.organisation_id', $parent->id);
        } elseif (class_basename($parent) == 'Group') {
            $query->where('orders.group_id', $parent->id);
        } elseif (class_basename($parent) == 'Customer') {
            $query->where('orders.customer_id', $parent->id);
        } elseif (class_basename($parent) == 'Offer') {
            $query->whereIn('orders.id', function ($subQuery) use ($parent) {
                $subQuery->select('transactions.order_id')
                    ->from('transactions')
                    ->join('transaction_has_offer_allowances', 'transactions.id', '=', 'transaction_has_offer_allowances.transaction_id')
                    ->where('transaction_has_offer_allowances.offer_id', $parent->id)
                    ->whereNotNull('transactions.order_id')
                    ->whereNull('transactions.deleted_at')
                    ->distinct();
            });
        } elseif ($parent instanceof Packaging) {
            $query->where('orders.packaging_id', $parent->id);
        } elseif ($parent instanceof Leaflet) {
            $query->whereIn('orders.id', function ($subQuery) use ($parent) {
                $subQuery->select('model_has_leaflets.model_id')
                    ->from('model_has_leaflets')
                    ->where('model_has_leaflets.model_type', 'Order')
                    ->where('model_has_leaflets.leaflet_id', $parent->id);
            });
        } else {
            $query->where('orders.customer_client_id', $parent->id);
        }

        $query->leftJoin('customers', 'orders.customer_id', '=', 'customers.id');
        $query->leftJoin('customer_clients', 'orders.customer_client_id', '=', 'customer_clients.id');
        $query->leftJoin('currencies', 'orders.currency_id', '=', 'currencies.id');
        $query->leftJoin('organisations', 'orders.organisation_id', '=', 'organisations.id');
        $query->leftJoin('platforms', 'orders.platform_id', '=', 'platforms.id');
        $query->leftJoin('sales_channels', 'orders.sales_channel_id', '=', 'sales_channels.id');
        $query->leftJoin('shops', 'orders.shop_id', '=', 'shops.id')->where('shops.state', ShopStateEnum::OPEN);

        return $query;
    }

    protected function applyBucket(QueryBuilder $query, Group|Organisation|Shop|Customer|CustomerClient|Offer|Packaging|Leaflet $parent, ?string $prefix): void
    {
        if ($this->bucket == 'creating' || $this->bucket == OrdersBacklogTabsEnum::IN_BASKET->value) {
            $query->where('orders.state', OrderStateEnum::CREATING);
        } elseif ($this->bucket == OrdersBacklogTabsEnum::SUBMITTED_PAID->value) {
            $query->where('orders.state', OrderStateEnum::SUBMITTED->value)
                ->paySettled();
        } elseif ($this->bucket == OrdersBacklogTabsEnum::SUBMITTED_UNPAID->value) {
            $query->where('orders.state', OrderStateEnum::SUBMITTED->value)
                ->payNotSettled();
        } elseif ($this->bucket == OrdersBacklogTabsEnum::IN_WAREHOUSE->value) {
            $query->where('orders.state', OrderStateEnum::IN_WAREHOUSE);
        } elseif ($this->bucket == OrdersBacklogTabsEnum::HANDLING->value) {
            $query->where('orders.state', OrderStateEnum::HANDLING);
        } elseif ($this->bucket == OrdersBacklogTabsEnum::HANDLING_BLOCKED->value) {
            $query->where('orders.state', OrderStateEnum::HANDLING_BLOCKED);
        } elseif ($this->bucket == OrdersBacklogTabsEnum::PACKED->value) {
            $query->where('orders.state', OrderStateEnum::PACKED);
        } elseif ($this->bucket == OrdersBacklogTabsEnum::FINALISED->value) {
            $query->where('orders.state', OrderStateEnum::FINALISED);
        } elseif ($this->bucket == OrdersBacklogTabsEnum::DISPATCHED_TODAY->value) {
            $query->whereDate('dispatched_at', Carbon::today());
        } elseif ($this->bucket == OrdersBacklogTabsEnum::PRE_ORDERS->value) {
            $query->joinSub(
                DB::table('pre_orders')
                    ->where('state', '!=', PreOrderStateEnum::CANCELLED)
                    ->select([
                        'order_id',
                        'state as pre_order_state',
                        'has_back_order',
                        'has_made_to_order',
                        'estimated_dispatch_from',
                        'estimated_dispatch_to',
                        'supplier_ordered_at',
                        'goods_arrived_at',
                        'deferred_amount',
                        'balance_requested_at',
                        'balance_due_at',
                        'balance_paid_at',
                        'released_at',
                    ]),
                'pre_orders',
                'pre_orders.order_id',
                'orders.id'
            )->whereNotIn('orders.state', [OrderStateEnum::DISPATCHED, OrderStateEnum::CANCELLED]);
        } elseif ($this->bucket == 'submitted') {
            $query->where('orders.state', OrderStateEnum::SUBMITTED);
        } elseif ($this->bucket == 'in_warehouse') {
            $query->where('orders.state', OrderStateEnum::IN_WAREHOUSE);
        } elseif ($this->bucket == 'handling') {
            $query->where('orders.state', OrderStateEnum::HANDLING);
        } elseif ($this->bucket == 'handling_blocked') {
            $query->where('orders.state', OrderStateEnum::HANDLING_BLOCKED);
        } elseif ($this->bucket == 'picked') {
            $query->where('orders.state', OrderStateEnum::PICKED);
        } elseif ($this->bucket == 'packing') {
            $query->where('orders.state', OrderStateEnum::PACKING);
        } elseif ($this->bucket == 'packed') {
            $query->where('orders.state', OrderStateEnum::PACKED);
        } elseif ($this->bucket == 'finalised') {
            $query->where('orders.state', OrderStateEnum::FINALISED);
        } elseif ($this->bucket == 'dispatched') {
            $query->where('orders.state', OrderStateEnum::DISPATCHED);
        } elseif ($this->bucket == 'cancelled') {
            $query->where('orders.state', OrderStateEnum::CANCELLED);
        } elseif ($this->bucket == 'dispatched_today') {
            $query->where('orders.state', OrderStateEnum::DISPATCHED)
                ->where('dispatched_at', Carbon::today());
        } elseif ($this->bucket == OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value) {
            $query->where('orders.with_replacement', true);
        } elseif ($this->bucket == 'all') {
            foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                $query->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix
                );
            }
        } elseif ($this->bucket == 'offer' && $parent instanceof Offer) {
            foreach ($this->getOfferElementGroups($parent) as $key => $elementGroup) {
                $query->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix
                );
            }
        }
    }

    /**
     * Live destination, channel and production review split of the bucket, one indexed aggregate per page load instead of a hydrated stat.
     * Each split follows the selection of the other ones, so the numbers match the list the user would get by clicking.
     *
     * @param array{scope?: ?string, channel?: ?string, payment?: ?string, production_review?: ?string, attention?: ?string} $current
     * @return array{scope: array{domestic: int, export: int}, channel: array{direct: int, partner: int}, payment: array{paid: int, unpaid: int}, production_review?: array{reviewed: int, unreviewed: int}}
     */
    public function backlogFilterCounts(Group|Organisation|Shop $parent, string $bucket, array $current = []): array
    {
        $this->bucket = $bucket;
        $query        = $this->baseQuery($parent);
        $this->applyBucket($query, $parent, null);
        if (!empty($current['attention'])) {
            $this->attentionEngine($query, [$current['attention']]);
        }

        $withReview = $this->usesProductionReview($parent);

        $counts = [
            'scope'   => ['domestic' => 0, 'export' => 0],
            'channel' => ['direct' => 0, 'partner' => 0],
            'payment' => ['paid' => 0, 'unpaid' => 0],
        ];
        if ($withReview) {
            $counts['production_review'] = ['reviewed' => 0, 'unreviewed' => 0];
        }

        $groupBy = 'orders.is_export, '.self::PARTNER_ORDER_SQL.', coalesce('.self::PAID_ORDER_SQL.', false)'.($withReview ? ', orders.production_reviewed_at is not null' : '');

        $rows = $query->toBase()
            ->selectRaw('orders.is_export, '.self::PARTNER_ORDER_SQL.' as is_partner, coalesce('.self::PAID_ORDER_SQL.', false) as is_paid, '.($withReview ? 'orders.production_reviewed_at is not null' : 'false').' as is_reviewed, count(*) as count')
            ->groupByRaw($groupBy)
            ->get();

        foreach ($rows as $row) {
            $values = [
                'scope'   => $row->is_export ? 'export' : 'domestic',
                'channel' => $row->is_partner ? 'partner' : 'direct',
                'payment' => $row->is_paid ? 'paid' : 'unpaid',
            ];
            if ($withReview) {
                $values['production_review'] = $row->is_reviewed ? 'reviewed' : 'unreviewed';
            }

            foreach ($values as $key => $value) {
                $matchesOthers = true;
                foreach ($values as $otherKey => $otherValue) {
                    if ($otherKey !== $key && !empty($current[$otherKey]) && $current[$otherKey] !== $otherValue) {
                        $matchesOthers = false;
                    }
                }
                if ($matchesOthers) {
                    $counts[$key][$value] += (int) $row->count;
                }
            }
        }

        return $counts;
    }

    /**
     * Live pre-orders per shop or organisation, for the backlog's pre-orders tab.
     *
     * @return array<int, int>
     */
    public function livePreOrderCounts(Group|Organisation|Shop $parent, string $groupColumn): array
    {
        $this->bucket = OrdersBacklogTabsEnum::PRE_ORDERS->value;
        $query        = $this->baseQuery($parent);
        $this->applyBucket($query, $parent, null);

        return $query->toBase()
            ->selectRaw("$groupColumn as id, count(*) as count")
            ->groupBy($groupColumn)
            ->pluck('count', 'id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    protected function getBucketDateColumn(?string $bucket): string
    {
        if (in_array($bucket, ['dispatched', 'dispatched_today'])) {
            return 'dispatched_at';
        }

        if (in_array($bucket, ['in_basket', 'creating', 'all', null])) {
            return 'date';
        }

        return 'submitted_at';
    }

    public function tableStructure(Group|Organisation|Shop|Customer|CustomerClient|Offer|Packaging|Leaflet $parent, $prefix = null, $bucket = null): Closure
    {
        return function (InertiaTable $table) use ($parent, $prefix, $bucket) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            if ($prefix) {
                InertiaTable::updateQueryBuilderParameters($prefix);
            }


            $noResults = __("No orders found");
            if ($parent instanceof Customer) {
                $stats     = $parent->stats;
                $noResults = __("Customer has no orders");
            } elseif ($parent instanceof CustomerClient) {
                $stats     = $parent->stats;
                $noResults = __("This customer client hasn't place any orders");
            } elseif ($parent instanceof Group) {
                $stats     = $parent->orderingStats;
                $noResults = __("No orders found in group");
            } elseif ($parent instanceof Organisation) {
                $stats     = $parent->orderingStats;
                $noResults = __("No orders found in organisation");
            } elseif ($parent instanceof Offer) {
                $stats     = $parent->stats;
                $noResults = __("No orders used this offer");
            } elseif ($parent instanceof Packaging) {
                $stats     = null;
                $noResults = __("No orders used this packaging");
            } elseif ($parent instanceof Leaflet) {
                $stats     = null;
                $noResults = __("No orders included this leaflet");
            } else {
                $stats = $parent->orderingStats;
            }

            $table->betweenDates([$this->getBucketDateColumn($bucket)]);

            $table
                ->withGlobalSearch($parent instanceof Customer || $parent instanceof CustomerClient ? __('Search by order number, tracking number or product...') : null)
                ->withLabelRecord([__('order'), __('orders')])
                ->withEmptyState(
                    [
                        'title' => $noResults,
                        'count' => $stats->number_orders ?? 10
                    ]
                );

            if ($bucket == 'all') {
                foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                    $table->elementGroup(
                        key: $key,
                        label: $elementGroup['label'],
                        elements: $elementGroup['elements']
                    );
                }
            } elseif ($bucket == 'offer' && $parent instanceof Offer) {
                foreach ($this->getOfferElementGroups($parent) as $key => $elementGroup) {
                    $table->elementGroup(
                        key: $key,
                        label: $elementGroup['label'],
                        elements: $elementGroup['elements']
                    );
                }
            }

            $table->column(key: 'state', label: '', type: 'icon');
            $table->column(key: 'reference', label: __('Reference'), sortable: true);
            $showsCustomer        = $parent instanceof Shop || $parent instanceof Organisation || $parent instanceof Group;
            $customerNextToOrder = $showsCustomer && in_array($bucket, OrdersBacklogTabsEnum::values());
            if ($customerNextToOrder) {
                $table->column(key: 'customer_name', label: __('Customer'), sortable: true);
                $table->column(key: 'net_amount', label: __('Net'), sortable: true, type: 'currency');
            }
            if ($this->usesProductionReview($parent) && !$customerNextToOrder) {
                $table->column(key: 'production_reviewed_at', label: __('Production review'), sortable: true);
            }

            if ($bucket == 'dispatched' || $bucket == 'dispatched_today') {
                $table->column(key: 'dispatched_at', label: __('Dispatched'), sortable: true, type: 'date_hm');
            } elseif (!in_array(
                $bucket,
                [
                    'in_basket',
                    'creating',
                    'all'
                ]
            )) {
                $table->column(key: 'submitted_at', label: __('Submitted'), sortable: true, type: 'date_hm');
                if ($bucket == OrdersBacklogTabsEnum::PRE_ORDERS->value) {
                    $table->column(key: 'pre_order_state', label: __('Pre-order'));
                    $table->column(key: 'pre_order_goods', label: __('Goods from supplier'));
                    $table->column(key: 'estimated_dispatch_to', label: __('Estimated dispatch'), sortable: true);
                    $table->column(key: 'pre_order_balance', label: __('Balance'));
                }
                if ($this->showsStage($bucket)) {
                    $table->column(key: 'stage_since', label: __('In this stage'), sortable: true);
                    if (!in_array($bucket, ['submitted_paid', 'submitted_unpaid'])) {
                        if (!in_array($bucket, ['packed', 'finalised'])) {
                            $table->column(key: 'warehouse_progress', label: __('Progress'), align: 'right');
                        }
                        if ($bucket == 'packing') {
                            $table->column(key: 'packer_name', label: __('Packer'));
                        } else {
                            $table->column(key: 'picker_name', label: in_array($bucket, ['packed', 'finalised']) ? __('Picker / Packer') : __('Picker'));
                        }
                    }
                }
            } else {
                $table->column(key: 'date', label: __('Created date'), sortable: true, type: 'date');
                if ($parent instanceof Customer || $parent instanceof CustomerClient) {
                    $table->column(key: 'submitted_at', label: __('Submitted'), sortable: true, type: 'date');
                }
            }

            if ($bucket == 'in_basket') {
                $table->column(key: 'updated_by_customer_at', label: __('Last updated'), sortable: true, type: 'date_hm');
            }


            if ($showsCustomer && !$customerNextToOrder) {
                $table->column(key: 'customer_name', label: __('Customer'), sortable: true);
            }
            if ($parent instanceof Organisation || $parent instanceof Group) {
                $table->column(key: 'shop_name', label: __('Shop'), sortable: true);
            }
            if ($parent instanceof Group) {
                $table->column(key: 'organisation_name', label: __('Organisation'), sortable: true);
            }
            if ($this->usesProductionReview($parent) && $customerNextToOrder) {
                $table->column(key: 'production_reviewed_at', label: __('Production review'), sortable: true);
            }
            if (!$customerNextToOrder) {
                $table->column(key: 'pay_detailed_status', label: __('Payment'), sortable: true);
            }
            if (!in_array($bucket, ['submitted_unpaid', 'submitted_paid', 'in_warehouse', 'handling', 'handling_blocked', 'picked', 'packing'])) {
                $table->column(key: 'delivery', label: __('Delivery'));
            }
            if (!$customerNextToOrder) {
                $table->column(key: 'net_amount', label: __('Net'), sortable: true, type: 'currency');
            }
        };
    }

    public function jsonResponse(LengthAwarePaginator $orders): AnonymousResourceCollection
    {
        return OrdersResource::collection($orders);
    }

    public function htmlResponse(LengthAwarePaginator $orders, ActionRequest $request): Response
    {
        $customerId    = null;
        $customerName  = null;
        $navigation    = OrdersTabsEnum::navigation();
        $subNavigation = null;

        if ($this->parent instanceof CustomerClient) {
            $subNavigation = $this->getCustomerClientSubNavigation($this->parent, $this->customerSalesChannel);
        } elseif ($this->parent instanceof Customer) {
            if ($this->parent->is_dropshipping) {
                $subNavigation = $this->getCustomerDropshippingSubNavigation($this->parent, $request);
            } else {
                $subNavigation = $this->getCustomerSubNavigation($this->parent, $request);
            }
        } elseif ($this->parent instanceof Shop) {
            $subNavigation = $this->getOrdersNavigation($this->parent);
        }
        $title      = __('Orders');
        $model      = '';
        $icon       = [
            'icon'  => ['fal', 'fa-shopping-cart'],
            'title' => __('Orders')
        ];
        $afterTitle = null;
        $iconRight  = null;
        $actions    = null;

        if ($this->parent instanceof CustomerClient) {
            $title      = $this->parent->name;
            $model      = __('customer client');
            $icon       = [
                'icon'  => ['fal', 'fa-folder'],
                'title' => __('Customer client')
            ];
            $iconRight  = [
                'icon' => 'fal fa-shopping-cart',
            ];
            $afterTitle = [
                'label' => __('Orders')
            ];
            $actions    = !$this->canEdit ? [] : [
                [
                    'type'        => 'button',
                    'style'       => 'create',
                    'label'       => __('Add order'),
                    'key'         => 'add_order',
                    'fullLoading' => true,
                    'route'       => [
                        'method'     => 'post',
                        'name'       => 'grp.models.customer_client.order.store',
                        'parameters' => [
                            'customerClient' => $this->parent->id
                        ]
                    ],
                ],
            ];
        } elseif ($this->parent instanceof Customer) {
            $title = $this->parent->name;

            $icon       = [
                'icon'  => ['fal', 'fa-user'],
                'title' => __('Customer')
            ];
            $iconRight  = [
                'icon' => 'fal fa-shopping-cart',
            ];
            $afterTitle = [
                'label' => __('Orders')
            ];
            $customerId   = $this->parent->id;
            $customerName = $this->parent->name;
        }

        if ($this->parent instanceof Shop) {
            $shop = $this->parent;
        } else {
            $shop = $this->parent->shop ?? null;
        }

        if ($this->parent instanceof Shop && $shop->type === ShopTypeEnum::EXTERNAL && $shop->engine === ShopEngineEnum::SHOPIFY) {
            $actions = [
                [
                    'type'        => 'button',
                    'style'       => 'primary',
                    'label'       => __('Fetch Shopify Orders'),
                    'icon'        => 'fal fa-sync',
                    'fullLoading' => true,
                    'route'       => [
                        'method'     => 'post',
                        'name'       => 'grp.org.shops.show.ordering.orders.fetch_shopify_orders',
                        'parameters' => [
                            'organisation' => $shop->organisation->slug,
                            'shop'         => $shop->slug,
                        ]
                    ],
                ],
            ];
        }

        return Inertia::render(
            'Ordering/Orders',
            [
                'breadcrumbs'    => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'          => __('orders'),
                'sales_channels' => GetSalesChannelOptions::make()->getOptions($shop),
                'can_add_order'  => $this->canEdit && $shop?->type == ShopTypeEnum::B2B,
                'pageHead'       => [
                    'title'         => $title,
                    'icon'          => $icon,
                    'model'         => $model,
                    'afterTitle'    => $afterTitle,
                    'iconRight'     => $iconRight,
                    'subNavigation' => $subNavigation,
                    'actions'       => $actions
                ],
                'submitRoute'    => [
                    'name'       => 'grp.models.customer.submitted_order.store',
                    'parameters' => [
                        'customer' => $customerId
                    ]
                ],
                'customerName'   => $customerName,
                'customersRoute' => $customerId || !$shop ? null : [
                    'name'       => 'grp.json.shop.customers',
                    'parameters' => [
                        'shop' => $shop->id
                    ]
                ],
                'tabs'           => [
                    'current'    => $this->tab,
                    'navigation' => $navigation,
                ],

                OrdersTabsEnum::ORDERS->value => $this->tab == OrdersTabsEnum::ORDERS->value ?
                    fn () => OrdersResource::collection($orders)
                    : Inertia::optional(fn () => OrdersResource::collection($orders)),

                OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value => $this->tab == OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value
                    ?
                    fn () => OrdersResource::collection(
                        IndexOrders::run(
                            $this->parent,
                            OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value,
                            OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value
                        )
                    )
                    : Inertia::optional(fn () => OrdersResource::collection(
                        IndexOrders::run(
                            $this->parent,
                            OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value,
                            OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value
                        )
                    )),

                OrdersTabsEnum::LAST_ORDERS->value => $this->tab == OrdersTabsEnum::LAST_ORDERS->value ?
                    fn () => GetLastOrders::run($this->parent)
                    : Inertia::optional(fn () => GetLastOrders::run($this->parent)),

                OrdersTabsEnum::EXCESS_ORDERS->value => $this->tab == OrdersTabsEnum::EXCESS_ORDERS->value ?
                    fn () => OrdersResource::collection(IndexOrdersExcessPayment::run($this->parent, OrdersTabsEnum::EXCESS_ORDERS->value))
                    : Inertia::optional(fn () => OrdersResource::collection(IndexOrdersExcessPayment::run($this->parent, OrdersTabsEnum::EXCESS_ORDERS->value))),
            ]
        )->table(
            $this->tableStructure($this->parent, OrdersTabsEnum::ORDERS->value, $this->bucket)
        )->table(
            $this->tableStructure($this->parent, OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value, OrdersTabsEnum::ORDERS_WITH_REPLACEMENTS->value)
        )->table(IndexOrdersExcessPayment::make()->tableStructure($this->parent, OrdersTabsEnum::EXCESS_ORDERS->value));
    }


    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request)->withTab(OrdersTabsEnum::values());

        return $this->handle(parent: $shop, prefix: OrdersTabsEnum::ORDERS->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inCustomer(Organisation $organisation, Shop $shop, Customer $customer, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->parent = $customer;
        $this->initialisationFromShop($shop, $request)->withTab(OrdersTabsEnum::values());

        return $this->handle(parent: $customer, prefix: OrdersTabsEnum::ORDERS->value);
    }


    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilmentCustomerClient(Organisation $organisation, Fulfilment $fulfilment, FulfilmentCustomer $fulfilmentCustomer, CustomerSalesChannel $customerSalesChannel, CustomerClient $customerClient, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket               = 'all';
        $this->parent               = $customerClient;
        $this->customerSalesChannel = $customerSalesChannel;
        $this->initialisationFromFulfilment($fulfilment, $request)->withTab(OrdersTabsEnum::values());

        return $this->handle(parent: $customerClient, prefix: OrdersTabsEnum::ORDERS->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inCustomerClient(Organisation $organisation, Shop $shop, Customer $customer, CustomerSalesChannel $customerSalesChannel, CustomerClient $customerClient, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket               = 'all';
        $this->parent               = $customerClient;
        $this->customerSalesChannel = $customerSalesChannel;
        $this->initialisationFromShop($shop, $request)->withTab(OrdersTabsEnum::values());

        return $this->handle(parent: $customerClient, prefix: OrdersTabsEnum::ORDERS->value);
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        $headCrumb = function (array $routeParameters = []) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Orders'),
                        'icon'  => 'fal fa-bars'
                    ],
                ],
            ];
        };

        return match ($routeName) {
            'grp.org.shops.show.ordering.orders.index' =>
            array_merge(
                ShowShop::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    [
                        'name'       => 'grp.org.shops.show.ordering.orders.index',
                        'parameters' => $routeParameters
                    ]
                )
            ),
            'grp.org.shops.show.crm.customers.show.orders.index' =>
            array_merge(
                ShowCustomer::make()->getBreadcrumbs('grp.org.shops.show.crm.customers.show', $routeParameters),
                $headCrumb(
                    [
                        'name'       => 'grp.org.shops.show.crm.customers.show.orders.index',
                        'parameters' => $routeParameters
                    ]
                )
            ),
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.index' =>
            array_merge(
                ShowCustomerClient::make()->getBreadcrumbs($this->customerSalesChannel, 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show', $routeParameters),
                $headCrumb(
                    [
                        'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.index',
                        'parameters' => $routeParameters
                    ]
                )
            ),
            'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.index' =>
            array_merge(
                ShowCustomerClient::make()->getBreadcrumbs($this->customerSalesChannel, 'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show', $routeParameters),
                $headCrumb(
                    [
                        'name'       => 'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.index',
                        'parameters' => $routeParameters
                    ]
                )
            ),
            default => []
        };
    }
}
