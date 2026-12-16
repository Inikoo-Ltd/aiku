<?php

/*
 * Author Louis Perez
 * Created on 14-12-2026-14h-20m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Design;

use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\Stock\SyncStockTradeUnits;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Inventory\OrgStockHasOrgSupplierProduct\AttachOrgSupplierProductToOrgStock;
use App\Actions\Inventory\OrgStockHasOrgSupplierProduct\StoreSupplierProductForOrgStock;
use App\Actions\OrgAction;
use App\Actions\Procurement\OrgSupplierProducts\StoreOrgSupplierProduct;
use App\Actions\SupplyChain\SupplierProduct\UpdateSupplierProduct;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Models\Goods\ProductDevelopmentArtwork;
use App\Models\Goods\Stock;
use App\Models\Goods\TradeUnit;
use App\Models\Inventory\OrgStock;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Sets what an approved label, tag or box costs from its section's packaging supplier, so it can be ordered from the
 * Design tab instead of being set up again under the supplier (HELP-5246). Whatever is missing on the way is made:
 * the printed item's trade unit, its stock and its SKO in each organisation chosen, and the supplier product
 * linked to those SKOs. Setting the price again updates the cost and links the SKOs of any new organisation.
 * A trade unit made by hand with the suggested code is taken over with its stock and supplier product (HELP-5284).
 */
class SetProductDevelopmentArtworkPrice extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    private ProductDevelopmentArtwork $artwork;

    private User $user;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $productDevelopment = $this->artwork->productDevelopment;

        return $this->canViewProductDevelopment($request->user(), $productDevelopment)
            && $this->productDevelopmentAccess()->canEdit($request->user(), $productDevelopment);
    }

    public function handle(ProductDevelopmentArtwork $artwork, User $user, array $modelData): ProductDevelopmentArtwork
    {
        return DB::transaction(function () use ($artwork, $user, $modelData) {
            $section   = $artwork->section;
            $tradeUnit = $artwork->tradeUnit ?? CreateProductDevelopmentArtworkTradeUnit::make()->action($artwork, $user, Arr::only($modelData, ['code', 'name', 'quantity']));
            $stock     = $this->stock($tradeUnit);

            $supplierProduct = ProductDevelopmentPackagingPurchases::supplierProduct($artwork->fresh(), $section)
                ?? SupplierProduct::where('supplier_id', $section->packaging_supplier_id)
                    ->whereIn('id', DB::table('stock_has_supplier_products')->where('stock_id', $stock->id)->select('supplier_product_id'))
                    ->orderBy('id')
                    ->first();
            $isNew           = $supplierProduct === null;

            foreach (OrgSupplier::whereIn('id', $modelData['org_supplier_ids'])->orderBy('organisation_id')->get() as $orgSupplier) {
                $orgStock = OrgStock::where('organisation_id', $orgSupplier->organisation_id)->where('stock_id', $stock->id)->liveFirst()->first()
                    ?? StoreOrgStock::make()->action($orgSupplier->organisation, $stock);

                if ($supplierProduct) {
                    $orgSupplierProduct = OrgSupplierProduct::where('org_supplier_id', $orgSupplier->id)->where('supplier_product_id', $supplierProduct->id)->first()
                        ?? StoreOrgSupplierProduct::make()->action($orgSupplier, $supplierProduct);
                    AttachOrgSupplierProductToOrgStock::make()->action($orgStock, $orgSupplierProduct);
                } else {
                    $supplierProduct = StoreSupplierProductForOrgStock::make()->action($orgStock, [
                        'org_supplier_id'  => $orgSupplier->id,
                        'code'             => $tradeUnit->code,
                        'name'             => $tradeUnit->name,
                        'cost'             => $modelData['cost'],
                        'units_per_pack'   => $orgStock->packed_in ?: 1,
                        'units_per_carton' => $modelData['units_per_carton'],
                    ])->supplierProduct;
                }
            }

            if (!$isNew && ((float) $supplierProduct->cost !== (float) $modelData['cost'] || (int) $supplierProduct->units_per_carton !== (int) $modelData['units_per_carton'])) {
                UpdateSupplierProduct::make()->action($supplierProduct, [
                    'cost'             => $modelData['cost'],
                    'units_per_carton' => $modelData['units_per_carton'],
                ]);
            }

            $artwork->update(['supplier_product_id' => $supplierProduct->id]);

            RecordProductDevelopmentActivity::record($artwork->productDevelopment, RecordProductDevelopmentActivity::ARTWORK_PRICE_SET, [], [
                'artwork'          => ProductDevelopmentArtworks::label($artwork),
                'supplier_product' => $supplierProduct->code,
                'supplier'         => $section->packaging_supplier,
                'cost'             => (float) $modelData['cost'],
                'currency'         => $supplierProduct->currency?->code,
            ]);

            return $artwork->refresh();
        });
    }

    /**
     * The printed item's stock: the one it already has, or a new one holding just its trade unit.
     */
    private function stock(TradeUnit $tradeUnit): Stock
    {
        $stock = $tradeUnit->stocks()->whereNotIn('stocks.state', [StockStateEnum::DISCONTINUING, StockStateEnum::DISCONTINUED])->orderBy('stocks.id')->first();
        if ($stock) {
            return $stock;
        }

        $stock = StoreStock::make()->action($this->group, [
            'code' => $tradeUnit->code,
            'name' => $tradeUnit->name,
        ], strict: false);

        return SyncStockTradeUnits::run($stock, [$tradeUnit->id => ['quantity' => 1]]);
    }

    public function rules(): array
    {
        $existingTradeUnit = CreateProductDevelopmentArtworkTradeUnit::existingTradeUnit($this->artwork);
        $needsTradeUnit    = !$this->artwork->trade_unit_id && !$existingTradeUnit;

        return [
            'cost'               => ['required', 'numeric', 'min:0'],
            'units_per_carton'   => ['required', 'integer', 'min:1'],
            'org_supplier_ids'   => ['required', 'array', 'min:1'],
            'org_supplier_ids.*' => ['integer', 'distinct', Rule::in(ProductDevelopmentPackagingPurchases::orgSuppliers($this->artwork->section, $this->user)->pluck('id')->all())],
            'code'               => [$needsTradeUnit ? 'required' : 'nullable', 'string', 'max:64'],
            'name'               => [$needsTradeUnit ? 'required' : 'nullable', 'string', 'max:255'],
            'quantity'           => [CreateProductDevelopmentArtworkTradeUnit::needsQuantity($this->artwork, $existingTradeUnit) ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:9999999'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'org_supplier_ids.required' => __('Choose at least one organisation'),
            'org_supplier_ids.*.in'     => __('Choose organisations that buy from this supplier'),
            'quantity.required'         => __('Enter how many are needed to start production'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->artwork->section->packaging_supplier_id) {
            $validator->errors()->add('cost', __('Choose the packaging supplier of :section first', ['section' => $this->artwork->section->name]));
        } elseif (!ProductDevelopmentPackagingPurchases::isPriceable($this->artwork)) {
            $validator->errors()->add('cost', __('Approve the artwork first'));
        }
    }

    public function asController(ProductDevelopmentArtwork $productDevelopmentArtwork, ActionRequest $request): ProductDevelopmentArtwork
    {
        $this->artwork = $productDevelopmentArtwork;
        $this->user    = $request->user();
        $this->initialisationFromGroup($productDevelopmentArtwork->productDevelopment->group, $request);

        return $this->handle($productDevelopmentArtwork, $request->user(), $this->validatedData);
    }

    public function action(ProductDevelopmentArtwork $artwork, User $user, array $modelData): ProductDevelopmentArtwork
    {
        $this->asAction = true;
        $this->artwork  = $artwork;
        $this->user     = $user;
        $this->initialisationFromGroup($artwork->productDevelopment->group, $modelData);

        return $this->handle($artwork, $user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function jsonResponse(ProductDevelopmentArtwork $artwork): JsonResponse
    {
        return response()->json(['id' => $artwork->id, 'supplier_product_id' => $artwork->supplier_product_id]);
    }
}
