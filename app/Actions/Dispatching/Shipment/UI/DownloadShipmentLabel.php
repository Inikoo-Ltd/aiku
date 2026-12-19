<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Dec 2026 21:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Shipment\UI;

use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipment;
use App\Models\Fulfilment\PalletReturn;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\Response;

class DownloadShipmentLabel
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        $shipment = $request->route('shipment');
        if (!$shipment instanceof Shipment) {
            return false;
        }

        $user = $request->user();
        if ($shipment->deliveryNotes()->get()->contains(fn (DeliveryNote $deliveryNote) => $deliveryNote->canBeViewedBy($user))) {
            return true;
        }

        return $shipment->palletReturns()->get()->contains(fn (PalletReturn $palletReturn) => $user->authTo([
            "fulfilment.$palletReturn->warehouse_id.view",
            "fulfilment.$palletReturn->warehouse_id.edit",
            "org-admin.$palletReturn->organisation_id",
        ]));
    }

    public function handle(Shipment $shipment): Response
    {
        abort_unless($shipment->label && $shipment->label_type === ShipmentLabelTypeEnum::PDF, 404);

        return response(base64_decode($shipment->label), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="label-'.$shipment->id.'.pdf"',
        ]);
    }

    public function asController(Shipment $shipment): Response
    {
        return $this->handle($shipment);
    }
}
