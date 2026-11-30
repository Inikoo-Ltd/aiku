<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithAttachmentEditAuthorisation;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
use App\Models\Helpers\Media;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\AgentPayment;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Takes a file off a purchase order, with a reason kept in the order's history (HELP-5034). The file itself is kept.
 * The buying organisation removes any file. The agent's staff, whose changes the buyer is told about, remove only
 * proformas and bank statements, while the order is open. Nobody removes the receipt of a payment that still stands
 * on the order: the payment is removed first.
 */
class RemovePurchaseOrderAttachment extends OrgAction
{
    use WithAttachmentEditAuthorisation;

    public const array AGENT_REMOVABLE_SCOPES = [
        PurchaseOrderAttachmentScopeEnum::PROFORMA->value,
        PurchaseOrderAttachmentScopeEnum::BANK_STATEMENT->value,
    ];

    private PurchaseOrder $purchaseOrder;

    private Media $attachment;

    public function authorize(ActionRequest $request): bool
    {
        $scope = $this->purchaseOrder->attachments()->where('media.id', $this->attachment->id)->first()?->pivot->scope;

        return $this->canRemove($this->purchaseOrder, $request->user(), $scope);
    }

    private function canRemove(PurchaseOrder $purchaseOrder, ?User $user, ?string $scope): bool
    {
        if ($user?->authTo("procurement.$purchaseOrder->organisation_id.edit")) {
            return true;
        }

        return $purchaseOrder->state->isOpen()
            && in_array($scope, self::AGENT_REMOVABLE_SCOPES, true)
            && $this->canChangeAttachments($user, $purchaseOrder);
    }

    /**
     * Uploading a file of the order again, or using it as a payment's receipt, must not turn it into a type the
     * agent's staff can remove.
     */
    public static function keepsItsType(PurchaseOrder $purchaseOrder, Media $media, ?string $newScope): bool
    {
        $attached = $purchaseOrder->attachments()->where('media.id', $media->id)->first();

        return $attached
            && in_array($newScope, self::AGENT_REMOVABLE_SCOPES, true)
            && !in_array($attached->pivot->scope, self::AGENT_REMOVABLE_SCOPES, true);
    }

    /**
     * @return list<int>
     */
    public function removableMediaIds(PurchaseOrder $purchaseOrder, ?User $user): array
    {
        $receipts = self::receiptsInUse($purchaseOrder);

        return $purchaseOrder->attachments()->get()
            ->filter(fn (Media $media) => !in_array($media->id, $receipts, true) && $this->canRemove($purchaseOrder, $user, $media->pivot->scope))
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private static function receiptsInUse(PurchaseOrder $purchaseOrder): array
    {
        return AgentPayment::where('purchase_order_id', $purchaseOrder->id)->whereNotNull('media_id')->pluck('media_id')
            ->merge($purchaseOrder->depositPayments()->whereNotNull('media_id')->pluck('media_id'))
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @param  array{reason: string}  $modelData
     *
     * @throws ValidationException
     */
    public function handle(PurchaseOrder $purchaseOrder, Media $attachment, array $modelData): void
    {
        DB::transaction(function () use ($purchaseOrder, $attachment, $modelData) {
            $attached = $purchaseOrder->attachments()->where('media.id', $attachment->id)->first();
            abort_unless((bool) $attached, 404);

            if (in_array($attachment->id, self::receiptsInUse($purchaseOrder), true)) {
                throw ValidationException::withMessages(['attachment' => __('This file is the receipt of a payment on this order: remove the payment first')]);
            }

            $purchaseOrder->attachments()->detach($attachment->id);

            MarkPurchaseOrderStage::audit($purchaseOrder, 'attachment_removed', [
                'file'     => $attached->name ?: $attached->file_name,
                'caption'  => $attached->pivot->caption,
                'type'     => $attached->pivot->scope,
                'media_id' => $attachment->id,
            ], ['reason' => $modelData['reason']]);
        });
    }

    public function asController(PurchaseOrder $purchaseOrder, Media $attachment, ActionRequest $request): void
    {
        $this->purchaseOrder = $purchaseOrder;
        $this->attachment    = $attachment;
        $this->initialisation($purchaseOrder->organisation, $request);

        $attached = $purchaseOrder->attachments()->where('media.id', $attachment->id)->first();
        $fileName = $attached?->pivot->caption ?: $attached?->file_name;

        $this->handle($purchaseOrder, $attachment, $this->validatedData);

        NotifyBuyerOfAgentStageChange::run($purchaseOrder, $request->user(), fn () => __('File :file removed. Reason: :reason', [
            'file'   => $fileName,
            'reason' => $this->validatedData['reason'],
        ]));
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
