<?php

/*
 * author Arya Permana - Kirin
 * created on 17-10-2024-14h-58m
 * github: https://github.com/KirinZero0
 * copyright 2024
*/

namespace App\Actions\Helpers\Media;

use App\Actions\Catalogue\Product\CloneProductAttachmentsFromTradeUnits;
use App\Actions\Fulfilment\PalletReturn\AttachPalletReturnAttachment;
use App\Actions\Fulfilment\StoredItem\AttachStoredItemManual;
use App\Actions\GoodsIn\StockDelivery\RemoveStockDeliveryAttachment;
use App\Actions\Helpers\Media\UI\DownloadAttachment;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\RemovePurchaseOrderAttachment;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Goods\TradeUnit\TradeAttachmentScopeEnum;
use App\Models\Accounting\Invoice;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\CRM\Customer;
use App\Models\Fulfilment\PalletDelivery;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use App\Models\Goods\TradeUnit;
use App\Models\Goods\TradeUnitFamily;
use App\Models\GoodsIn\StockDelivery;
use App\Models\HumanResources\Employee;
use App\Models\Ordering\Order;
use App\Actions\Ordering\Order\ResetOrderTaxCategory;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use App\Actions\Traits\Authorisations\WithAttachmentEditAuthorisation;
use Lorisleiva\Actions\ActionRequest;

class AttachAttachmentToModel extends OrgAction
{
    use WithAttachmentEditAuthorisation;

    private ?PalletReturn $palletReturn = null;

    private ?StoredItem $storedItem = null;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $model = collect($request->route()?->parameters())->first(fn ($parameter) => $parameter instanceof Model);

        return $model && $this->canChangeAttachments($request->user(), $model);
    }

    public function handle(Employee|TradeUnit|Agent|Supplier|Customer|PurchaseOrder|StockDelivery|Order|Invoice|PalletDelivery|PalletReturn|StoredItem|Product|TradeUnitFamily|ProductCategory $model, array $modelData): void
    {
        if ($model instanceof TradeUnit && $model->documentsTradeUnit && in_array(Arr::get($modelData, 'scope'), TradeAttachmentScopeEnum::substanceScopes())) {
            throw ValidationException::withMessages([
                'scope' => __('This trade unit takes its IFRA, SDS, CLP, allergen and conformity documents from :code, upload them there', ['code' => $model->documentsTradeUnit->code]),
            ]);
        }

        if ($model instanceof PalletReturn) {
            foreach (Arr::get($modelData, 'attachments') as $file) {
                AttachPalletReturnAttachment::run($model, $file, PalletReturnAttachmentScopeEnum::from(Arr::get($modelData, 'scope')), Arr::get($modelData, 'caption'));
            }

            return;
        }

        if ($model instanceof StoredItem) {
            foreach (Arr::get($modelData, 'attachments') as $file) {
                AttachStoredItemManual::run($model, $file, Arr::get($modelData, 'caption'));
            }

            return;
        }

        foreach (Arr::get($modelData, 'attachments') as $attachment) {
            $file = $attachment;

            if ($model instanceof StockDelivery || $model instanceof PurchaseOrder) {
                $this->refuseFileHiddenFromUploader($model, $file);
            }

            $attachmentData = [
                'path'         => $file->getPathName(),
                'originalName' => $file->getClientOriginalName(),
                'scope'        => Arr::get($modelData, 'scope', 'Other'),
                'caption'      => Arr::get($modelData, 'caption') ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'extension'    => $file->getClientOriginalExtension(),
                'data'         => Arr::get($modelData, 'data'),
            ];

            $media = SaveModelAttachment::make()->action($model, $attachmentData);

            if ($model instanceof StockDelivery) {
                RemoveStockDeliveryAttachment::refuseUnlessFiledAs($model, $media, $attachmentData['scope']);
            }

            if ($model instanceof PurchaseOrder && RemovePurchaseOrderAttachment::keepsItsType($model, $media, $attachmentData['scope'])) {
                throw ValidationException::withMessages(['attachments' => __('This file is already on this order as another type: the buying company has to remove it first')]);
            }
        }

        if ($model instanceof Order && Arr::get($modelData, 'scope') === Order::EXPORT_PROOF_ATTACHMENT_SCOPE) {
            ResetOrderTaxCategory::run($model);
        }

        if (($model instanceof TradeUnit || $model instanceof TradeUnitFamily) && Arr::get($modelData, 'scope') !== 'labeling_guide') {
            if ($model instanceof TradeUnitFamily) {
                foreach ($model->tradeUnits as $tradeUnit) {
                    foreach ($tradeUnit->products as $product) {
                        CloneProductAttachmentsFromTradeUnits::run($product);
                    }
                }
            } else {
                foreach ($model->products()->get() as $product) {
                    CloneProductAttachmentsFromTradeUnits::run($product);
                }
                if (in_array(Arr::get($modelData, 'scope'), TradeAttachmentScopeEnum::substanceScopes())) {
                    foreach ($model->productsOfDocumentsSharers() as $product) {
                        CloneProductAttachmentsFromTradeUnits::dispatch($product);
                    }
                }
            }
        }
    }

    /**
     * Uploading a file again changes its type: an agent must not do that to a file of the buyer it does not see.
     *
     * @throws ValidationException
     */
    private function refuseFileHiddenFromUploader(PurchaseOrder|StockDelivery $model, UploadedFile $file): void
    {
        $user = $this->asAction ? null : request()->user();

        if (!$user instanceof User) {
            return;
        }

        $attached = $model->attachments()->where('media.checksum', md5_file($file->getPathName()))->first();

        if ($attached && !DownloadAttachment::make()->canDownload($attached, $user)) {
            throw ValidationException::withMessages(['attachments' => __('This file is already on this order as another type: the buying company has to remove it first')]);
        }
    }

    public function getValidationAttributes(): array
    {
        return $this->palletReturn || $this->storedItem ? ['attachments.*' => __('file')] : [];
    }

    public function rules(): array
    {
        if ($this->palletReturn) {
            return [
                'attachments'   => ['required', 'array'],
                'attachments.*' => AttachPalletReturnAttachment::fileRules(),
                'scope'         => AttachPalletReturnAttachment::scopeRules(),
                'caption'       => ['sometimes', 'nullable', 'string', 'max:255'],
            ];
        }

        if ($this->storedItem) {
            return AttachStoredItemManual::rules();
        }

        $rules = [
            'attachments' => ['required', 'array'],
            'attachments.*' => ['required', 'file', 'max:50000'],
            'scope'      => [
                'required',
                'string'
            ],
            'caption'    => ['sometimes', 'nullable', 'string', 'max:255'],
        ];

        if ($this->asAction) {
            $rules['data'] = ['sometimes', 'nullable', 'array'];
        }

        return $rules;
    }

    public function action(Employee|TradeUnit|Agent|Supplier|Customer|PurchaseOrder|StockDelivery|Order|Invoice|PalletDelivery|PalletReturn|StoredItem|Product|TradeUnitFamily|ProductCategory $model, array $modelData): void
    {
        $this->asAction = true;
        $this->initialisationFromGroup(group(), $modelData);

        $this->handle($model, $this->validatedData);
    }

    public function inTradeUnitFamily(TradeUnitFamily $tradeUnitFamily, ActionRequest $request): void
    {
        $this->initialisationFromGroup($tradeUnitFamily->group, $request);

        $this->handle($tradeUnitFamily, $this->validatedData);
    }

    public function inEmployee(Employee $employee, ActionRequest $request): void
    {
        $this->initialisation($employee->organisation, $request);

        $this->handle($employee, $this->validatedData);
    }

    public function inTradeUnit(TradeUnit $tradeUnit, ActionRequest $request): void
    {
        $this->initialisationFromGroup($tradeUnit->group, $request);

        $this->handle($tradeUnit, $this->validatedData);
    }

    public function inAgent(Agent $agent, ActionRequest $request): void
    {
        $this->initialisationFromGroup($agent->group, $request);

        $this->handle($agent, $this->validatedData);
    }

    public function inSupplier(Supplier $supplier, ActionRequest $request): void
    {
        $this->initialisationFromGroup($supplier->group, $request);

        $this->handle($supplier, $this->validatedData);
    }

    public function inCustomer(Customer $customer, ActionRequest $request): void
    {
        $this->initialisation($customer->organisation, $request);

        $this->handle($customer, $this->validatedData);
    }

    public function inPurchaseOrder(PurchaseOrder $purchaseOrder, ActionRequest $request): void
    {
        $this->initialisation($purchaseOrder->organisation, $request);

        $this->handle($purchaseOrder, $this->validatedData);
    }

    public function inStockDelivery(StockDelivery $stockDelivery, ActionRequest $request): void
    {
        $this->initialisation($stockDelivery->organisation, $request);

        $this->handle($stockDelivery, $this->validatedData);
    }

    public function inOrder(Order $order, ActionRequest $request): void
    {
        $this->initialisation($order->organisation, $request);

        $this->handle($order, $this->validatedData);
    }

    public function inInvoice(Invoice $invoice, ActionRequest $request): void
    {
        $this->initialisation($invoice->organisation, $request);

        $this->handle($invoice, $this->validatedData);
    }

    public function inPalletDelivery(PalletDelivery $palletDelivery, ActionRequest $request): void
    {
        $this->initialisation($palletDelivery->organisation, $request);

        $this->handle($palletDelivery, $this->validatedData);
    }

    public function inPalletReturn(PalletReturn $palletReturn, ActionRequest $request): void
    {
        $this->palletReturn = $palletReturn;
        $this->initialisation($palletReturn->organisation, $request);

        $this->handle($palletReturn, $this->validatedData);
    }

    public function inStoredItem(StoredItem $storedItem, ActionRequest $request): void
    {
        $this->storedItem = $storedItem;
        $this->initialisation($storedItem->organisation, $request);

        $this->handle($storedItem, $this->validatedData);
    }
}
