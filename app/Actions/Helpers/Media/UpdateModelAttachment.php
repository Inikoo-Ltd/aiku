<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-10-15 16:34
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Helpers\Media;

use App\Actions\GoodsIn\StockDelivery\RemoveStockDeliveryAttachment;
use App\Actions\Helpers\Media\UI\DownloadAttachment;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithAttachmentEditAuthorisation;
use App\Actions\Traits\Authorisations\WithStockDeliveryCostingEditAuthorisation;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Helpers\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class UpdateModelAttachment extends OrgAction
{
    use WithAttachmentEditAuthorisation;
    use WithStockDeliveryCostingEditAuthorisation;

    private StockDelivery $model;

    private Media $attachment;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if ($this->canChangeAttachments($request->user(), $this->model) && DownloadAttachment::make()->canDownload($this->attachment, $request->user())) {
            return true;
        }

        return $request->has('scope')
            && RemoveStockDeliveryAttachment::isCostingInvoice($this->model, $this->attachment)
            && $this->canEditStockDeliveryCosting($request->user(), $this->model, $this->organisation->id);
    }

    public function handle(StockDelivery $model, Media $attachment, array $modelData): void
    {
        DB::transaction(fn () => $this->updateAttachment(StockDelivery::lockForUpdate()->findOrFail($model->id), $attachment, $modelData));
    }

    private function updateAttachment(StockDelivery $model, Media $attachment, array $modelData): void
    {
        $currentAttachment = $model->attachments()->where('media.id', $attachment->id)->first();
        abort_unless($currentAttachment, 404);

        $pivotData = [];

        if (Arr::has($modelData, 'caption')) {
            $pivotData['caption'] = trim(Arr::get($modelData, 'caption'));
        }

        if (Arr::has($modelData, 'scope') && Arr::get($modelData, 'scope') !== $currentAttachment->pivot->scope) {
            if ($lockedReason = RemoveStockDeliveryAttachment::lockedReason($model, $attachment)) {
                throw ValidationException::withMessages(['scope' => $lockedReason]);
            }

            $pivotData['scope'] = Arr::get($modelData, 'scope');
        }

        if ($pivotData) {
            $model->attachments()->updateExistingPivot($attachment->id, $pivotData);
        }

        if (Arr::has($pivotData, 'scope')) {
            RemoveStockDeliveryAttachment::audit($model, 'attachment_type_changed', [
                'file'     => $currentAttachment->name ?: $currentAttachment->file_name,
                'type'     => $currentAttachment->pivot->scope,
                'media_id' => $attachment->id,
            ], ['type' => $pivotData['scope']]);
        }
    }

    public function rules(): array
    {
        return [
            'caption' => ['sometimes', 'required', 'string', 'max:255'],
            'scope'   => ['sometimes', 'required', 'string', Rule::in(array_column(PurchaseOrderAttachmentScopeEnum::options(), 'code'))],
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    public function action(StockDelivery $model, Media $attachment, array $modelData): void
    {
        $this->asAction = true;
        $this->model    = $model;
        $this->initialisation($model->organisation, $modelData);

        $this->handle($model, $attachment, $this->validatedData);
    }

    public function inStockDelivery(StockDelivery $stockDelivery, Media $attachment, ActionRequest $request): void
    {
        $this->model      = $stockDelivery;
        $this->attachment = $attachment;
        $this->initialisation($stockDelivery->organisation, $request);

        $this->handle($stockDelivery, $attachment, $this->validatedData);
    }
}
