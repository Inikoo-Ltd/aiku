<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Oct 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\StockHasSupplierProduct;

use App\Actions\Inventory\OrgStockHasOrgSupplierProduct\SetOrgStockPreferredSupplierProduct;
use App\Actions\OrgAction;
use App\Actions\SupplyChain\SupplierProduct\CopySupplierProductsToSupplier;
use App\Actions\Traits\Authorisations\WithGoodsEditAuthorisation;
use App\Models\Goods\Stock;
use App\Models\Goods\StockHasSupplierProduct;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockHasOrgSupplierProduct;
use App\Models\SupplyChain\SupplierProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The group's one preferred supplier for a master SKO. Every organisation buying from that supplier follows it,
 * except an organisation SKO that keeps its own preferred supplier. With $keepOrganisationIds (the Set as preferred
 * dialog) exactly those organisations keep theirs and any other is released; without it (other callers) the ones
 * already marked has_own_preferred_supplier keep theirs. An organisation that does not buy from it keeps what it has.
 */
class SetStockPreferredSupplierProduct extends OrgAction
{
    use WithGoodsEditAuthorisation;

    private const PREFERRED_PRIORITY = 10;

    /**
     * @param  array<int, int>|null  $keepOrganisationIds
     */
    public function handle(Stock $stock, SupplierProduct $supplierProduct, ?array $keepOrganisationIds = null): Stock
    {
        $link = StockHasSupplierProduct::where('stock_id', $stock->id)
            ->where('supplier_product_id', $supplierProduct->id)
            ->first();

        if (!$link) {
            throw ValidationException::withMessages([
                'supplier_product_id' => __('This supplier product is not linked to this master SKO.'),
            ]);
        }

        if (!CopySupplierProductsToSupplier::canBecomePreferred($supplierProduct)) {
            throw ValidationException::withMessages([
                'supplier_product_id' => __('A discontinued or unavailable product, or one of an inactive supplier, can not be made preferred.'),
            ]);
        }

        DB::transaction(function () use ($stock, $link, $keepOrganisationIds) {
            StockHasSupplierProduct::where('stock_id', $stock->id)->where('id', '<>', $link->id)->update(['priority' => 0]);
            $link->update(['priority' => self::PREFERRED_PRIORITY]);

            if ($keepOrganisationIds !== null) {
                OrgStock::where('stock_id', $stock->id)->whereIn('organisation_id', $keepOrganisationIds)->update(['has_own_preferred_supplier' => true]);
                OrgStock::where('stock_id', $stock->id)->whereNotIn('organisation_id', $keepOrganisationIds)->update(['has_own_preferred_supplier' => false]);
            }

            $orgLinks = $link->orgStockHasOrgSupplierProducts()
                ->where('status', true)
                ->with(['orgStock', 'orgSupplierProduct'])
                ->get();

            $orgLinks
                ->reject(fn (OrgStockHasOrgSupplierProduct $orgLink) => $orgLink->orgStock->has_own_preferred_supplier && !$this->isPreferredIn($orgLink))
                ->each(fn (OrgStockHasOrgSupplierProduct $orgLink) => SetOrgStockPreferredSupplierProduct::make()->handle($orgLink->orgStock, $orgLink->orgSupplierProduct));

            OrgStock::where('stock_id', $stock->id)
                ->whereNotIn('id', $orgLinks->pluck('org_stock_id'))
                ->update(['has_own_preferred_supplier' => false]);
        });

        return $stock;
    }

    private function isPreferredIn(OrgStockHasOrgSupplierProduct $orgLink): bool
    {
        return !OrgStockHasOrgSupplierProduct::where('org_stock_id', $orgLink->org_stock_id)
            ->where('status', true)
            ->where('id', '<>', $orgLink->id)
            ->where('local_priority', '>=', $orgLink->local_priority ?? 0)
            ->exists();
    }

    public function rules(): array
    {
        return [
            'keep_organisation_ids'   => ['sometimes', 'array'],
            'keep_organisation_ids.*' => ['integer', 'exists:organisations,id'],
        ];
    }

    public function asController(Stock $stock, SupplierProduct $supplierProduct, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromGroup($stock->group, $request);
        $this->handle($stock, $supplierProduct, $request->has('keep_organisation_ids') ? ($this->validatedData['keep_organisation_ids'] ?? []) : null);

        return back();
    }

    public function action(Stock $stock, SupplierProduct $supplierProduct): Stock
    {
        $this->asAction = true;
        $this->initialisationFromGroup($stock->group, []);

        return $this->handle($stock, $supplierProduct);
    }
}
