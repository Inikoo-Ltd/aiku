<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 15 Jul 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Inventory\OrgStockHasOrgSupplierProduct;

use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateCurrentSupplierSkuCost;
use App\Actions\OrgAction;
use App\Models\Goods\StockHasSupplierProduct;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockHasOrgSupplierProduct;
use App\Models\Procurement\OrgSupplierProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Makes a supplier the preferred one for an organisation's SKO. The group sets one preferred supplier per master SKO
 * (SetStockPreferredSupplierProduct); when this organisation's choice differs from it while the group's supplier is
 * linked here too, the SKO keeps its own preferred supplier (has_own_preferred_supplier) and later group changes leave
 * it alone. Choosing the group's supplier again ends the exception. Only goods editors choose, never the organisation.
 */
class SetOrgStockPreferredSupplierProduct extends OrgAction
{
    private const PREFERRED_PRIORITY = 10;

    public function handle(OrgStock $orgStock, OrgSupplierProduct $orgSupplierProduct): OrgStock
    {
        $isLinked = OrgStockHasOrgSupplierProduct::where('org_stock_id', $orgStock->id)
            ->where('org_supplier_product_id', $orgSupplierProduct->id)
            ->exists();

        if (!$isLinked) {
            throw ValidationException::withMessages([
                'org_supplier_product_id' => __('This supplier product is not linked to this SKO.'),
            ]);
        }

        DB::transaction(function () use ($orgStock, $orgSupplierProduct) {
            OrgStockHasOrgSupplierProduct::where('org_stock_id', $orgStock->id)
                ->update(['local_priority' => 0]);

            OrgStockHasOrgSupplierProduct::where('org_stock_id', $orgStock->id)
                ->where('org_supplier_product_id', $orgSupplierProduct->id)
                ->update(['local_priority' => self::PREFERRED_PRIORITY]);

            $groupPreferredId = self::groupPreferredSupplierProductId($orgStock->stock_id);
            $orgStock->update([
                'has_own_preferred_supplier' => $groupPreferredId !== null
                    && $groupPreferredId !== $orgSupplierProduct->supplier_product_id
                    && self::isLinked($orgStock, $groupPreferredId),
            ]);
        });

        OrgStockHydrateCurrentSupplierSkuCost::dispatch($orgStock);

        return $orgStock;
    }

    public static function groupPreferredSupplierProductId(?int $stockId): ?int
    {
        if (!$stockId) {
            return null;
        }

        $preferred = StockHasSupplierProduct::where('stock_id', $stockId)->where('priority', '>', 0)->pluck('supplier_product_id');

        return $preferred->count() === 1 ? $preferred->first() : null;
    }

    private static function isLinked(OrgStock $orgStock, int $supplierProductId): bool
    {
        return OrgStockHasOrgSupplierProduct::where('org_stock_id', $orgStock->id)
            ->where('status', true)
            ->whereHas('orgSupplierProduct', fn ($query) => $query->where('supplier_product_id', $supplierProductId))
            ->exists();
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo('goods.edit');
    }

    public function asController(OrgStock $orgStock, OrgSupplierProduct $orgSupplierProduct, ActionRequest $request): RedirectResponse
    {
        $this->initialisation($orgStock->organisation, $request);
        $this->handle($orgStock, $orgSupplierProduct);

        return back();
    }

    public function action(OrgStock $orgStock, OrgSupplierProduct $orgSupplierProduct): OrgStock
    {
        $this->asAction = true;
        $this->initialisation($orgStock->organisation, []);

        return $this->handle($orgStock, $orgSupplierProduct);
    }
}
