<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\Helpers\Media\UI\DownloadAttachment;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithAttachmentEditAuthorisation;
use App\Actions\Traits\Authorisations\WithStockDeliveryCostingEditAuthorisation;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryCost;
use App\Models\Helpers\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * Takes a file off a stock delivery, or off one of its cost rows, with a reason kept in the delivery's history
 * (HELP-5024). The file itself is kept and no cost changes. A costing invoice is evidence: only who can edit the
 * costing removes it, never while the costing is closed and never once its amounts are in the costing.
 */
class RemoveStockDeliveryAttachment extends OrgAction
{
    use WithAttachmentEditAuthorisation;
    use WithStockDeliveryCostingEditAuthorisation;

    private StockDelivery $stockDelivery;

    private StockDelivery|StockDeliveryCost $model;

    private Media $attachment;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->model instanceof StockDeliveryCost || self::isCostingInvoice($this->stockDelivery, $this->attachment)
            ? $this->canEditStockDeliveryCosting($request->user(), $this->stockDelivery, $this->organisation->id)
            : $this->canChangeAttachments($request->user(), $this->stockDelivery) && DownloadAttachment::make()->canDownload($this->attachment, $request->user());
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public static function isCostingInvoice(StockDelivery $stockDelivery, Media $attachment): bool
    {
        return in_array(ReadStockDeliveryInvoice::pivot($stockDelivery, $attachment)->value('scope'), PurchaseOrderAttachmentScopeEnum::costingInvoices(), true)
            || self::isInCosting($stockDelivery, $attachment);
    }

    public static function isInCosting(StockDelivery $stockDelivery, Media $attachment): bool
    {
        return (bool) Arr::get(ReadStockDeliveryInvoice::reading($stockDelivery, $attachment) ?? [], 'applied_at');
    }

    /**
     * Why a costing invoice of the delivery can neither be removed nor stop being one, null when it can.
     */
    public static function lockedReason(StockDelivery $stockDelivery, Media $attachment): ?string
    {
        return match (true) {
            self::isInCosting($stockDelivery, $attachment) => __('This document is already used in the costing: correct the costs and keep the document'),
            $stockDelivery->is_costed && self::isCostingInvoice($stockDelivery, $attachment) => self::closedReason(),
            default => null,
        };
    }

    public static function closedReason(): string
    {
        return __('The costing is closed: reopen it with Update costing before changing its invoices');
    }

    /**
     * Tells who uploads a file that is already a costing invoice that it was not filed as the type they chose.
     *
     * @throws ValidationException
     */
    public static function refuseUnlessFiledAs(StockDelivery $stockDelivery, Media $attachment, string $scope): void
    {
        $filedAs = ReadStockDeliveryInvoice::pivot($stockDelivery, $attachment)->value('scope');

        if ($filedAs !== $scope) {
            throw ValidationException::withMessages([
                'attachments' => self::lockedReason($stockDelivery, $attachment) ?? __('This file is already on this delivery as :type: remove it first, or change its type in Attachments', ['type' => PurchaseOrderAttachmentScopeEnum::labels()[$filedAs] ?? $filedAs]),
            ]);
        }
    }

    /**
     * @param  array{reason: string}  $modelData
     *
     * @throws ValidationException
     */
    public function handle(StockDelivery|StockDeliveryCost $model, Media $attachment, array $modelData): void
    {
        DB::transaction(function () use ($model, $attachment, $modelData) {
            $stockDelivery = StockDelivery::lockForUpdate()->findOrFail($model instanceof StockDeliveryCost ? $model->stock_delivery_id : $model->id);
            $attached      = $model->attachments()->where('media.id', $attachment->id)->first();
            abort_unless((bool) $attached, 404);

            $lockedReason = $model instanceof StockDeliveryCost
                ? ($stockDelivery->is_costed ? self::closedReason() : null)
                : self::lockedReason($stockDelivery, $attachment);

            if ($lockedReason) {
                throw ValidationException::withMessages(['attachment' => $lockedReason]);
            }

            $model->attachments()->detach($attachment->id);

            self::audit($stockDelivery, 'attachment_removed', [
                'file'     => $attached->name ?: $attached->file_name,
                'caption'  => $attached->pivot->caption,
                'type'     => $attached->pivot->scope,
                'media_id' => $attachment->id,
                ...($model instanceof StockDeliveryCost ? ['cost' => $model->label ?: $model->type->value, 'cost_id' => $model->id] : []),
            ], ['reason' => $modelData['reason']]);
        });
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public static function audit(StockDelivery $stockDelivery, string $event, array $old, array $new): void
    {
        $stockDelivery->auditEvent     = $event;
        $stockDelivery->isCustomEvent  = true;
        $stockDelivery->auditCustomOld = $old;
        $stockDelivery->auditCustomNew = $new;
        Event::dispatch(new AuditCustom($stockDelivery));
        $stockDelivery->isCustomEvent  = false;
        $stockDelivery->auditCustomOld = $stockDelivery->auditCustomNew = [];
    }

    public function inStockDelivery(StockDelivery $stockDelivery, Media $attachment, ActionRequest $request): void
    {
        $this->remove($stockDelivery, $stockDelivery, $attachment, $request);
    }

    public function inStockDeliveryCost(StockDeliveryCost $stockDeliveryCost, Media $attachment, ActionRequest $request): void
    {
        $this->remove($stockDeliveryCost->stockDelivery, $stockDeliveryCost, $attachment, $request);
    }

    private function remove(StockDelivery $stockDelivery, StockDelivery|StockDeliveryCost $model, Media $attachment, ActionRequest $request): void
    {
        $this->stockDelivery = $stockDelivery;
        $this->model         = $model;
        $this->attachment    = $attachment;
        $this->initialisation($stockDelivery->organisation, $request);

        $this->handle($model, $attachment, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
