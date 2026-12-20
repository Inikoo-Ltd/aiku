<?php

/*
 * Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
 * Created: Tue, 09 May 2023 09:25:51 Central European Summer Time, Malaga, Spain
 * Copyright (c) 2023, Inikoo LTD
 */

namespace App\Actions\Procurement\PurchaseOrderTransaction\UI;

use App\Models\Procurement\AgentWarehouseStock;
use App\Actions\Procurement\OrgPartner\GetPartnerLeadTime;
use App\Actions\Procurement\OrgPartner\GetPartnerStockCoverBuckets;
use App\Actions\Procurement\PurchaseOrder\UI\GetOrgStockBuyingSignals;
use App\Actions\Procurement\PurchaseOrder\UI\IndexPurchaseOrderOrgSupplierProducts;
use App\Models\Inventory\OrgStockDiscontinueSuggestion;
use App\Models\Procurement\OrgPartner;
use App\Actions\Traits\Authorisations\WithProcurementAuthorisation;
use App\Actions\Inventory\OrgStock\GetOrgStocksQuarterlyUsage;
use App\Actions\Inventory\OrgStock\GetOrgStocksStockDeliveries;
use App\Actions\OrgAction;
use App\Actions\Procurement\UI\ShowProcurementDashboard;
use App\Actions\Procurement\PurchaseOrderTransaction\MovePurchaseOrderTransactionToSupplier;
use App\Actions\Procurement\PurchaseOrderTransaction\PackPurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransactionReplacement;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Enums\Procurement\AgentWarehouseStock\AgentWarehouseStockStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Actions\Procurement\PurchaseOrderTransaction\UndoMovePurchaseOrderTransaction;
use App\Http\Resources\Procurement\PurchaseOrderTransactionResource;
use App\InertiaTable\InertiaTable;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemCbmInContainer;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilderBase;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\Sorts\Sort;

class IndexPurchaseOrderTransactions extends OrgAction
{
    use WithProcurementAuthorisation;
    protected function showDeliveryState(PurchaseOrder $purchaseOrder): bool
    {
        return ($purchaseOrder->state->isAgreed() || $purchaseOrder->state === PurchaseOrderStateEnum::SETTLED)
            && $purchaseOrder->stockDeliveries()->exists();
    }

    protected function getElementGroups(PurchaseOrder $purchaseOrder): array
    {
        $elementGroups = [
            'state' => [
                'label'    => __('State'),
                'elements' => collect(PurchaseOrderTransactionStateEnum::cases())->mapWithKeys(
                    fn (PurchaseOrderTransactionStateEnum $state) => [
                        $state->value => [
                            PurchaseOrderTransactionStateEnum::labels()[$state->value],
                            $purchaseOrder->{'number_purchase_order_transactions_state_'.$state->snake()},
                        ],
                    ]
                )->all(),
                'engine'   => function ($query, $elements) {
                    $query->whereIn('purchase_order_transactions.state', $elements);
                },
            ],
        ];

        if ($this->showDeliveryState($purchaseOrder)) {
            $elementGroups['delivery_state'] = [
                'label'    => __('Delivery State'),
                'elements' => collect(PurchaseOrderTransactionDeliveryStateEnum::cases())->mapWithKeys(
                    fn (PurchaseOrderTransactionDeliveryStateEnum $deliveryState) => [
                        $deliveryState->value => [
                            PurchaseOrderTransactionDeliveryStateEnum::labels()[$deliveryState->value],
                            $purchaseOrder->{'number_purchase_orders_transactions_delivery_state_'.$deliveryState->snake()},
                        ],
                    ]
                )->all(),
                'engine'   => function ($query, $elements) {
                    $query->whereIn('purchase_order_transactions.delivery_state', $elements);
                },
            ];
        }

        return $elementGroups;
    }

    public function handle(PurchaseOrder $parent, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereHas('supplierProduct', function ($query) use ($value) {
                    $query->where('code', 'ILIKE', "%$value%")
                        ->orWhere('name', 'ILIKE', "%$value%");
                })->orWhereHas('orgStock', function ($query) use ($value) {
                    $query->where('code', 'ILIKE', "%$value%")
                        ->orWhere('name', 'ILIKE', "%$value%");
                });
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $query = QueryBuilder::for(PurchaseOrderTransaction::class);
        $query->with([
            'purchaseOrder.currency',
            'currency',
            'supplierProduct.currency',
            'supplierProduct.supplier',
            'supplierProduct.image',
            'supplierProduct.openCannotMakeReport',
            'orgSupplierProduct.orgSupplier',
            'organisation.currency',
            'orgStock.tradeUnits.image',
            'orgStock.stats',
            'orgStock.stock.stockFamily',
        ]);

        $weight = DB::table('model_has_trade_units as mhtu')
            ->join('trade_units as tu', 'tu.id', '=', 'mhtu.trade_unit_id')
            ->join('org_stocks as pack', 'pack.id', '=', 'mhtu.model_id')
            ->whereColumn('mhtu.model_id', 'purchase_order_transactions.org_stock_id')
            ->where('mhtu.model_type', 'OrgStock')
            ->selectRaw('
                case
                    when count(*) = 0 or count(*) filter (where tu.gross_weight is null) > 0 then null
                    else round(sum(tu.gross_weight * mhtu.quantity) * purchase_order_transactions.quantity_ordered / coalesce(nullif(max(pack.packed_in), 0), 1) / 1000, 1)
                end
            ');

        $query->leftJoin('supplier_products as sp', 'sp.id', '=', 'purchase_order_transactions.supplier_product_id')
            ->leftJoin('org_stocks as os', 'os.id', '=', 'purchase_order_transactions.org_stock_id')
            ->select('purchase_order_transactions.*')
            ->selectSub($weight, 'weight')
            ->selectRaw('round(sp.cbm * purchase_order_transactions.quantity_ordered / nullif(sp.units_per_carton, 0), 2) as volume')
            ->selectSub(
                StoreStockDeliveryFromPurchaseOrder::liveDeliveryItemsOfTransaction(DB::query())->selectRaw('count(*) > 0'),
                'is_on_delivery'
            );

        self::selectReplacements($query);

        if ($parent instanceof PurchaseOrder) {
            $query->where('purchase_order_transactions.purchase_order_id', $parent->id);
        }

        if ($parent->isAgentOrder()) {
            self::selectAgentWarehouseQuantities($query);
            $query->selectSub(
                MovePurchaseOrderTransactionToSupplier::lockedDeliveryItemsOfTransaction(DB::query())->selectRaw('count(*) > 0'),
                'is_on_locked_delivery'
            );
        }

        if ($parent->state !== PurchaseOrderStateEnum::IN_PROCESS) {
            foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                $query->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix,
                );
            }
        }

        $paginator = $query->allowedSorts([
            AllowedSort::custom('code', new class () implements Sort {
                public function __invoke(Builder $query, bool $descending, string $property): void
                {
                    $query->orderByRaw('coalesce(sp.code, os.code) '.($descending ? 'desc' : 'asc'));
                }
            }),
        ])
            ->defaultSort('purchase_order_transactions.id')
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();

        $orgStockIds     = $paginator->getCollection()->pluck('org_stock_id')->filter()->unique()->values();
        $quarterlyUsage  = GetOrgStocksQuarterlyUsage::run($orgStockIds);
        $stockDeliveries = GetOrgStocksStockDeliveries::run($orgStockIds);
        $discontinueSuggestions = OrgStockDiscontinueSuggestion::tallyForOrgStocks($orgStockIds);
        $partnerLeadTimeDays = $parent->parent instanceof OrgPartner ? GetPartnerLeadTime::run($parent->parent)['days'] : null;
        $partnerStocks       = $parent->parent instanceof OrgPartner ? $this->partnerStocks($parent->parent, $orgStockIds) : collect();
        $cancellations       = $this->cancellations($paginator->getCollection()->where('state', PurchaseOrderTransactionStateEnum::CANCELLED)->pluck('id'));
        $orderCancellation   = $this->orderCancellation($parent);
        $moveTrail           = $this->moveTrail($paginator->getCollection());
        $undoMoveBlocked     = UndoMovePurchaseOrderTransaction::blockedReasons($paginator->getCollection()->filter(
            fn (PurchaseOrderTransaction $transaction) => Arr::get($transaction->data, 'moved_from') && !Arr::get($transaction->data, 'moved_from.undone_at') && $transaction->state !== PurchaseOrderTransactionStateEnum::CANCELLED
        )->values());
        $paginator->getCollection()->each(
            fn (PurchaseOrderTransaction $transaction) => $transaction
                ->setAttribute('quarterly_usage', $quarterlyUsage->get($transaction->org_stock_id) ?? collect())
                ->setAttribute('stock_deliveries', $stockDeliveries->get($transaction->org_stock_id))
                ->setAttribute('discontinue_suggestions', $discontinueSuggestions->get($transaction->org_stock_id) ?? ['times' => 0, 'people' => 0])
                ->setAttribute('buying_signals', GetOrgStockBuyingSignals::run($transaction->orgStock, $transaction->supplierProduct, $partnerLeadTimeDays))
                ->setAttribute('partner_stock', $partnerStocks->get($transaction->org_stock_id))
                ->setAttribute('cancellation', $transaction->state === PurchaseOrderTransactionStateEnum::CANCELLED ? [
                    'by'        => in_array($transaction->id, $orderCancellation['transaction_ids'], true) ? $orderCancellation['by'] : $cancellations->get($transaction->id)?->user_name,
                    'at'        => in_array($transaction->id, $orderCancellation['transaction_ids'], true) ? $orderCancellation['at'] : $cancellations->get($transaction->id)?->created_at,
                    'in_aurora' => !$cancellations->has($transaction->id) && !in_array($transaction->id, $orderCancellation['transaction_ids'], true) && $transaction->source_id !== null,
                    'reason'    => Arr::get($transaction->data, 'cancellation_reason'),
                ] : null)
                ->setAttribute('move_trail', $moveTrail($transaction))
        );
        foreach ($paginator->getCollection() as $transaction) {
            if (array_key_exists($transaction->id, $undoMoveBlocked)) {
                $transaction->setAttribute('undo_move_blocked_reason', $undoMoveBlocked[$transaction->id]);
            }
        }
        IndexPurchaseOrderOrgSupplierProducts::make()->attachOtherOpenPurchaseOrders($paginator, $parent->organisation_id, $parent->id);

        return $paginator;
    }

    /**
     * The lines cancelled together with the whole order, with who cancelled it and when (data.cancellation). Cancelling
     * the order updates its lines without an audit of their own, and it is their latest cancel.
     *
     * @return array{transaction_ids: list<int>, by: ?string, at: ?string}
     */
    private function orderCancellation(PurchaseOrder $purchaseOrder): array
    {
        $cancellation = Arr::get($purchaseOrder->data, 'cancellation');

        if ($purchaseOrder->state !== PurchaseOrderStateEnum::CANCELLED || !$cancellation) {
            return ['transaction_ids' => [], 'by' => null, 'at' => null];
        }

        $userId = Arr::get($cancellation, 'by');

        return [
            'transaction_ids' => collect(Arr::get($cancellation, 'transactions', []))->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'by'              => $userId ? DB::table('users')->where('id', $userId)->selectRaw('coalesce(contact_name, username) as name')->value('name') : null,
            'at'              => Arr::get($cancellation, 'at'),
        ];
    }

    /**
     * Who cancelled each line and when, from the audit that moved it to cancelled. Lines cancelled in Aurora have no
     * such audit.
     *
     * @return Collection<int, object{auditable_id: int, user_name: ?string, created_at: string}>
     */
    private function cancellations(Collection $transactionIds): Collection
    {
        if ($transactionIds->isEmpty()) {
            return collect();
        }

        return DB::table('audits')
            ->leftJoin('users', function ($join) {
                $join->on('users.id', 'audits.user_id')->where('audits.user_type', 'User');
            })
            ->where('audits.auditable_type', 'PurchaseOrderTransaction')
            ->whereIn('audits.auditable_id', $transactionIds)
            ->whereRaw("audits.new_values->>'state' = ?", [PurchaseOrderTransactionStateEnum::CANCELLED->value])
            ->selectRaw('distinct on (audits.auditable_id) audits.auditable_id, coalesce(users.contact_name, users.username) as user_name, audits.created_at')
            ->orderBy('audits.auditable_id')
            ->orderByDesc('audits.id')
            ->get()
            ->keyBy('auditable_id');
    }

    /**
     * The moves to or from another supplier stored on each line, with the name of who moved the units (and who undid the
     * move) and the slug of the other purchase order so the label can link to it.
     *
     * @return Closure(PurchaseOrderTransaction): array{from: array<string, mixed>|null, to: list<array<string, mixed>>}
     */
    private function moveTrail(Collection $transactions): Closure
    {
        $moves = $transactions->flatMap(fn (PurchaseOrderTransaction $transaction) => array_filter([
            Arr::get($transaction->data, 'moved_from'),
            ...Arr::get($transaction->data, 'moved_to', []),
        ]));

        $userNames = $moves->isEmpty() ? collect() : DB::table('users')
            ->whereIn('id', $moves->pluck('by')->merge($moves->pluck('undone_by'))->filter()->unique())
            ->selectRaw('id, coalesce(contact_name, username) as name')
            ->pluck('name', 'id');

        $purchaseOrderSlugs = $moves->isEmpty() ? collect() : DB::table('purchase_orders')
            ->whereIn('id', $moves->pluck('purchase_order_id')->filter()->unique())
            ->whereNull('deleted_at')
            ->pluck('slug', 'id');

        $withDetails = fn (array $move) => array_merge($move, [
            'by_name'        => $userNames->get(Arr::get($move, 'by')),
            'undone_by_name' => $userNames->get(Arr::get($move, 'undone_by')),
            'slug'           => $purchaseOrderSlugs->get(Arr::get($move, 'purchase_order_id')),
        ]);

        return fn (PurchaseOrderTransaction $transaction) => [
            'from' => ($movedFrom = Arr::get($transaction->data, 'moved_from')) ? $withDetails($movedFrom) : null,
            'to'   => array_map($withDetails, Arr::get($transaction->data, 'moved_to', [])),
        ];
    }

    /**
     * What the agent holds of each line: received waiting to be packed, the part of it not checked yet, packed,
     * and the units not in a container yet.
     */
    /**
     * INI-615. What a line can replace, the original line a replacement stands for and the replacements ordered for it.
     */
    public static function selectReplacements(QueryBuilder|EloquentBuilder $query): void
    {
        $query->selectSub(StorePurchaseOrderTransactionReplacement::checkedQuantitySql(), 'replacement_checked_quantity')
            ->selectSub(StorePurchaseOrderTransactionReplacement::replacedQuantitySql(), 'replacement_replaced_quantity')
            ->selectSub(
                DB::query()->from('purchase_order_transactions as original_lines')
                    ->join('purchase_orders as original_orders', 'original_orders.id', '=', 'original_lines.purchase_order_id')
                    ->whereColumn('original_lines.id', 'purchase_order_transactions.replacement_of_purchase_order_transaction_id')
                    ->selectRaw("json_build_object('reference', original_orders.reference, 'slug', original_orders.slug)"),
                'replacement_of'
            )
            ->selectSub(
                DB::query()->from('purchase_order_transactions as replacement_lines')
                    ->join('purchase_orders as replacement_orders', 'replacement_orders.id', '=', 'replacement_lines.purchase_order_id')
                    ->whereColumn('replacement_lines.replacement_of_purchase_order_transaction_id', 'purchase_order_transactions.id')
                    ->whereNull('replacement_lines.deleted_at')
                    ->where('replacement_lines.state', '!=', PurchaseOrderTransactionStateEnum::CANCELLED->value)
                    ->selectRaw("json_agg(json_build_object('reference', replacement_orders.reference, 'slug', replacement_orders.slug, 'quantity', replacement_lines.quantity_ordered, 'is_free', replacement_lines.is_free_replacement) order by replacement_lines.id)"),
                'replacements'
            );
    }

    public static function selectAgentWarehouseQuantities(QueryBuilder|EloquentBuilder $query): void
    {
        $ofLine = fn ($stocks) => $stocks->whereColumn('agent_warehouse_stocks.purchase_order_transaction_id', 'purchase_order_transactions.id')
            ->selectRaw('coalesce(sum('.AgentWarehouseStock::heldQuantitySql().'), 0)');

        $quantityOnDelivery = StoreStockDeliveryFromPurchaseOrder::quantityOnDelivery();

        $query->selectSub($ofLine(PackPurchaseOrderTransaction::receivedStocks()), 'quantity_packable')
            ->selectSub($ofLine(PackPurchaseOrderTransaction::uncheckedStocks()), 'quantity_to_check')
            ->selectSub($ofLine(DB::table('agent_warehouse_stocks')->where('agent_warehouse_stocks.state', '!=', AgentWarehouseStockStateEnum::RECEIVED->value)), 'quantity_packed')
            ->selectRaw('purchase_order_transactions.quantity_ordered - ('.$quantityOnDelivery->toSql().') as quantity_awaiting_delivery', $quantityOnDelivery->getBindings())
            ->selectSub(StoreStockDeliveryFromPurchaseOrder::quantityReceivedAtAgentWarehouse(), 'quantity_received_at_agent_warehouse')
            ->selectSub(self::containersOfLine(), 'agent_containers');
    }

    private static function containersOfLine(): QueryBuilderBase
    {
        return DB::table('stock_delivery_items')
            ->join('stock_deliveries', 'stock_deliveries.id', 'stock_delivery_items.stock_delivery_id')
            ->whereRaw("(stock_delivery_items.data->>'purchase_order_transaction_id')::bigint = purchase_order_transactions.id")
            ->whereNotIn('stock_delivery_items.state', [StockDeliveryItemStateEnum::CANCELLED->value, StockDeliveryItemStateEnum::NOT_RECEIVED->value])
            ->whereNull('stock_delivery_items.deleted_at')
            ->whereNull('stock_deliveries.deleted_at')
            ->selectRaw("coalesce(json_agg(json_build_object('id', stock_deliveries.id, 'reference', stock_deliveries.reference, 'slug', stock_deliveries.slug, 'state', stock_deliveries.state, 'unit_quantity', stock_delivery_items.unit_quantity, 'cbm', (".self::containerVolumeSql().")) order by stock_deliveries.id), '[]')");
    }

    /**
     * The space taken in the container, as the container page totals it.
     */
    private static function containerVolumeSql(): string
    {
        return 'select sum('.SetStockDeliveryItemCbmInContainer::ITEM_VOLUME_SQL.") from stock_delivery_items as sdi
            left join supplier_products as sp on sp.id = sdi.supplier_product_id
            where sdi.stock_delivery_id = stock_deliveries.id and sdi.deleted_at is null
            and sdi.state != '".StockDeliveryItemStateEnum::CANCELLED->value."'";
    }

    /**
     * The partner's own stock of each of our SKOs, and the carton the partner buys it in from its
     * primary supplier. Cartons differ between organisations and are often wrong, so they are a guide only.
     *
     * @return Collection<int, object{stock: float|null, units_per_carton: int|null, hub_name: string|null}>
     */
    private function partnerStocks(OrgPartner $orgPartner, Collection $orgStockIds): Collection
    {
        if ($orgStockIds->isEmpty()) {
            return collect();
        }

        $primarySupplierProduct = DB::table('org_stock_has_org_supplier_products as link')
            ->join('org_supplier_products as osp', 'osp.id', 'link.org_supplier_product_id')
            ->join('supplier_products as sp', 'sp.id', 'osp.supplier_product_id')
            ->whereColumn('link.org_stock_id', 'seller.id')
            ->where('link.status', true)
            ->orderByDesc('link.local_priority')
            ->select('sp.units_per_carton')
            ->limit(1);

        return DB::table('org_stocks as buyer')
            ->join('org_stocks as seller', function ($join) use ($orgPartner) {
                $join->on('seller.stock_id', 'buyer.stock_id')
                    ->where('seller.organisation_id', $orgPartner->partner_id);
            })
            ->leftJoinLateral($primarySupplierProduct, 'primary_sp')
            ->whereIn('buyer.id', $orgStockIds)
            ->select(['buyer.id as org_stock_id', 'primary_sp.units_per_carton'])
            ->selectRaw('seller.quantity_in_locations * seller.packed_in / nullif(buyer.packed_in, 0) as stock')
            ->selectRaw(GetPartnerStockCoverBuckets::hubNameSql('buyer.stock_id').' as hub_name')
            ->get()
            ->keyBy('org_stock_id');
    }


    public function tableStructure(PurchaseOrder $purchaseOrder, $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($purchaseOrder, $prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            if ($purchaseOrder->state !== PurchaseOrderStateEnum::IN_PROCESS) {
                foreach ($this->getElementGroups($purchaseOrder) as $key => $elementGroup) {
                    $table->elementGroup(
                        key: $key,
                        label: $elementGroup['label'],
                        elements: $elementGroup['elements'],
                    );
                }
            }

            $table
                ->withGlobalSearch()
                ->withModelOperations()
                ->column(key: 'state_icon', label: ['data' => ['fal', 'fa-clipboard-list'], 'tooltip' => __('Line state: where this line stands in the purchase order')], canBeHidden: false, type: 'icon');

            if ($this->showDeliveryState($purchaseOrder)) {
                $table->column(key: 'delivery_state', label: ['data' => ['fal', 'fa-people-arrows'], 'tooltip' => __('Delivery state: how far the goods of this line got on their way to us')], canBeHidden: false, type: 'icon');
            }

            $table
                ->column(key: 'code', label: __('S. Code'), canBeHidden: false, sortable: true, searchable: true);

            if ($purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS) {
                $table
                    ->column(key: 'description', label: __('Description'), canBeHidden: false)
                    ->column(key: 'subtotals', label: __('Subtotals'), canBeHidden: false)
                    ->column(key: 'quantity', label: __('Units'), canBeHidden: false, align: 'right')
                    ->column(key: 'actions', label: __('Actions'), canBeHidden: false, align: 'right');
            } else {
                $table
                    ->column(key: 'description', label: __('Unit description'), canBeHidden: false)
                    ->column(key: 'quantity', label: __('Qty'), canBeHidden: false)
                    ->column(key: 'weight', label: __('Weight'), canBeHidden: false)
                    ->column(key: 'volume', label: __('CBM'), canBeHidden: false)
                    ->column(key: 'unit_cost', label: __('Unit cost'), canBeHidden: false, align: 'right', tooltip: __('Cost of one unit (each), not of an SKO or a carton'), tooltipIcon: true)
                    ->column(key: 'amount', label: __('Amount'), canBeHidden: false);

                if (!in_array($purchaseOrder->state, [PurchaseOrderStateEnum::CANCELLED, PurchaseOrderStateEnum::NOT_RECEIVED], true)) {
                    $table->column(key: 'actions', label: __('Actions'), canBeHidden: false, align: 'right');
                }
            }

            $table->defaultSort('code');
        };
    }

    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($purchaseOrder->organisation, $request);

        return $this->handle($purchaseOrder);
    }

    public function jsonResponse(LengthAwarePaginator $purchaseOrders): AnonymousResourceCollection
    {
        return PurchaseOrderTransactionResource::collection($purchaseOrders);
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            ShowProcurementDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'label' => __('Purchase Orders'),
                        'icon'  => 'fal fa-bars',
                        'route' => [
                            'name' => 'grp.org.procurement.purchase_orders.index',
                        ],
                    ]
                ]
            ]
        );
    }
}
