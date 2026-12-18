<?php

/*
 * Author Louis Perez
 * Created on 14-12-2026-14h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Design;

use App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentPurchaseOrder;
use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Actions\Helpers\Media\SaveModelAttachment;
use App\Actions\OrgAction;
use App\Actions\Procurement\OrgSupplierProducts\ResolveOrgStockForSupplierProduct;
use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrder;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Models\Goods\ProductDevelopmentArtwork;
use App\Models\Goods\ProductDevelopmentDesignSection;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Orders a design section's priced pieces (labels, tags, boxes) from its packaging supplier for one organisation, on
 * one purchase order (HELP-5246). Lines go on the supplier's draft order of that organisation when there is one,
 * otherwise a new order is raised that waits for the sample. The order is linked to the development and carries
 * each artwork's PDF, so the file is at hand when the printer is chased.
 */
class StoreProductDevelopmentDesignSectionPurchaseOrder extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    private ProductDevelopmentDesignSection $section;

    private User $user;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $productDevelopment = $this->section->productDevelopment;

        return $this->canViewProductDevelopment($request->user(), $productDevelopment)
            && $this->productDevelopmentAccess()->canEdit($request->user(), $productDevelopment);
    }

    /**
     * @throws ValidationException
     */
    public function handle(ProductDevelopmentDesignSection $section, User $user, array $modelData): PurchaseOrder
    {
        $orgSupplier        = OrgSupplier::with('organisation')->findOrFail($modelData['org_supplier_id']);
        $productDevelopment = $section->productDevelopment;
        $artworks           = ProductDevelopmentArtwork::whereIn('id', collect($modelData['lines'])->pluck('artwork_id'))
            ->with(['supplierProduct.historicSupplierProduct', 'item.tradeUnit', 'media'])
            ->get()
            ->keyBy('id');

        return DB::transaction(function () use ($section, $orgSupplier, $productDevelopment, $artworks, $modelData) {
            $purchaseOrder = $orgSupplier->purchaseOrders()->where('state', PurchaseOrderStateEnum::IN_PROCESS)->notReplacement()->first();
            $isNew         = $purchaseOrder === null;
            $purchaseOrder ??= UpdatePurchaseOrder::make()->action(StorePurchaseOrder::make()->action($orgSupplier, []), ['sample_required' => true]);

            $ordered = [];
            foreach ($modelData['lines'] as $index => $line) {
                $artwork         = $artworks->get($line['artwork_id']);
                $supplierProduct = $artwork->supplierProduct;
                $orgStock        = ResolveOrgStockForSupplierProduct::run($orgSupplier->organisation, $supplierProduct);

                if (!$orgStock) {
                    throw ValidationException::withMessages(["lines.$index.quantity" => __('Set the price of :code for :organisation first', ['code' => $supplierProduct->code, 'organisation' => $orgSupplier->organisation->name])]);
                }
                if ($purchaseOrder->purchaseOrderTransactions()->where('supplier_product_id', $supplierProduct->id)->where('is_replacement', false)->exists()) {
                    throw ValidationException::withMessages(["lines.$index.quantity" => __(':code is already on purchase order :reference, change its quantity there', ['code' => $supplierProduct->code, 'reference' => $purchaseOrder->reference])]);
                }

                StorePurchaseOrderTransaction::make()->action($purchaseOrder, $supplierProduct->historicSupplierProduct, $orgStock, ['quantity_ordered' => $line['quantity']]);
                $this->attachArtwork($purchaseOrder, $artwork);
                $ordered[] = $supplierProduct->code;
            }

            $productDevelopment->purchaseOrders()->syncWithoutDetaching([$purchaseOrder->id]);

            if ($isNew) {
                RecordProductDevelopmentActivity::record($productDevelopment, RecordProductDevelopmentActivity::PURCHASE_ORDER_CREATED, [], ['purchase_order' => $purchaseOrder->reference]);
            }
            RecordProductDevelopmentActivity::record($productDevelopment, RecordProductDevelopmentActivity::ARTWORK_ORDERED, [], [
                'section'        => $section->name,
                'purchase_order' => $purchaseOrder->reference,
                'lines'          => $ordered,
            ]);

            return $purchaseOrder->refresh();
        });
    }

    private function attachArtwork(PurchaseOrder $purchaseOrder, ProductDevelopmentArtwork $artwork): void
    {
        $bytes = DownloadProductDevelopmentArtwork::bytes($artwork);
        if ($bytes === null) {
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'pd-order-artwork');
        file_put_contents($path, $bytes);

        try {
            SaveModelAttachment::make()->action($purchaseOrder, [
                'path'         => $path,
                'originalName' => DownloadProductDevelopmentArtwork::fileName($artwork),
                'extension'    => 'pdf',
                'scope'        => PurchaseOrderAttachmentScopeEnum::ARTWORK->value,
            ]);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return Collection<int, ProductDevelopmentArtwork>
     */
    private function orderableArtworks(): Collection
    {
        return $this->section->artworks()->with('supplierProduct')->get()
            ->filter(fn (ProductDevelopmentArtwork $artwork) => ProductDevelopmentPackagingPurchases::isPriceable($artwork) && ProductDevelopmentPackagingPurchases::supplierProduct($artwork, $this->section))
            ->keyBy('id');
    }

    public function rules(): array
    {
        return [
            'org_supplier_id'    => ['required', 'integer', Rule::in(ProductDevelopmentPackagingPurchases::orgSuppliers($this->section, $this->user)->pluck('id')->all())],
            'lines'              => ['required', 'array', 'min:1'],
            'lines.*.artwork_id' => ['required', 'integer', 'distinct', Rule::in($this->orderableArtworks()->keys()->all())],
            'lines.*.quantity'   => ['required', 'numeric', 'gt:0', 'max:99999999'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'org_supplier_id.in'    => __('Choose an organisation that buys from this supplier'),
            'lines.required'        => __('Enter how many to order of at least one SKU'),
            'lines.*.artwork_id.in' => __('Only approved artwork with a price can be ordered'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->section->packaging_supplier_id) {
            $validator->errors()->add('org_supplier_id', __('Choose the packaging supplier of :section first', ['section' => $this->section->name]));
        } elseif ($reason = StoreProductDevelopmentPurchaseOrder::lockedReason($this->section->productDevelopment)) {
            $validator->errors()->add('org_supplier_id', $reason);
        }
    }

    /**
     * @throws ValidationException
     */
    public function asController(ProductDevelopmentDesignSection $productDevelopmentDesignSection, ActionRequest $request): PurchaseOrder
    {
        $this->section = $productDevelopmentDesignSection;
        $this->user    = $request->user();
        $this->initialisationFromGroup($productDevelopmentDesignSection->productDevelopment->group, $request);

        return $this->handle($productDevelopmentDesignSection, $request->user(), $this->validatedData);
    }

    /**
     * @throws ValidationException
     */
    public function action(ProductDevelopmentDesignSection $section, User $user, array $modelData): PurchaseOrder
    {
        $this->asAction = true;
        $this->section  = $section;
        $this->user     = $user;
        $this->initialisationFromGroup($section->productDevelopment->group, $modelData);

        return $this->handle($section, $user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function jsonResponse(PurchaseOrder $purchaseOrder): JsonResponse
    {
        return response()->json(['id' => $purchaseOrder->id, 'reference' => $purchaseOrder->reference]);
    }
}
