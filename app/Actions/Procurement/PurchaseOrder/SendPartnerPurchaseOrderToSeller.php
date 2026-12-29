<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 30 Sep 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\Masters\MasterAsset\GetPartnerAgreedUnitPrice;
use App\Actions\Ordering\Order\CalculateOrderDiscounts;
use App\Actions\Procurement\OrgPartner\GetPartnerBuyingPriceFactor;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateCategoriesData;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateDiscretionaryOffersData;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateTransactions;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Procurement\OrgPartner\GetPartnerLandedCost;
use App\Actions\Procurement\OrgPartner\GetPartnerSellingProduct;
use App\Actions\Procurement\PartnerShoppingListItem\EnsurePartnerOrderPackedInMatches;
use App\Actions\Production\PartnerShippingList\CherryPickPartnerShoppingListItems;
use App\Actions\Production\PartnerShippingList\SendPartnerOrderToWarehouse;
use App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use App\Models\Catalogue\Product;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Catalogue\Shop;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A purchase order to a partner that takes them (any partner but a hub, and a basket_as_order hub
 * such as ES, whose basket submits come this way, INI-641) becomes an order in the
 * partner's shop: what the partner makes and has not got in stock goes on its To Produce list, the
 * order is sent to the partner's warehouse at once, the delivery note makes the stock delivery here,
 * and the partner's invoice costs it when it is dispatched.
 */
class SendPartnerPurchaseOrderToSeller
{
    use AsAction;

    /** @var array<string, Product|null> */
    private array $sellingProducts = [];

    public static function appliesTo(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->parent instanceof OrgPartner
            && $purchaseOrder->parent->partner->takesPartnerPurchaseOrders();
    }

    /**
     * @return array<int, string>
     */
    public function problems(PurchaseOrder $purchaseOrder): array
    {
        return array_column($this->detailedProblems($purchaseOrder), 'message');
    }

    /**
     * What stops the purchase order from being submitted, with what the user can do about each:
     * the packing pages they are allowed to edit, and the SKO a task for somebody else is about.
     *
     * @return array<int, array{message: string, org_stock_id: int|null, fixes: array<int, array{label: string, route: array{name: string, parameters: array<string, string>}}>, task: array{subject: string, description: string}}>
     */
    public function submitProblems(PurchaseOrder $purchaseOrder, User $user): array
    {
        /** @var OrgPartner $orgPartner */
        $orgPartner = $purchaseOrder->parent;

        return array_map(fn (array $problem) => [
            'message'      => $problem['message'],
            'org_stock_id' => $problem['org_stock_id'],
            'fixes'        => $problem['packing'] ? array_values(array_filter([
                $this->packingFix($user, $orgPartner->organisation, $problem['packing']->buyer_slug),
                $this->packingFix($user, $orgPartner->partner, $problem['packing']->seller_slug),
            ])) : [],
            'task'         => [
                'subject'     => Str::limit($problem['message'], 250),
                'description' => __(':reference cannot be submitted to :partner until this is corrected.', ['reference' => $purchaseOrder->reference, 'partner' => $orgPartner->partner->name]),
            ],
        ], $this->detailedProblems($purchaseOrder));
    }

    /**
     * @return array{label: string, route: array{name: string, parameters: array<string, string>}}|null
     */
    private function packingFix(User $user, Organisation $organisation, string $orgStockSlug): ?array
    {
        $warehouse = $organisation->warehouses()->orderBy('id')->first();
        if (!$warehouse || !$user->authTo(WarehousePermissionsEnum::getStockEditPermissionNames($organisation))) {
            return null;
        }

        return [
            'label' => __('Change packing at :organisation', ['organisation' => $organisation->name]),
            'route' => [
                'name'       => 'grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.composition',
                'parameters' => [
                    'organisation' => $organisation->slug,
                    'warehouse'    => $warehouse->slug,
                    'orgStock'     => $orgStockSlug,
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{message: string, org_stock_id: int|null, packing: object|null}>
     */
    private function detailedProblems(PurchaseOrder $purchaseOrder): array
    {
        /** @var OrgPartner $orgPartner */
        $orgPartner = $purchaseOrder->parent;
        $partner    = $orgPartner->partner;
        $problem    = fn (string $message, ?int $orgStockId = null, ?object $packing = null) => ['message' => $message, 'org_stock_id' => $orgStockId, 'packing' => $packing];

        $shop = Shop::find(Arr::get($partner->settings, 'procurement.shop_id'));
        if (!$shop) {
            return [$problem(__(':partner has no shop set up to sell to the other companies', ['partner' => $partner->name]))];
        }
        if (!$orgPartner->organisation->address) {
            return [$problem(__(':organisation has no address, :partner cannot deliver to it', ['organisation' => $orgPartner->organisation->name, 'partner' => $partner->name]))];
        }

        $transactions = $this->transactions($purchaseOrder);
        $problems     = [];
        foreach ($transactions as $transaction) {
            if (!$this->sellingProduct($orgPartner, $transaction->stock_id, $shop->id)) {
                $problems[] = $problem(__(':partner does not sell :code', ['partner' => $partner->name, 'code' => $transaction->orgStock->code]), $transaction->org_stock_id);
            }
        }

        $packedInMatches = EnsurePartnerOrderPackedInMatches::make();
        foreach ($packedInMatches->mismatchedRows($orgPartner, $transactions->pluck('stock_id')->unique()->all()) as $row) {
            $problems[] = $problem($packedInMatches->mismatchMessage($orgPartner, $row), $row->buyer_id, $row);
        }

        return $problems;
    }

    /**
     * Runs in short steps that each commit, so no lock on shop or group wide rows is held while
     * hundreds of lines are added, and a retry carries on from the step that failed: the order is
     * created, then all its lines are added at once, then it goes to the warehouse and the purchase
     * order is confirmed. A lock per purchase order keeps a retry from running alongside a slow run.
     *
     * @throws \Throwable
     */
    public function handle(PurchaseOrder $purchaseOrder): ?Order
    {
        return Cache::lock("send-partner-purchase-order:$purchaseOrder->id", 900)
            ->block(900, fn () => $this->send($purchaseOrder));
    }

    /**
     * @throws \Throwable
     */
    private function send(PurchaseOrder $purchaseOrder): ?Order
    {
        $purchaseOrder->refresh();
        if ($purchaseOrder->state !== PurchaseOrderStateEnum::SUBMITTED) {
            return null;
        }

        /** @var OrgPartner $orgPartner */
        $orgPartner = $purchaseOrder->parent;
        $shop       = Shop::find(Arr::get($orgPartner->partner->settings, 'procurement.shop_id'));

        $order = Order::find(data_get($purchaseOrder->data, 'seller_order_id'));
        if (!$order || ($order->state === OrderStateEnum::CREATING && !$order->transactions()->exists())) {
            if ($this->problems($purchaseOrder)) {
                UpdatePurchaseOrderStateToInProcess::make()->action($purchaseOrder);

                return null;
            }

            $order ??= $this->storeOrder($purchaseOrder, $orgPartner, $shop);
            $this->addLines($purchaseOrder, $orgPartner, $shop, $order);
        }

        $order->refresh();
        if ($order->state === OrderStateEnum::CREATING) {
            DB::transaction(function () use ($order) {
                StoreToProduceItemsFromOrder::make()->handle($order, fromPartnerPurchaseOrder: true);
                SendPartnerOrderToWarehouse::make()->action($order);
            });
        }

        DB::transaction(function () use ($purchaseOrder, $order) {
            $stockDelivery = StockDelivery::whereIn('delivery_note_id', $order->deliveryNotes()->select('delivery_notes.id'))->first();
            if (!$stockDelivery) {
                throw new \RuntimeException("Seller order $order->id for $purchaseOrder->reference has no stock delivery");
            }
            if (!$stockDelivery->purchaseOrders()->whereKey($purchaseOrder->id)->exists()) {
                $stockDelivery->purchaseOrders()->attach($purchaseOrder->id);
                $stockDelivery->update(['number_purchase_orders' => 1]);
            }

            UpdatePurchaseOrderStateToConfirmed::make()->action($purchaseOrder->refresh());
        });

        return $order->refresh();
    }

    /**
     * A purchase order the partner never got goes back to in process, so staff see it was not sent
     * and Submit carries on from the partner order already started, instead of it sitting as submitted.
     */
    public function jobFailed(\Throwable $e, PurchaseOrder $purchaseOrder): void
    {
        $purchaseOrder->refresh();
        if ($purchaseOrder->state === PurchaseOrderStateEnum::SUBMITTED) {
            UpdatePurchaseOrderStateToInProcess::make()->action($purchaseOrder);
        }
    }

    private function addLines(PurchaseOrder $purchaseOrder, OrgPartner $orgPartner, Shop $shop, Order $order): void
    {
        DB::transaction(function () use ($purchaseOrder, $orgPartner, $shop, $order) {
            $order = Order::lockForUpdate()->find($order->id);
            if ($order->transactions()->exists()) {
                return;
            }

            $landedCostLines = [];
            $orderLines      = [];
            $hubDiscounted   = [];
            $fromHub         = $orgPartner->partner->is_manufacturing_hub;
            foreach ($this->transactions($purchaseOrder) as $transaction) {
                $product        = $this->sellingProduct($orgPartner, $transaction->stock_id, $shop->id);
                $sellerOrgStock = GetPartnerSellingProduct::make()->soldOrgStock($product);
                $isOutOfBundle  = GetPartnerSellingProduct::make()->isOutOfBundle($product);
                $unitsPerItem   = (float) $product->pivot->quantity * (float) ($sellerOrgStock?->packed_in ?: 1);
                $quantity       = round((float) $transaction->quantity_ordered / $unitsPerItem, 6);
                $agreedPrice    = $fromHub ? GetPartnerAgreedUnitPrice::run($product, $orgPartner) : null;
                if ($isOutOfBundle) {
                    $agreedPrice = $this->outOfBundlePrice($orgPartner, $product, $agreedPrice);
                }
                $amount         = round($quantity * ($agreedPrice ?? (float) $product->price), 2);

                $orderTransaction = StoreTransaction::make()->action($order, $product->historicAsset, [
                    'quantity_ordered'  => $quantity,
                    'gross_amount'      => $amount,
                    'net_amount'        => $amount,
                    'agreed_unit_price' => $agreedPrice,
                    'data'              => $isOutOfBundle ? ['only_org_stock_id' => $sellerOrgStock->id] : [],
                ], strict: false);
                $orderLines[$transaction->id] = $orderTransaction->id;
                if ($fromHub && $agreedPrice === null) {
                    $hubDiscounted[] = $orderTransaction->id;
                }

                if ($sellerOrgStock && !$isOutOfBundle && (float) $product->price > 0) {
                    $landedCostLines[$orderTransaction->id] = [$sellerOrgStock->id, (float) $product->pivot->quantity / (float) $product->price];
                }
            }

            $order->refresh();
            OrderHydrateCategoriesData::run($order);
            CalculateOrderTotalAmounts::run($order);
            OrderHydrateTransactions::run($order);

            if (GetPartnerLandedCost::appliesTo($orgPartner)) {
                $this->discountToLandedCost($order, $landedCostLines);
            } elseif ($hubDiscounted) {
                $this->discountAsHubPartner($order, $orgPartner, $hubDiscounted);
            }

            $this->matchPurchaseOrderToSellerOrder($purchaseOrder, $order, $orderLines);

            $order->update(['at_gate_at' => now()]);
        });
    }

    /**
     * What the partner pays per product when it buys one SKO out of it: the SKO's landed cost, or from a hub its
     * share of the price the partner pays for the whole product.
     */
    private function outOfBundlePrice(OrgPartner $orgPartner, Product $product, ?float $agreedPrice): float
    {
        $sellerOrgStockId = (int) $product->pivot->org_stock_id;
        $landedCost       = GetPartnerLandedCost::appliesTo($orgPartner) ? (GetPartnerLandedCost::run([$sellerOrgStockId])[$sellerOrgStockId] ?? null) : null;
        if ($landedCost !== null) {
            return round($landedCost * (float) $product->pivot->quantity, 2);
        }

        $productPrice = $agreedPrice ?? (float) $product->price * GetPartnerBuyingPriceFactor::run($orgPartner);

        return round($productPrice * GetPartnerSellingProduct::make()->priceShare($product), 2);
    }

    /**
     * The seller invoices its order, so once it is priced each purchase order line takes the amount
     * the seller charges for it, and the purchase order total is what will be paid.
     *
     * @param  array<int, int>  $orderLines  purchase order transaction id => seller order transaction id
     */
    private function matchPurchaseOrderToSellerOrder(PurchaseOrder $purchaseOrder, Order $order, array $orderLines): void
    {
        if ($order->currency_id !== $purchaseOrder->currency_id) {
            return;
        }

        $sellerNetAmounts = Transaction::whereIn('id', $orderLines)->pluck('net_amount', 'id');
        foreach ($this->transactions($purchaseOrder) as $transaction) {
            $netAmount = $sellerNetAmounts[$orderLines[$transaction->id] ?? null] ?? null;
            if ($netAmount === null || (float) $transaction->quantity_ordered <= 0) {
                continue;
            }

            $transaction->update([
                'net_amount' => $netAmount,
                'unit_cost'  => round((float) $netAmount / (float) $transaction->quantity_ordered, 6),
            ]);
        }

        CalculatePurchaseOrderTotalAmounts::make()->handle($purchaseOrder);
    }

    private function sellingProduct(OrgPartner $orgPartner, int $stockId, int $shopId): ?Product
    {
        $key = "$orgPartner->id:$stockId:$shopId";
        if (!array_key_exists($key, $this->sellingProducts)) {
            $this->sellingProducts[$key] = GetPartnerSellingProduct::run($orgPartner, $stockId, [$shopId]);
        }

        return $this->sellingProducts[$key];
    }

    /**
     * Committed on its own like any basket, together with the link on the purchase order, so the shop
     * wide counters it bumps are not held locked while the lines are added.
     */
    private function storeOrder(PurchaseOrder $purchaseOrder, OrgPartner $orgPartner, Shop $shop): Order
    {
        $cherryPick = CherryPickPartnerShoppingListItems::make();
        $customer   = $cherryPick->resolveIntercompanyCustomer($orgPartner, $shop);

        return DB::transaction(function () use ($purchaseOrder, $customer, $cherryPick) {
            $order = StoreOrder::make()->action($customer, [
                'sales_channel_id'   => $cherryPick->intercompanySalesChannel($customer->group_id)->id,
                'customer_reference' => $purchaseOrder->reference,
            ]);

            $purchaseOrder->update(['data' => array_merge($purchaseOrder->data ?? [], ['seller_order_id' => $order->id])]);

            return $order;
        });
    }

    /**
     * The line keeps the product's list price as gross, so the historic asset, sales and invoices stay
     * as for any order, and a discretionary discount takes it down to what the stock cost the seller.
     *
     * @param  array<int, array{0: int, 1: float}>  $landedCostLines  order transaction id => [seller org stock id, SKOs per unit of list price]
     */
    private function discountToLandedCost(Order $order, array $landedCostLines): void
    {
        $landedCosts = GetPartnerLandedCost::run(array_unique(array_column($landedCostLines, 0)));

        foreach ($landedCostLines as $transactionId => [$sellerOrgStockId, $skosPerPrice]) {
            if (!isset($landedCosts[$sellerOrgStockId])) {
                continue;
            }

            Transaction::where('id', $transactionId)->update([
                'discretionary_offer'       => round(max(0.0, min(1.0, 1 - $landedCosts[$sellerOrgStockId] * $skosPerPrice)), 4),
                'discretionary_offer_label' => __('Intercompany at landed cost'),
            ]);
        }

        OrderHydrateDiscretionaryOffersData::run($order);
        CalculateOrderDiscounts::run($order->refresh());
    }

    /**
     * A hub prices what it sells to a partner as its basket orders do (CherryPickPartnerShoppingListItems):
     * the agreed price when there is one, otherwise the list price less the intercompany partner discount.
     *
     * @param  array<int, int>  $transactionIds
     */
    private function discountAsHubPartner(Order $order, OrgPartner $orgPartner, array $transactionIds): void
    {
        Transaction::whereIn('id', $transactionIds)->update([
            'discretionary_offer'       => GetPartnerBuyingPriceFactor::hubPartnerDiscount($orgPartner->partner),
            'discretionary_offer_label' => __('Intercompany partner discount'),
        ]);

        OrderHydrateDiscretionaryOffersData::run($order);
        CalculateOrderDiscounts::run($order->refresh());
    }

    private function transactions(PurchaseOrder $purchaseOrder): \Illuminate\Database\Eloquent\Collection
    {
        return $purchaseOrder->purchaseOrderTransactions()
            ->whereIn('state', [PurchaseOrderTransactionStateEnum::IN_PROCESS, PurchaseOrderTransactionStateEnum::SUBMITTED])
            ->with('orgStock')
            ->get();
    }
}
