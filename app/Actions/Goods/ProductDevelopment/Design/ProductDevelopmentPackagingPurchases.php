<?php

/*
 * Author Louis Perez
 * Created on 14-12-2026-14h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Design;

use App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Goods\ProductDevelopmentArtwork;
use App\Models\Goods\ProductDevelopmentDesignSection;
use App\Models\Goods\TradeUnit;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Buying the printed pieces of a design section (labels, tags, boxes) from its packaging supplier: who may order
 * them in which organisation, what each artwork is bought as, and the orders already placed.
 */
class ProductDevelopmentPackagingPurchases
{
    /**
     * The organisations buying from the section's packaging supplier where the person may edit procurement.
     *
     * @return Collection<int, OrgSupplier>
     */
    public static function orgSuppliers(ProductDevelopmentDesignSection $section, User $user): Collection
    {
        return self::supplierOrgSuppliers($section)
            ->filter(fn (OrgSupplier $orgSupplier) => self::canBuyIn($orgSupplier, $user))
            ->values();
    }

    /**
     * The organisations buying from the section's packaging supplier where the person may not edit procurement,
     * so the dialogs can say why they cannot order there.
     *
     * @return array<int, string>
     */
    public static function organisationsWithoutPurchasingRights(ProductDevelopmentDesignSection $section, User $user): array
    {
        return self::supplierOrgSuppliers($section)
            ->reject(fn (OrgSupplier $orgSupplier) => self::canBuyIn($orgSupplier, $user))
            ->map(fn (OrgSupplier $orgSupplier) => $orgSupplier->organisation->name)
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, OrgSupplier>
     */
    private static function supplierOrgSuppliers(ProductDevelopmentDesignSection $section): Collection
    {
        if (!$section->packaging_supplier_id) {
            return collect();
        }

        return OrgSupplier::query()
            ->where('supplier_id', $section->packaging_supplier_id)
            ->with('organisation')
            ->orderBy('organisation_id')
            ->get();
    }

    private static function canBuyIn(OrgSupplier $orgSupplier, User $user): bool
    {
        return $user->authTo("procurement.{$orgSupplier->organisation_id}.edit");
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    public static function orgSupplierOptions(ProductDevelopmentDesignSection $section, User $user): array
    {
        return self::orgSuppliers($section, $user)
            ->map(fn (OrgSupplier $orgSupplier) => ['value' => $orgSupplier->id, 'label' => $orgSupplier->organisation->name])
            ->all();
    }

    /**
     * What the artwork is bought as, only while it belongs to the section's current packaging supplier.
     */
    public static function supplierProduct(ProductDevelopmentArtwork $artwork, ProductDevelopmentDesignSection $section): ?SupplierProduct
    {
        $supplierProduct = $artwork->supplierProduct;

        return $supplierProduct && $section->packaging_supplier_id && $supplierProduct->supplier_id === $section->packaging_supplier_id ? $supplierProduct : null;
    }

    /**
     * What a trade unit is already bought as from the section's packaging supplier, read from the same stock
     * Set price would use, so the price shown before linking is the one Set price updates (HELP-5292).
     */
    public static function tradeUnitSupplierProduct(TradeUnit $tradeUnit, ProductDevelopmentDesignSection $section): ?SupplierProduct
    {
        if (!$section->packaging_supplier_id) {
            return null;
        }

        $stockId = $tradeUnit->stocks()->whereNotIn('stocks.state', [StockStateEnum::DISCONTINUING, StockStateEnum::DISCONTINUED])->orderBy('stocks.id')->value('stocks.id');
        if (!$stockId) {
            return null;
        }

        return SupplierProduct::where('supplier_id', $section->packaging_supplier_id)
            ->whereIn('id', DB::table('stock_has_supplier_products')->where('stock_id', $stockId)->select('supplier_product_id'))
            ->with('currency')
            ->orderBy('id')
            ->first();
    }

    public static function isPriceable(ProductDevelopmentArtwork $artwork): bool
    {
        return $artwork->status === ProductDevelopmentArtworkStatusEnum::APPROVED;
    }

    /**
     * The live purchase order lines ordering each supplier product, newest first.
     *
     * @param array<int, int> $supplierProductIds
     *
     * @return Collection<int, Collection<int, array{reference: string, state: string, quantity: float, route: array<string, mixed>}>>
     */
    public static function orders(array $supplierProductIds): Collection
    {
        if ($supplierProductIds === []) {
            return collect();
        }

        return PurchaseOrderTransaction::query()
            ->whereIn('supplier_product_id', $supplierProductIds)
            ->whereNotIn('state', [PurchaseOrderTransactionStateEnum::CANCELLED, PurchaseOrderTransactionStateEnum::NOT_RECEIVED])
            ->whereHas('purchaseOrder', fn ($purchaseOrders) => $purchaseOrders->whereNotIn('state', [PurchaseOrderStateEnum::CANCELLED, PurchaseOrderStateEnum::NOT_RECEIVED]))
            ->with('purchaseOrder.organisation')
            ->latest('id')
            ->get()
            ->groupBy('supplier_product_id')
            ->map(fn (Collection $transactions) => $transactions->map(fn (PurchaseOrderTransaction $transaction) => [
                'reference' => $transaction->purchaseOrder->reference,
                'state'     => PurchaseOrderStateEnum::labels()[$transaction->purchaseOrder->state->value] ?? $transaction->purchaseOrder->state->value,
                'quantity'  => (float) $transaction->quantity_ordered,
                'route'     => ['name' => 'grp.org.procurement.purchase_orders.show', 'parameters' => ['organisation' => $transaction->purchaseOrder->organisation->slug, 'purchaseOrder' => $transaction->purchaseOrder->slug]],
            ])->values());
    }
}
