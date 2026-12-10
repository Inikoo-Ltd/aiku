<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\ExportProof;

use App\Actions\Helpers\Media\AttachAttachmentToModel;
use App\Actions\OrgAction;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;

/**
 * Uploads a proof of export from the Exports without proof list, for accounts and the shop's order staff (INI-726)
 */
class AttachOrderExportProof extends OrgAction
{
    private Order $order;

    public function handle(Order $order, array $modelData): void
    {
        AttachAttachmentToModel::make()->action($order, [
            'attachments' => $modelData['attachments'],
            'scope'       => Order::EXPORT_PROOF_ATTACHMENT_SCOPE,
        ]);
    }

    /**
     * Only orders of the Exports without proof list: they are dispatched, so their tax can no longer move
     */
    public static function canAttach(User $user, Order $order): bool
    {
        if (!Order::whereKey($order->id)->exportedWithoutOurShipment()->exists()) {
            return false;
        }

        return $user->authTo([
            "accounting.$order->organisation_id.edit",
            "orders.$order->shop_id.edit",
        ]);
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::canAttach($request->user(), $this->order);
    }

    public function rules(): array
    {
        return [
            'attachments'   => ['required', 'array'],
            'attachments.*' => ['required', 'file', 'max:50000'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'attachments.*.max' => __('Each file must be 50 MB or smaller'),
        ];
    }

    public function getValidationAttributes(): array
    {
        return ['attachments.*' => __('file')];
    }

    public function asController(Order $order, ActionRequest $request): void
    {
        $this->order = $order;
        $this->initialisation($order->organisation, $request);

        $this->handle($order, $this->validatedData);
    }
}
