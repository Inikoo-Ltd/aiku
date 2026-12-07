<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 05 Nov 2026 Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\GoodsIn\StockDelivery\Hydrators\StockDeliveriesHydrateItems;
use App\Actions\GoodsIn\StockDelivery\RemovePurchaseOrderFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\Inventory\OrgStockHasOrgSupplierProduct\AttachOrgSupplierProductToOrgStock;
use App\Actions\Inventory\OrgStockHasOrgSupplierProduct\StoreSupplierProductForOrgStock;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateDeliveryState;
use App\Actions\Procurement\PurchaseOrder\NotifyBuyerOfAgentStageChange;
use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToCancelled;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToConfirmed;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToSubmitted;
use App\Actions\Traits\Authorisations\WithPurchaseOrderAgentEditAuthorisation;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Enums\Procurement\OrgSupplierProduct\OrgSupplierProductStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use App\Models\Inventory\OrgStock;
use App\Models\Procurement\AgentWarehouseStock;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The supplier of an order through an agent can not make a product: the agent gives all or part of the line to another
 * supplier of the same agent. The line lands on that supplier's open order of the same agent order in any state up to Agreed, or
 * on a new one named after the source order with the new supplier's code, at the
 * price the buyer agreed; a different supplier price is asked to the buyer with the usual price question.
 * The agent can also move the line to another order of the same supplier: it keeps its product and price.
 * Like pulling, a move works even once production started, for the units the agent has not received yet.
 * Pulling ($into) is the same move started from the order that takes the line: any live order of the agent in the same
 * currency, from any open order of the agent, even once production started, for the units the agent has not received yet.
 */
class MovePurchaseOrderTransactionToSupplier extends OrgAction
{
    use WithPurchaseOrderAgentEditAuthorisation;

    /** @var array<string, string> */
    private array $unnumberedReferences = [];

    /**
     * @param array{org_supplier_id: int, quantity: float|string, reference?: string|null, code?: string|null, name?: string|null, cost?: float|string|null, units_per_carton?: float|string|null} $modelData
     *
     * @param PurchaseOrder|null $into the order pulling the line; its supplier and reference replace org_supplier_id and reference
     * @param bool $acceptsSupplierPrice the buyer pulls: a line changing supplier takes that supplier's price instead of asking the buyer
     *
     * @param PurchaseOrder|null $alongside the order the earlier lines of the same move landed on, whatever its state is by now
     * @param string|null $kind kept in the move trail of both lines, SplitPurchaseOrderTransactionsToBabyPurchaseOrder::KIND for a split
     *
     * @return array{source: PurchaseOrderTransaction, moved: PurchaseOrderTransaction, is_new: bool, source_cancelled: bool, source_empty: bool, deposit_paid: bool}
     */
    public function handle(PurchaseOrderTransaction $purchaseOrderTransaction, array $modelData, ?User $user = null, ?PurchaseOrder $into = null, bool $acceptsSupplierPrice = false, ?PurchaseOrder $alongside = null, ?string $kind = null): array
    {
        $result = DB::transaction(function () use ($purchaseOrderTransaction, $modelData, $user, $into, $acceptsSupplierPrice, $alongside, $kind) {
            $sourcePurchaseOrder = PurchaseOrder::whereKey($purchaseOrderTransaction->purchase_order_id)->lockForUpdate()->first();
            $purchaseOrderTransaction->refresh();
            $quantity = round((float) $modelData['quantity'], 3);

            if ($into) {
                $into = PurchaseOrder::whereKey($into->id)->lockForUpdate()->first();
                $this->ensurePullable($sourcePurchaseOrder, $purchaseOrderTransaction, $quantity, $into);
                $orgSupplier = $into->parent;
            } else {
                $this->ensureMovable($sourcePurchaseOrder, $purchaseOrderTransaction, $quantity);
                $orgSupplier = $this->targetOrgSupplier($sourcePurchaseOrder, (int) $modelData['org_supplier_id']);
            }

            $isSameSupplier     = $orgSupplier->id === $sourcePurchaseOrder->parent_id;
            $orgStock           = $purchaseOrderTransaction->orgStock;
            $orgSupplierProduct = ($isSameSupplier ? $purchaseOrderTransaction->orgSupplierProduct : null)
                ?? $this->orgSupplierProductOfStock($orgSupplier, $orgStock->id)
                ?? self::linkUnlinkedOrgSupplierProductOfStock($orgSupplier, $orgStock)
                ?? StoreSupplierProductForOrgStock::make()->action($orgStock, [
                    'org_supplier_id'  => $orgSupplier->id,
                    'code'             => Arr::get($modelData, 'code') ?: $purchaseOrderTransaction->supplierProduct?->code,
                    'name'             => Arr::get($modelData, 'name') ?: ($purchaseOrderTransaction->supplierProduct?->name ?? $orgStock->name),
                    'cost'             => Arr::get($modelData, 'cost'),
                    'units_per_pack'   => $orgStock->packed_in ?: $purchaseOrderTransaction->supplierProduct?->units_per_pack,
                    'units_per_carton' => Arr::get($modelData, 'units_per_carton') ?: $purchaseOrderTransaction->supplierProduct?->units_per_carton,
                    'cbm'              => $purchaseOrderTransaction->supplierProduct?->cbm,
                ]);

            $supplierProduct        = $orgSupplierProduct->supplierProduct;
            $historicSupplierProduct = ($isSameSupplier ? $purchaseOrderTransaction->historicSupplierProduct : null) ?? $supplierProduct->historicSupplierProduct;
            // ponytail: agents' suppliers share the agent's currency; a supplier in another currency is refused rather than converted
            $lineCurrencyId     = $purchaseOrderTransaction->currency_id ?? $sourcePurchaseOrder->currency_id;
            $keepsOwnUnitCost   = $supplierProduct->id === $purchaseOrderTransaction->supplier_product_id && $purchaseOrderTransaction->unit_cost !== null;
            if (!$keepsOwnUnitCost && $supplierProduct->currency_id !== $lineCurrencyId) {
                throw ValidationException::withMessages(['org_supplier_id' => __(':supplier sells in another currency: cancel the line and order it from them instead', ['supplier' => $orgSupplier->supplier->full_name])]);
            }

            $agreedUnitCost      = (float) ($purchaseOrderTransaction->unit_cost ?? $supplierProduct->cost);
            $takesSupplierPrice  = $acceptsSupplierPrice && !$isSameSupplier && (float) $supplierProduct->cost > 0 && !$purchaseOrderTransaction->is_free_replacement;
            $unitCost            = $takesSupplierPrice ? (float) $supplierProduct->cost : $agreedUnitCost;
            $typedReference      = trim((string) Arr::get($modelData, 'reference'));
            $targetPurchaseOrder = match (true) {
                $into !== null         => $into,
                $alongside !== null    => PurchaseOrder::whereKey($alongside->id)->lockForUpdate()->firstOrFail(),
                $typedReference !== '' => $this->purchaseOrderNamed($orgSupplier, $sourcePurchaseOrder, $typedReference),
                default                => $this->openPurchaseOrderOf($orgSupplier, $sourcePurchaseOrder),
            };
            $isNewPurchaseOrder  = $targetPurchaseOrder === null;

            if ($isNewPurchaseOrder) {
                $targetPurchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, [
                    'reference'   => $typedReference !== '' ? $typedReference : $this->referenceForMovedLines($sourcePurchaseOrder, $orgSupplier),
                    'buyer_id'    => $sourcePurchaseOrder->buyer_id,
                    'currency_id' => $sourcePurchaseOrder->currency_id,
                ], strict: false);
            }

            $moved = StorePurchaseOrderTransaction::make()->action(
                $targetPurchaseOrder,
                $historicSupplierProduct,
                $orgStock,
                array_filter([
                    'quantity_ordered'        => $quantity,
                    'net_amount'              => round($unitCost * $quantity, 2),
                    'currency_id'             => $lineCurrencyId,
                    'org_supplier_product_id' => $orgSupplierProduct->id,
                    'state'                   => $isNewPurchaseOrder ? null : $targetPurchaseOrder->state->transactionState(),
                ], fn ($value) => $value !== null),
                strict: false
            );

            if ($isNewPurchaseOrder) {
                // ponytail: handle(), not action(): the packing spec check would stop a product created a moment ago
                $targetPurchaseOrder = UpdatePurchaseOrderStateToSubmitted::make()->handle($targetPurchaseOrder);
                if ($sourcePurchaseOrder->state->isAgreed()) {
                    $targetPurchaseOrder = UpdatePurchaseOrderStateToConfirmed::make()->handle($targetPurchaseOrder);
                }
            }

            if (!$isSameSupplier && !$takesSupplierPrice && !$purchaseOrderTransaction->is_free_replacement && round((float) $supplierProduct->cost, 6) !== round($agreedUnitCost, 6) && (float) $supplierProduct->cost > 0) {
                $moved = AskPurchaseOrderTransactionPriceChange::make()->action($moved->refresh(), [
                    'unit_cost' => $supplierProduct->cost,
                    'note'      => __('Moved from :reference', ['reference' => $sourcePurchaseOrder->reference]),
                ], $user);
            }

            if (!$into) {
                $this->carryContainerUnits($purchaseOrderTransaction, $moved->refresh(), $quantity, $sourcePurchaseOrder, $targetPurchaseOrder, leavesContainerUnitsLast: $kind === SplitPurchaseOrderTransactionsToBabyPurchaseOrder::KIND);
            }

            $isWholeLine = $quantity >= (float) $purchaseOrderTransaction->quantity_ordered;
            $source      = $isWholeLine
                ? CancelPurchaseOrderTransaction::make()->action($purchaseOrderTransaction, cancelEmptyOrder: false, evenInProduction: true)
                : UpdatePurchaseOrderTransaction::make()->action($purchaseOrderTransaction, ['quantity_ordered' => round((float) $purchaseOrderTransaction->quantity_ordered - $quantity, 3)]);

            $trail = array_filter(['kind' => $kind]) + [
                'quantity' => $quantity,
                'by'       => $user?->id,
                'at'       => now()->toIso8601String(),
            ];
            $source->update(['data' => array_merge($source->data ?? [], ['moved_to' => array_merge($source->data['moved_to'] ?? [], [$trail + [
                'purchase_order_id'             => $targetPurchaseOrder->id,
                'reference'                     => $targetPurchaseOrder->reference,
                'purchase_order_transaction_id' => $moved->id,
                'supplier_code'                 => $orgSupplier->supplier->code,
            ]])])]);
            $moved->update([
                'is_replacement'                               => $purchaseOrderTransaction->is_replacement,
                'is_free_replacement'                          => $purchaseOrderTransaction->is_free_replacement,
                'replacement_of_purchase_order_transaction_id' => $purchaseOrderTransaction->replacement_of_purchase_order_transaction_id,
                'agent_unit_expense' => $isSameSupplier && !$into ? $purchaseOrderTransaction->agent_unit_expense : $moved->agent_unit_expense,
                'data'               => array_merge($moved->data ?? [], ['moved_from' => $trail + [
                    'purchase_order_id'             => $sourcePurchaseOrder->id,
                    'reference'                     => $sourcePurchaseOrder->reference,
                    'purchase_order_transaction_id' => $source->id,
                    'supplier_code'                 => $sourcePurchaseOrder->parent_code,
                ]]),
            ]);

            $sourcePurchaseOrder->refresh();
            $isSourceEmpty   = $sourcePurchaseOrder->purchaseOrderTransactions()->whereIn('state', [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])->doesntExist();
            $depositPaid     = $sourcePurchaseOrder->isDepositPaid();
            $sourceCancelled = $isSourceEmpty && !$depositPaid && $this->cancelWhenEmpty($sourcePurchaseOrder);

            return [
                'source'           => $source->refresh(),
                'moved'            => $moved->refresh(),
                'is_new'           => $isNewPurchaseOrder,
                'source_cancelled' => $sourceCancelled,
                'source_empty'     => $isSourceEmpty,
                'deposit_paid'     => $depositPaid,
            ];
        });

        return $result;
    }

    /**
     * The same lines a cancellation accepts: submitted or confirmed, not on a stock delivery, supplier not making them yet.
     */
    /**
     * @param  bool|null  $isOnDelivery  already known for a batch of lines, looked up when null
     */
    public static function isMovable(PurchaseOrderTransaction $purchaseOrderTransaction, ?bool $isOnDelivery = null): bool
    {
        $purchaseOrder = $purchaseOrderTransaction->purchaseOrder;

        return $purchaseOrder !== null
            && $purchaseOrder->isAgentOrder()
            && in_array($purchaseOrder->state, PurchaseOrderStateEnum::open(), true)
            && in_array($purchaseOrderTransaction->state, [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED], true)
            && !$purchaseOrder->areLinesLockedByProduction()
            && $purchaseOrderTransaction->org_stock_id !== null
            && !($isOnDelivery ?? self::isOnDelivery($purchaseOrderTransaction));
    }

    private static function isOnDelivery(PurchaseOrderTransaction $purchaseOrderTransaction): bool
    {
        return in_array($purchaseOrderTransaction->id, self::idsOnDelivery([$purchaseOrderTransaction->id]), true);
    }

    /**
     * Which of these lines have units on a live stock delivery, in one query.
     *
     * @param  array<int, int>  $purchaseOrderTransactionIds
     * @return array<int, int>
     */
    public static function idsOnDelivery(array $purchaseOrderTransactionIds): array
    {
        if ($purchaseOrderTransactionIds === []) {
            return [];
        }

        return PurchaseOrderTransaction::whereIn('id', $purchaseOrderTransactionIds)
            ->whereExists(fn (Builder $items) => StoreStockDeliveryFromPurchaseOrder::liveDeliveryItemsOfTransaction($items))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function ensureMovable(PurchaseOrder $purchaseOrder, PurchaseOrderTransaction $purchaseOrderTransaction, float $quantity): void
    {
        $purchaseOrderTransaction->setRelation('purchaseOrder', $purchaseOrder);

        $movableQuantity = self::movableQuantities(collect([$purchaseOrderTransaction]))->get($purchaseOrderTransaction->id);

        if ($movableQuantity <= 0) {
            throw ValidationException::withMessages(['purchase_order_transaction' => __('Only items of an open agent order, not received loose at the agent nor in a container already shipped, can be moved')]);
        }

        if ($quantity <= 0 || $quantity > $movableQuantity) {
            throw ValidationException::withMessages(['quantity' => __('Move between 1 and :quantity units', ['quantity' => trimDecimalZeros($movableQuantity)])]);
        }
    }

    /**
     * movableQuantity of many lines, with one query; their purchaseOrder must be loaded.
     *
     * @param Collection<int, PurchaseOrderTransaction> $purchaseOrderTransactions
     *
     * @return Collection<int, float>
     */
    public static function movableQuantities(Collection $purchaseOrderTransactions): Collection
    {
        $linesAtAgent = PurchaseOrderTransaction::whereIn('id', $purchaseOrderTransactions->pluck('id'))
            ->select('purchase_order_transactions.id')
            ->selectSub(self::looseAtAgentQuantity(), 'loose_at_agent')
            ->selectSub(fn (Builder $items) => self::lockedDeliveryItemsOfTransaction($items)->selectRaw('count(*) > 0'), 'is_on_locked_delivery')
            ->get()
            ->keyBy('id');

        return $purchaseOrderTransactions->toBase()->mapWithKeys(fn (PurchaseOrderTransaction $purchaseOrderTransaction) => [
            $purchaseOrderTransaction->id => self::movableQuantity(
                $purchaseOrderTransaction,
                (float) $linesAtAgent->get($purchaseOrderTransaction->id)?->loose_at_agent,
                (bool) $linesAtAgent->get($purchaseOrderTransaction->id)?->is_on_locked_delivery
            ),
        ]);
    }

    /**
     * The units a line of an open agent order can move from its own order, even once production started: all of it but
     * what the agent holds loose in its warehouse. Units in a container in process move with the line and stay in that
     * container; a line in a container past in process does not move. Zero when it can not move.
     */
    public static function movableQuantity(PurchaseOrderTransaction $purchaseOrderTransaction, float $looseAtAgent, bool $isOnLockedDelivery): float
    {
        $purchaseOrder = $purchaseOrderTransaction->purchaseOrder;

        if ($purchaseOrder === null
            || !$purchaseOrder->isAgentOrder()
            || !in_array($purchaseOrder->state, PurchaseOrderStateEnum::open(), true)
            || !in_array($purchaseOrderTransaction->state, [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED], true)
            || $purchaseOrderTransaction->org_stock_id === null
            || $isOnLockedDelivery) {
            return 0.0;
        }

        return max(0.0, round((float) $purchaseOrderTransaction->quantity_ordered - $looseAtAgent, 3));
    }

    /**
     * Units of the line received at the agent and not in a container, correlated to purchase_order_transactions.
     */
    public static function looseAtAgentQuantity(): Builder
    {
        return PackPurchaseOrderTransaction::receivedStocks()
            ->whereColumn('agent_warehouse_stocks.purchase_order_transaction_id', 'purchase_order_transactions.id')
            ->selectRaw('coalesce(sum('.AgentWarehouseStock::heldQuantitySql().'), 0)');
    }

    /**
     * Live container items of the line in a container no longer in process, or run by a partner.
     */
    public static function lockedDeliveryItemsOfTransaction(Builder $items): Builder
    {
        return StoreStockDeliveryFromPurchaseOrder::liveDeliveryItemsOfTransaction($items)
            ->join('stock_deliveries as locked_containers', 'locked_containers.id', 'stock_delivery_items.stock_delivery_id')
            ->where(fn (Builder $containers) => $containers
                ->where('locked_containers.state', '!=', StockDeliveryStateEnum::IN_PROCESS->value)
                ->orWhereNotNull('locked_containers.delivery_note_id'));
    }

    /**
     * The moved units stay in the containers in process they were packed in: those container items now belong to the
     * moved line, split when only part of an item moves, and the order taking the line joins the container. A split
     * takes the units not made yet first, so it only carries the container units it needs beyond those.
     */
    private function carryContainerUnits(PurchaseOrderTransaction $source, PurchaseOrderTransaction $moved, float $quantity, PurchaseOrder $sourcePurchaseOrder, PurchaseOrder $targetPurchaseOrder, bool $leavesContainerUnitsLast = false): void
    {
        $containerItems = StockDeliveryItem::query()
            ->whereRaw("(stock_delivery_items.data->>'purchase_order_transaction_id')::bigint = ?", [$source->id])
            ->whereNotIn('stock_delivery_items.state', [StockDeliveryItemStateEnum::CANCELLED, StockDeliveryItemStateEnum::NOT_RECEIVED])
            ->whereHas('stockDelivery', fn (EloquentBuilder $containers) => $containers
                ->where('state', StockDeliveryStateEnum::IN_PROCESS)
                ->whereNull('delivery_note_id'))
            ->orderBy('stock_delivery_items.id')
            ->lockForUpdate()
            ->get();

        if ($containerItems->isEmpty()) {
            return;
        }

        $movedUnitNet = (float) $moved->quantity_ordered > 0 ? (float) $moved->net_amount / (float) $moved->quantity_ordered : 0.0;
        $unitsToCarry = $leavesContainerUnitsLast
            ? round($quantity - $this->unitsNotAtAgent($source, (float) $containerItems->sum('unit_quantity')), 3)
            : $quantity;
        $containers   = collect();

        foreach ($containerItems as $containerItem) {
            if ($unitsToCarry <= StoreStockDeliveryFromPurchaseOrder::QUANTITY_TOLERANCE) {
                break;
            }

            $itemUnits    = (float) $containerItem->unit_quantity;
            $carriedUnits = min($itemUnits, $unitsToCarry);
            $carriedItem  = $carriedUnits >= $itemUnits - StoreStockDeliveryFromPurchaseOrder::QUANTITY_TOLERANCE
                ? $containerItem
                : $this->splitContainerItem($containerItem, $carriedUnits);
            $netAmount    = round($movedUnitNet * $carriedUnits, 2);

            $carriedItem->update([
                'supplier_product_id'          => $moved->supplier_product_id,
                'historic_supplier_product_id' => $moved->historic_supplier_product_id,
                'org_supplier_product_id'      => $moved->org_supplier_product_id,
                'net_amount'                   => $netAmount,
                'org_net_amount'               => $netAmount * (float) ($carriedItem->org_exchange ?? 1),
                'grp_net_amount'               => $netAmount * (float) ($carriedItem->grp_exchange ?? 1),
                'data'                         => array_merge($carriedItem->data ?? [], ['purchase_order_transaction_id' => $moved->id]),
            ]);

            $unitsToCarry -= $carriedUnits;
            $containers->put($containerItem->stock_delivery_id, $containerItem->stockDelivery);
        }

        $containers->each(function (StockDelivery $container) use ($sourcePurchaseOrder, $targetPurchaseOrder) {
            $container->purchaseOrders()->syncWithoutDetaching([$targetPurchaseOrder->id]);

            if (RemovePurchaseOrderFromStockDelivery::itemsOfPurchaseOrder($container, $sourcePurchaseOrder)
                ->whereNotIn('stock_delivery_items.state', [StockDeliveryItemStateEnum::CANCELLED, StockDeliveryItemStateEnum::NOT_RECEIVED])
                ->doesntExist()) {
                $container->purchaseOrders()->detach($sourcePurchaseOrder->id);
            }

            $container->update(['number_purchase_orders' => $container->purchaseOrders()->count()]);
            StockDeliveriesHydrateItems::run($container);
        });

        PurchaseOrderHydrateDeliveryState::run($sourcePurchaseOrder);
        PurchaseOrderHydrateDeliveryState::run($targetPurchaseOrder);
    }

    private function unitsNotAtAgent(PurchaseOrderTransaction $source, float $unitsInContainers): float
    {
        return max(0.0, self::movableQuantities(collect([$source]))->get($source->id) - $unitsInContainers);
    }

    private function splitContainerItem(StockDeliveryItem $containerItem, float $carriedUnits): StockDeliveryItem
    {
        $itemUnits = (float) $containerItem->unit_quantity;
        $share     = $carriedUnits / $itemUnits;
        $scaled    = fn (string $column, float $part) => $containerItem->{$column} === null ? null : round((float) $containerItem->{$column} * $part, 2);

        $carriedItem                   = $containerItem->replicate();
        $carriedItem->unit_quantity    = $carriedUnits;
        $carriedItem->gross_amount     = $scaled('gross_amount', $share);
        $carriedItem->grp_gross_amount = $scaled('grp_gross_amount', $share);
        $carriedItem->org_gross_amount = $scaled('org_gross_amount', $share);
        $carriedItem->save();

        $keptNetAmount = round((float) $containerItem->net_amount * (1 - $share), 2);
        $containerItem->update([
            'unit_quantity'    => round($itemUnits - $carriedUnits, 3),
            'net_amount'       => $keptNetAmount,
            'org_net_amount'   => $keptNetAmount * (float) ($containerItem->org_exchange ?? 1),
            'grp_net_amount'   => $keptNetAmount * (float) ($containerItem->grp_exchange ?? 1),
            'gross_amount'     => $scaled('gross_amount', 1 - $share),
            'grp_gross_amount' => $scaled('grp_gross_amount', 1 - $share),
            'org_gross_amount' => $scaled('org_gross_amount', 1 - $share),
        ]);

        return $carriedItem;
    }

    /**
     * What each line can still give to another order: the units the agent has not received yet, nothing when the line is
     * on a stock delivery (named, so the person knows which container to take it off), not sent to the supplier yet, or has no SKO.
     *
     * @param Collection<int, PurchaseOrderTransaction> $purchaseOrderTransactions
     *
     * @return Collection<int, array{quantity: float, received_at_agent: float, blocked_reason: string|null, stock_delivery: array{reference: string, slug: string, state_label: string}|null}>
     */
    public static function pullableQuantities(Collection $purchaseOrderTransactions): Collection
    {
        $transactionIds  = $purchaseOrderTransactions->pluck('id')->all();
        $receivedAtAgent = AgentWarehouseStock::whereIn('purchase_order_transaction_id', $transactionIds)
            ->where('quantity', '>', 0)
            ->groupBy('purchase_order_transaction_id')
            ->selectRaw('purchase_order_transaction_id, sum(quantity) as quantity')
            ->pluck('quantity', 'purchase_order_transaction_id');
        $deliveryIdOfTransaction = PurchaseOrderTransaction::whereIn('id', $transactionIds)
            ->select('purchase_order_transactions.id')
            ->selectSub(
                fn (Builder $items) => StoreStockDeliveryFromPurchaseOrder::liveDeliveryItemsOfTransaction($items)
                    ->select('stock_delivery_items.stock_delivery_id')
                    ->orderBy('stock_delivery_items.stock_delivery_id')
                    ->limit(1),
                'stock_delivery_id'
            )
            ->pluck('stock_delivery_id', 'id')
            ->filter();
        $stockDeliveries = StockDelivery::whereIn('id', $deliveryIdOfTransaction->unique()->values()->all())->get(['id', 'reference', 'slug', 'state'])->keyBy('id');

        return $purchaseOrderTransactions->mapWithKeys(function (PurchaseOrderTransaction $purchaseOrderTransaction) use ($receivedAtAgent, $deliveryIdOfTransaction, $stockDeliveries) {
            $stockDelivery = $stockDeliveries->get($deliveryIdOfTransaction->get($purchaseOrderTransaction->id));
            $ordered       = (float) $purchaseOrderTransaction->quantity_ordered;
            $received      = (float) $receivedAtAgent->get($purchaseOrderTransaction->id, 0);
            $blockedReason = match (true) {
                !in_array($purchaseOrderTransaction->state, [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED], true) => __('Only submitted or agreed items can move'),
                $purchaseOrderTransaction->org_stock_id === null => __('This item has no SKO'),
                $deliveryIdOfTransaction->has($purchaseOrderTransaction->id) => $stockDelivery
                    ? __('In container :reference (:state): take it off the container first', ['reference' => $stockDelivery->reference, 'state' => StockDeliveryStateEnum::labels()[$stockDelivery->state->value] ?? $stockDelivery->state->value])
                    : __('On a stock delivery: deal with it there'),
                $received >= $ordered => __('The agent already received all of it'),
                default => null,
            };

            return [$purchaseOrderTransaction->id => [
                'quantity'          => $blockedReason ? 0.0 : round($ordered - $received, 3),
                'received_at_agent' => $received,
                'blocked_reason'    => $blockedReason,
                'stock_delivery'    => $stockDelivery && $blockedReason && $deliveryIdOfTransaction->has($purchaseOrderTransaction->id) ? [
                    'reference'   => $stockDelivery->reference,
                    'slug'        => $stockDelivery->slug,
                    'state_label' => StockDeliveryStateEnum::labels()[$stockDelivery->state->value] ?? $stockDelivery->state->value,
                ] : null,
            ]];
        });
    }

    /**
     * Orders a line can be pulled from into this one: open orders of the same agent and currency, never this one.
     *
     * @return EloquentBuilder<PurchaseOrder>
     */
    public static function purchaseOrdersToPullFromQuery(PurchaseOrder $intoPurchaseOrder): EloquentBuilder
    {
        return PurchaseOrder::query()
            ->where('organisation_id', $intoPurchaseOrder->organisation_id)
            ->whereKeyNot($intoPurchaseOrder->id)
            ->where('parent_type', 'OrgSupplier')
            ->where('agent_id', $intoPurchaseOrder->agent_id)
            ->where('currency_id', $intoPurchaseOrder->currency_id)
            ->whereIn('state', PurchaseOrderStateEnum::open());
    }

    public static function canPullInto(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->isAgentOrder() && in_array($purchaseOrder->state, PurchaseOrderStateEnum::live(), true);
    }

    private function ensurePullable(PurchaseOrder $sourcePurchaseOrder, PurchaseOrderTransaction $purchaseOrderTransaction, float $quantity, PurchaseOrder $intoPurchaseOrder): void
    {
        if (!self::canPullInto($intoPurchaseOrder)) {
            throw ValidationException::withMessages(['purchase_order' => __(':reference can no longer take items', ['reference' => $intoPurchaseOrder->reference])]);
        }

        if (!self::purchaseOrdersToPullFromQuery($intoPurchaseOrder)->whereKey($sourcePurchaseOrder->id)->exists()) {
            throw ValidationException::withMessages(['source_purchase_order_id' => __('Choose an open order of the same agent in :currency', ['currency' => $intoPurchaseOrder->currency?->code])]);
        }

        $pullable = self::pullableQuantities(collect([$purchaseOrderTransaction]))->get($purchaseOrderTransaction->id);

        if ($pullable['blocked_reason']) {
            throw ValidationException::withMessages(['purchase_order_transaction' => $pullable['blocked_reason']]);
        }

        if ($quantity <= 0 || $quantity > $pullable['quantity']) {
            throw ValidationException::withMessages(['quantity' => __('Move between 1 and :quantity units', ['quantity' => trimDecimalZeros($pullable['quantity'])])]);
        }
    }

    private function targetOrgSupplier(PurchaseOrder $purchaseOrder, int $orgSupplierId): OrgSupplier
    {
        $orgSupplier = OrgSupplier::where('organisation_id', $purchaseOrder->organisation_id)->find($orgSupplierId);

        if (!$orgSupplier || ($orgSupplier->id !== $purchaseOrder->parent_id && $orgSupplier->orgAgent?->agent_id !== $purchaseOrder->agent_id)) {
            throw ValidationException::withMessages(['org_supplier_id' => __('Choose a supplier of the same agent')]);
        }

        return $orgSupplier;
    }

    public static function orgSupplierProductOfStock(OrgSupplier $orgSupplier, int $orgStockId): ?OrgSupplierProduct
    {
        return OrgSupplierProduct::where('org_supplier_id', $orgSupplier->id)
            ->where('state', OrgSupplierProductStateEnum::ACTIVE)
            ->where('is_available', true)
            ->whereExists(fn (Builder $query) => $query->from('org_stock_has_org_supplier_products')
                ->whereColumn('org_stock_has_org_supplier_products.org_supplier_product_id', 'org_supplier_products.id')
                ->where('org_stock_has_org_supplier_products.org_stock_id', $orgStockId))
            ->orderBy('id')
            ->first();
    }

    /**
     * The active, available supplier products of these suppliers for these SKOs, oldest first, each with the org_stock_id it
     * is for: read only, the joined org_stock_id is not a column of the product.
     *
     * @param array<int> $orgSupplierIds
     * @param array<int> $orgStockIds
     *
     * @return Collection<int, OrgSupplierProduct>
     */
    public static function orgSupplierProductsOfStocks(array $orgSupplierIds, array $orgStockIds): Collection
    {
        return OrgSupplierProduct::query()
            ->select('org_supplier_products.*', 'org_stock_has_org_supplier_products.org_stock_id')
            ->join('org_stock_has_org_supplier_products', 'org_stock_has_org_supplier_products.org_supplier_product_id', '=', 'org_supplier_products.id')
            ->whereIn('org_supplier_products.org_supplier_id', $orgSupplierIds)
            ->whereIn('org_stock_has_org_supplier_products.org_stock_id', $orgStockIds)
            ->where('org_supplier_products.state', OrgSupplierProductStateEnum::ACTIVE)
            ->where('org_supplier_products.is_available', true)
            ->with('supplierProduct')
            ->orderBy('org_supplier_products.id')
            ->get()
            ->concat(static::unlinkedOrgSupplierProductsOfStocksQuery($orgSupplierIds, $orgStockIds)->with('supplierProduct')->get())
            ->values();
    }

    /**
     * A supplier product created for the SKO of one organisation is mirrored to every organisation of the supplier, but
     * only that organisation's SKO is linked (KM DMI-10, linked in AW only, so moving an SK line to KM tried to create it
     * again and failed on the taken code). Such a product, with no SKO in its organisation, is taken for the SKO of the
     * stock it is linked to at group level.
     *
     * @param array<int> $orgSupplierIds
     * @param array<int> $orgStockIds
     *
     * @return EloquentBuilder<OrgSupplierProduct>
     */
    public static function unlinkedOrgSupplierProductsOfStocksQuery(array $orgSupplierIds, array $orgStockIds): EloquentBuilder
    {
        return OrgSupplierProduct::query()
            ->select('org_supplier_products.*', 'org_stocks.id as org_stock_id')
            ->join('stock_has_supplier_products', 'stock_has_supplier_products.supplier_product_id', '=', 'org_supplier_products.supplier_product_id')
            ->join('org_stocks', fn ($join) => $join->on('org_stocks.stock_id', '=', 'stock_has_supplier_products.stock_id')
                ->on('org_stocks.organisation_id', '=', 'org_supplier_products.organisation_id'))
            ->whereIn('org_supplier_products.org_supplier_id', $orgSupplierIds)
            ->whereIn('org_stocks.id', $orgStockIds)
            ->where('org_supplier_products.state', OrgSupplierProductStateEnum::ACTIVE)
            ->where('org_supplier_products.is_available', true)
            ->whereNotExists(fn (Builder $query) => $query->from('org_stock_has_org_supplier_products')
                ->whereColumn('org_stock_has_org_supplier_products.org_supplier_product_id', 'org_supplier_products.id'))
            ->orderBy('org_supplier_products.id');
    }

    public static function linkUnlinkedOrgSupplierProductOfStock(OrgSupplier $orgSupplier, OrgStock $orgStock): ?OrgSupplierProduct
    {
        $orgSupplierProduct = static::unlinkedOrgSupplierProductsOfStocksQuery([$orgSupplier->id], [$orgStock->id])->first();

        if (!$orgSupplierProduct) {
            return null;
        }

        $orgSupplierProduct = OrgSupplierProduct::find($orgSupplierProduct->id);
        AttachOrgSupplierProductToOrgStock::make()->action($orgStock, $orgSupplierProduct);

        return $orgSupplierProduct;
    }

    /**
     * The supplier's order of the same agent order that can still take lines: one an earlier move from the source order
     * created, or on legacy split orders the supplier's order with the same agent order number. An unrelated open order
     * of that supplier (another container, PPD-AWIndo-132-SK for a line of SET-AWIndo-134-SK) never takes the line.
     */
    public function openPurchaseOrderOf(OrgSupplier $orgSupplier, PurchaseOrder $sourcePurchaseOrder, ?Collection $purchaseOrdersTakingMovedLines = null): ?PurchaseOrder
    {
        $movedLinesReference = mb_strtolower($orgSupplier->id === $sourcePurchaseOrder->parent_id
            ? $sourcePurchaseOrder->reference
            : $this->stemReferenceForMovedLines($sourcePurchaseOrder, $orgSupplier));
        $agentOrderReference = $sourcePurchaseOrder->agent_order_reference ? mb_strtolower($sourcePurchaseOrder->agent_order_reference) : null;

        return ($purchaseOrdersTakingMovedLines ?? $this->purchaseOrdersTakingMovedLines($orgSupplier, $sourcePurchaseOrder))
            ->first(function (PurchaseOrder $purchaseOrder) use ($movedLinesReference, $agentOrderReference) {
                $reference = mb_strtolower($purchaseOrder->reference);

                return $reference === $movedLinesReference
                    || preg_match('/^'.preg_quote($movedLinesReference, '/').'-\d+$/', $reference) === 1
                    || ($agentOrderReference !== null && mb_strtolower((string) $purchaseOrder->agent_order_reference) === $agentOrderReference);
            });
    }

    /**
     * @return Collection<int, PurchaseOrder>
     */
    public function purchaseOrdersTakingMovedLines(OrgSupplier $orgSupplier, PurchaseOrder $sourcePurchaseOrder): Collection
    {
        return $this->purchaseOrdersTakingMovedLinesQuery($sourcePurchaseOrder)->where('parent_id', $orgSupplier->id)->get()->toBase();
    }

    /**
     * Supplier orders that can still take lines: in process, submitted or agreed whatever the source order's state, same
     * agent and currency, not in production, on no container past in process nor run by a partner, never the source order. Any of them takes the line
     * when the user types its reference, and the line takes that order's state.
     *
     * @return EloquentBuilder<PurchaseOrder>
     */
    public function purchaseOrdersTakingMovedLinesQuery(PurchaseOrder $sourcePurchaseOrder): EloquentBuilder
    {
        return PurchaseOrder::query()
            ->where('organisation_id', $sourcePurchaseOrder->organisation_id)
            ->whereKeyNot($sourcePurchaseOrder->id)
            ->where('parent_type', 'OrgSupplier')
            ->whereIn('state', self::statesTakingMovedLines())
            ->where('agent_id', $sourcePurchaseOrder->agent_id)
            ->where('currency_id', $sourcePurchaseOrder->currency_id)
            ->whereNull('production_started_at')
            ->whereNull('sample_approved_at')
            ->whereNull('produced_at')
            ->whereDoesntHave('stockDeliveries', fn (EloquentBuilder $deliveries) => $deliveries
                ->where('stock_deliveries.state', '!=', StockDeliveryStateEnum::CANCELLED)
                ->where(fn (EloquentBuilder $lockedDeliveries) => $lockedDeliveries
                    ->where('stock_deliveries.state', '!=', StockDeliveryStateEnum::IN_PROCESS)
                    ->orWhereNotNull('stock_deliveries.delivery_note_id')))
            ->orderBy('id');
    }

    /**
     * @return array<int, PurchaseOrderStateEnum>
     */
    public static function statesTakingMovedLines(): array
    {
        return [PurchaseOrderStateEnum::IN_PROCESS, PurchaseOrderStateEnum::SUBMITTED, PurchaseOrderStateEnum::CONFIRMED];
    }

    /**
     * The order the user named: one of the supplier's orders that can take the line, or null for a new order with that
     * reference. A reference any other order of the organisation already has is refused.
     */
    private function purchaseOrderNamed(OrgSupplier $orgSupplier, PurchaseOrder $sourcePurchaseOrder, string $reference): ?PurchaseOrder
    {
        $lowerReference = mb_strtolower($reference);
        $openOrder      = $this->purchaseOrdersTakingMovedLinesQuery($sourcePurchaseOrder)
            ->where('parent_id', $orgSupplier->id)
            ->whereRaw('lower(reference) = ?', [$lowerReference])
            ->first();

        if ($openOrder) {
            return $openOrder;
        }

        if ($lowerReference === mb_strtolower($sourcePurchaseOrder->reference)) {
            throw ValidationException::withMessages(['reference' => __('The items are already on :reference: type the name of another order', ['reference' => $reference])]);
        }

        if (PurchaseOrder::where('organisation_id', $sourcePurchaseOrder->organisation_id)->whereRaw('lower(reference) = ?', [$lowerReference])->exists()) {
            throw ValidationException::withMessages(['reference' => __(':reference is already used by an order that can not take this line: type another name', ['reference' => $reference])]);
        }

        return null;
    }

    /**
     * The source reference with the new supplier's code, the way buyers split agent orders by hand (AWChina-94-SK-KEL):
     * a line already moved once swaps the previous supplier's code instead of stacking codes. Lines staying with the same
     * supplier get the source reference with the next free number (SET-AWIndo-134-2, then SET-AWIndo-134-3 also from -2).
     *
     * @param Collection<int, string>|null $takenReferences lower case references starting with the source's, to name many suppliers with one query
     */
    public function referenceForMovedLines(PurchaseOrder $sourcePurchaseOrder, OrgSupplier $orgSupplier, ?Collection $takenReferences = null): string
    {
        $isSameSupplier  = $orgSupplier->id === $sourcePurchaseOrder->parent_id;
        $stemReference   = $this->stemReferenceForMovedLines($sourcePurchaseOrder, $orgSupplier);
        $takenReferences = ($takenReferences ?? $this->takenReferencesForMovedLines($sourcePurchaseOrder))->flip();

        $copy      = $isSameSupplier ? 2 : 1;
        $reference = $isSameSupplier ? $stemReference.'-'.$copy : $stemReference;
        while ($takenReferences->has(mb_strtolower($reference))) {
            $copy++;
            $reference = $stemReference.'-'.$copy;
        }

        return $reference;
    }

    private function stemReferenceForMovedLines(PurchaseOrder $sourcePurchaseOrder, OrgSupplier $orgSupplier): string
    {
        return $orgSupplier->id === $sourcePurchaseOrder->parent_id
            ? $this->unnumberedReference($sourcePurchaseOrder)
            : $this->baseReferenceForMovedLines($sourcePurchaseOrder).'-'.$orgSupplier->supplier->code;
    }

    /**
     * @return Collection<int, string>
     */
    public function takenReferencesForMovedLines(PurchaseOrder $sourcePurchaseOrder): Collection
    {
        $prefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($this->baseReferenceForMovedLines($sourcePurchaseOrder))).'-%';

        return PurchaseOrder::where('organisation_id', $sourcePurchaseOrder->organisation_id)
            ->whereRaw('lower(reference) like ?', [$prefix])
            ->pluck('reference')
            ->map(fn (string $reference) => mb_strtolower($reference))
            ->values();
    }

    private function baseReferenceForMovedLines(PurchaseOrder $sourcePurchaseOrder): string
    {
        $sourceParentCode = (string) $sourcePurchaseOrder->parent_code;
        $sourceReference  = $this->unnumberedReference($sourcePurchaseOrder);

        return $sourceParentCode !== ''
            ? preg_replace('/-'.preg_quote($sourceParentCode, '/').'$/i', '', $sourceReference)
            : $sourceReference;
    }

    /**
     * The reference without its copy number: AWChina-285-SK-YWDY for AWChina-285-SK-YWDY-2. A number is a copy number only
     * on an order split off from the one without it, or after the supplier's code when that order exists: KBrass-KBrass-05
     * and SK-David-NewOrder-MS-2026 end with a number of their own.
     */
    private function unnumberedReference(PurchaseOrder $purchaseOrder): string
    {
        $reference = $purchaseOrder->reference;

        return $this->unnumberedReferences["$purchaseOrder->id:$reference"] ??= $this->resolveUnnumberedReference($purchaseOrder, $reference);
    }

    private function resolveUnnumberedReference(PurchaseOrder $purchaseOrder, string $reference): string
    {
        if (!preg_match('/^(.+)-([2-9]|[1-9]\d+)$/', $reference, $matches)) {
            return $reference;
        }

        $unnumbered = $matches[1];
        $splitFrom  = Arr::get($purchaseOrder->data, 'split_from', []);

        if (Arr::get($splitFrom, 'kind') === SplitPurchaseOrderTransactionsToBabyPurchaseOrder::KIND
            && in_array(mb_strtolower($unnumbered), array_map('mb_strtolower', array_filter([Arr::get($splitFrom, 'reference'), Arr::get($splitFrom, 'parent_reference')])), true)) {
            return $unnumbered;
        }

        $parentCode = (string) $purchaseOrder->parent_code;
        $isCopy     = $parentCode !== ''
            && str_ends_with(mb_strtolower($unnumbered), '-'.mb_strtolower($parentCode))
            && PurchaseOrder::withTrashed()
                ->where('organisation_id', $purchaseOrder->organisation_id)
                ->whereRaw('lower(reference) = ?', [mb_strtolower($unnumbered)])
                ->exists();

        return $isCopy ? $unnumbered : $reference;
    }

    /**
     * An order left with nothing to buy is cancelled, unless money was paid on it: then it stays open for the buyer to recover it.
     */
    private function cancelWhenEmpty(PurchaseOrder $purchaseOrder): bool
    {
        if (!in_array($purchaseOrder->state, PurchaseOrderStateEnum::open(), true)
            || $purchaseOrder->stockDeliveries()->where('stock_deliveries.state', '!=', StockDeliveryStateEnum::CANCELLED)->exists()) {
            return false;
        }

        UpdatePurchaseOrderStateToCancelled::make()->handle($purchaseOrder, source: UpdatePurchaseOrderStateToCancelled::SOURCE_MOVED);

        return true;
    }

    public function rules(): array
    {
        return [
            'org_supplier_id'  => ['required', 'integer'],
            'quantity'         => ['required', 'numeric', 'gt:0'],
            'reference'        => ['sometimes', 'nullable', 'string', 'max:64'],
            'code'             => ['sometimes', 'nullable', 'string', 'max:64'],
            'name'             => ['sometimes', 'nullable', 'string', 'max:255'],
            'cost'             => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'units_per_carton' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
        ];
    }

    public function action(PurchaseOrderTransaction $purchaseOrderTransaction, array $modelData, ?User $user = null): array
    {
        $this->asAction = true;
        $this->initialisation($purchaseOrderTransaction->organisation, $modelData);

        return $this->handle($purchaseOrderTransaction, $this->validatedData, $user);
    }

    public function asController(PurchaseOrder $purchaseOrder, PurchaseOrderTransaction $purchaseOrderTransaction, ActionRequest $request): RedirectResponse
    {
        abort_unless($purchaseOrderTransaction->purchase_order_id === $purchaseOrder->id, 404);
        $this->initialisation($purchaseOrderTransaction->organisation, $request);

        $result = $this->handle($purchaseOrderTransaction, $this->validatedData, $request->user());
        self::notifyBuyer($purchaseOrder, $request->user(), [$result]);

        return back();
    }

    /**
     * One message to the buyer for lines moved together to the same supplier order.
     *
     * @param array<int, array{source: PurchaseOrderTransaction, moved: PurchaseOrderTransaction, is_new: bool, source_cancelled: bool, source_empty: bool, deposit_paid: bool}> $results
     */
    public static function notifyBuyer(PurchaseOrder $purchaseOrder, User $user, array $results, bool $isSplit = false): void
    {
        $lastResult  = end($results);
        $targetOrder = $lastResult['moved']->purchaseOrder;
        $currency    = $targetOrder->currency?->code;
        $movedLines  = collect($results)->map(fn (array $result) => __(':quantity units of :code', [
            'quantity' => trimDecimalZeros($result['moved']->quantity_ordered),
            'code'     => $result['moved']->supplierProduct?->code ?? $result['moved']->orgStock?->code,
        ]))->implode(', ');

        NotifyBuyerOfAgentStageChange::run($purchaseOrder, $user, fn () => implode(' ', array_filter([
            match (true) {
                $isSplit => __('the agent split :lines off to :reference (:supplier), the supplier can not make them with this order.', [
                    'lines'     => $movedLines,
                    'reference' => $targetOrder->reference,
                    'supplier'  => $targetOrder->parent_name,
                ]),
                $targetOrder->parent_id === $purchaseOrder->parent_id => __('the agent moved :lines to :reference, another order of the same supplier.', [
                    'lines'     => $movedLines,
                    'reference' => $targetOrder->reference,
                ]),
                default => __('the agent moved :lines to :supplier (:reference), the supplier can not make them.', [
                    'lines'     => $movedLines,
                    'supplier'  => $targetOrder->parent_name,
                    'reference' => $targetOrder->reference,
                ]),
            },
            ...collect($results)->filter(fn (array $result) => $result['moved']->price_query_state)->map(fn (array $result) => __('New supplier price of :code :new, was :old: answer it on :reference.', [
                'code'      => $result['moved']->supplierProduct?->code ?? $result['moved']->orgStock?->code,
                'new'       => trimDecimalZeros($result['moved']->price_query_unit_cost).' '.$currency,
                'old'       => trimDecimalZeros($result['moved']->price_query_previous_unit_cost).' '.$currency,
                'reference' => $targetOrder->reference,
            ]))->values()->all(),
            $lastResult['source_cancelled'] ? __('This order had nothing left and was cancelled.') : null,
            $lastResult['source_empty'] && $lastResult['deposit_paid']
                ? __('This order has nothing left but a deposit was paid on it: recover it before cancelling the order.') : null,
        ])));
    }
}
