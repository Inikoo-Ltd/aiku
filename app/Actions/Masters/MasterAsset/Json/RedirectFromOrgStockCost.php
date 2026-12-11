<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset\Json;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithMastersAuthorisation;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

/**
 * The figures in the Cost price breakdown (HELP-5221) link here by SKO id, so the breakdown does not store each
 * organisation's warehouse and slugs. Each figure opens where it comes from: the SKO, its FIFO history, the stock
 * delivery of its last purchase, or the supplier product its current supplier cost is taken from.
 */
class RedirectFromOrgStockCost extends OrgAction
{
    use WithMastersAuthorisation;

    public const array TARGETS = ['sko', 'fifo', 'last_purchase', 'supplier'];

    public function handle(OrgStock $orgStock, string $target): RedirectResponse
    {
        $organisation = $orgStock->organisation;

        return redirect()->to(match ($target) {
            'last_purchase' => $this->lastPurchaseUrl($orgStock),
            'supplier'      => $this->supplierProductUrl($orgStock),
            default         => null,
        } ?? route(
            $target === 'fifo'
                ? 'grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show.stock_history'
                : 'grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show',
            [
                'organisation' => $organisation->slug,
                'warehouse'    => $organisation->warehouses()->orderBy('id')->firstOrFail()->slug,
                'orgStock'     => $orgStock->slug,
                ...($target === 'fifo' ? ['tab' => 'fifo'] : []),
            ]
        ));
    }

    /**
     * The stock delivery of the purchase the last purchase price is read from, as OrgStockHydrateSkuValue reads it.
     * Purchases fetched from Aurora carry no delivery, so then the latest delivery with this SKO on it.
     */
    private function lastPurchaseUrl(OrgStock $orgStock): ?string
    {
        $stockDeliveryId = OrgStockMovement::where('org_stock_id', $orgStock->id)
            ->where('type', OrgStockMovementTypeEnum::PURCHASE->value)
            ->where('parent_type', 'StockDelivery')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->value('parent_id')
            ?? StockDelivery::whereIn('id', DB::table('stock_delivery_items')->where('org_stock_id', $orgStock->id)->select('stock_delivery_id'))
                ->whereNotIn('state', [StockDeliveryStateEnum::IN_PROCESS, StockDeliveryStateEnum::CANCELLED, StockDeliveryStateEnum::NOT_RECEIVED])
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->value('id');
        $stockDelivery = $stockDeliveryId ? StockDelivery::find($stockDeliveryId) : null;

        return $stockDelivery ? route('grp.org.procurement.stock_deliveries.show', [
            'organisation'  => $stockDelivery->organisation->slug,
            'stockDelivery' => $stockDelivery->slug,
        ]) : null;
    }

    /**
     * The supplier product OrgStockHydrateCurrentSupplierSkuCost takes the cost from: the first active and available one.
     */
    private function supplierProductUrl(OrgStock $orgStock): ?string
    {
        $active             = $orgStock->orgSupplierProducts->filter(fn ($orgSupplierProduct) => $orgSupplierProduct->pivot->status);
        $orgSupplierProduct = $active->first(fn ($orgSupplierProduct) => $orgSupplierProduct->is_available && $orgSupplierProduct->supplierProduct?->is_available)
            ?? $active->first();

        return $orgSupplierProduct ? route('grp.org.procurement.org_supplier_products.show', [
            'organisation'       => $orgSupplierProduct->organisation->slug,
            'orgSupplierProduct' => $orgSupplierProduct->slug,
        ]) : null;
    }

    public function asController(OrgStock $orgStock, string $target, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($orgStock, in_array($target, self::TARGETS, true) ? $target : 'sko');
    }
}
