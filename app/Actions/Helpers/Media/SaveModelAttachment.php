<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Oct 2024 11:00:03 Central Indonesia Time, Office, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Media;

use App\Actions\GoodsIn\StockDelivery\RemoveStockDeliveryAttachment;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\RemovePurchaseOrderAttachment;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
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
use App\Models\GoodsIn\StockDeliveryCost;
use App\Models\GoodsIn\StockDeliveryServiceInvoice;
use App\Models\Helpers\Media;
use App\Models\HumanResources\Employee;
use App\Models\Ordering\Order;
use App\Models\Procurement\AgentGoodsReceiptItem;
use App\Models\Procurement\AgentGoodsReceipt;
use App\Models\Procurement\ProcurementNote;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\SupplierAgreedTerm;
use App\Models\Inventory\OrgStock;
use App\Models\Production\Artefact;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierProductPackingSpec;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\Web\Webpage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class SaveModelAttachment extends OrgAction
{
    use AsAction;

    public function handle(Employee|TradeUnit|Agent|Supplier|Customer|PurchaseOrder|StockDelivery|Order|Invoice|PalletDelivery|PalletReturn|StoredItem|Product|TradeUnitFamily|ProductCategory|Artefact|OrgStock|Webpage|StockDeliveryServiceInvoice|StockDeliveryCost|SupplierAgreedTerm|ProcurementNote|AgentGoodsReceipt|AgentGoodsReceiptItem|SupplierProductPackingSpec|SupplierSubmission $model, array $modelData): Media
    {
        $filePath = Arr::pull($modelData, 'path');

        $checksum = md5_file($filePath);

        /** @var Media $media */
        if (!$media = Media::where('group_id', $model->group_id)->where('type', 'attachment')->where('checksum', $checksum)->first()) {
            $media = StoreMediaFromFile::run(
                $model,
                [
                    'path'          => $filePath,
                    'originalName'  => Arr::get($modelData, 'originalName'),
                    'extension'     => Arr::get($modelData, 'extension'),
                    'checksum'      => $checksum,
                    'scope'         => Arr::get($modelData, 'scope'),
                ],
                'attachment',
                'attachment'
            );
            data_forget($modelData, 'last_fetched_at');
        }

        data_forget($modelData, 'originalName');
        data_forget($modelData, 'extension');
        $pivotExtraData = Arr::pull($modelData, 'data');

        $pivotData = array_merge(
            $modelData,
            [
                'group_id' => $model->group_id,
                'data'     => $pivotExtraData ? json_encode($pivotExtraData) : '{}'
            ]
        );

        $sourceId = Arr::get($pivotData, 'source_id');
        if ($sourceId) {
            $existingPivot = DB::table('model_has_attachments')->where('source_id', $sourceId)->first();
            if ($existingPivot) {
                DB::table('model_has_attachments')->where('id', $existingPivot->id)->update(
                    array_merge(
                        Arr::only($pivotData, ['caption', 'last_fetched_at', 'scope', 'sub_scope']),
                        ['media_id' => $media->id]
                    )
                );

                return $media;
            }
        }

        if ($model->attachments()->where('media_id', $media->id)->exists()) {
            if ($model instanceof StockDelivery && $this->staysCostingInvoice($model, $media, Arr::get($pivotData, 'scope'))) {
                return $media;
            }

            if ($model instanceof PurchaseOrder && RemovePurchaseOrderAttachment::keepsItsType($model, $media, Arr::get($pivotData, 'scope'))) {
                return $media;
            }

            $model->attachments()->updateExistingPivot(
                $media->id,
                Arr::only($pivotData, ['caption', 'last_fetched_at', 'scope', 'sub_scope'])
            );

            return $media;
        } else {
            data_forget($modelData, 'last_fetched_at');
            $model->attachments()->attach(
                [
                    $media->id => $pivotData
                ]
            );
        }


        return $media;
    }

    /**
     * Uploading a costing invoice again as another type must not take it out of the costing (HELP-5024).
     */
    private function staysCostingInvoice(StockDelivery $stockDelivery, Media $media, ?string $scope): bool
    {
        return RemoveStockDeliveryAttachment::isCostingInvoice($stockDelivery, $media)
            && (!in_array($scope, PurchaseOrderAttachmentScopeEnum::costingInvoices(), true) || RemoveStockDeliveryAttachment::lockedReason($stockDelivery, $media));
    }

    public function rules(): array
    {
        $rules = [
            'path'         => ['required', 'string'],
            'originalName' => ['required', 'string'],
            'scope'        => ['required', 'string'],
            'sub_scope'    => ['sometimes', 'string'],
            'caption'      => ['sometimes', 'nullable', 'string'],
            'extension'    => ['sometimes', 'nullable', 'string'],

        ];

        if ($this->asAction) {
            $rules['data'] = ['sometimes', 'nullable', 'array'];
        }

        if (!$this->strict) {
            $rules['fetched_at']      = ['sometimes', 'date'];
            $rules['last_fetched_at'] = ['sometimes', 'date'];
            $rules['source_id']       = ['sometimes', 'string', 'max:255'];
        }

        return $rules;
    }

    public function action(Employee|TradeUnit|Agent|Supplier|Customer|PurchaseOrder|StockDelivery|Order|Invoice|PalletDelivery|PalletReturn|StoredItem|Product|TradeUnitFamily|ProductCategory|Artefact|OrgStock|Webpage|StockDeliveryServiceInvoice|StockDeliveryCost|SupplierAgreedTerm|ProcurementNote|AgentGoodsReceipt|AgentGoodsReceiptItem|SupplierProductPackingSpec|SupplierSubmission $model, array $modelData, int $hydratorsDelay = 0, bool $strict = true): Media
    {
        $this->asAction       = true;
        $this->strict         = $strict;
        $this->hydratorsDelay = $hydratorsDelay;


        $this->initialisationFromGroup($model->group, $modelData);

        return $this->handle($model, $this->validatedData);
    }

}
