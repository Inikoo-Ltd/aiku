<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Shipment;

use App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer;
use App\Actions\Comms\Email\SendDispatchedReplacementOrderEmailToCustomer;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateShipments;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateShipments;
use App\Actions\OrgAction;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipment;
use App\Models\Dispatching\Shipper;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * HELP-5383. A note cannot be dispatched without a shipment, and pallet carriers often give the number later. The
 * shipment is changed in place, as its cost, cross-dispatch charge and carrier invoice lines hang off it, and the
 * customer gets the dispatch email again with the corrected details.
 */
class CorrectShipmentTracking extends OrgAction
{
    use WithShipmentWorkAuthorisation;

    /**
     * @param array{shipper_id: int, tracking: string} $modelData
     * @throws \Throwable
     */
    public function handle(Shipment $shipment, array $modelData, User $user): Shipment
    {
        $deliveryNotes = $shipment->deliveryNotes()->get();

        if ($deliveryNotes->isEmpty() || !$deliveryNotes->every(fn (DeliveryNote $deliveryNote) => $deliveryNote->canCorrectTracking())) {
            throw ValidationException::withMessages([
                'message' => __('The tracking can be corrected only on a dispatched delivery note whose tracking was not sent to a sales channel.')
            ]);
        }

        $oldShipper = $shipment->shipper;
        if ($oldShipper->api_shipper || $shipment->combined_label_url) {
            throw ValidationException::withMessages([
                'message' => __('This tracking number came from the carrier with its label, so it cannot be changed.')
            ]);
        }

        $tracking = trim($modelData['tracking']);
        $shipper  = Shipper::findOrFail($modelData['shipper_id']);

        if ($tracking === $shipment->tracking && $shipper->id === $oldShipper->id) {
            return $shipment;
        }

        StoreShipment::make()->guardFillerTracking($deliveryNotes->first(), $tracking);

        if ($shipper->id !== $oldShipper->id && ($shipper->api_shipper || !$shipper->status)) {
            throw ValidationException::withMessages([
                'shipper' => __('Choose an active carrier whose tracking numbers are typed by hand.')
            ]);
        }

        DB::transaction(function () use ($shipment, $deliveryNotes, $shipper, $oldShipper, $tracking, $user) {
            foreach ($deliveryNotes as $deliveryNote) {
                if ($shipper->id !== $oldShipper->id) {
                    StoreShipment::make()->guardCorrectedShipper($deliveryNote, $shipper, $user);
                }

                $deliveryNote->auditEvent     = 'tracking_corrected';
                $deliveryNote->isCustomEvent  = true;
                $deliveryNote->auditCustomOld = ['shipper' => $oldShipper->name, 'tracking' => $shipment->tracking];
                $deliveryNote->auditCustomNew = ['shipper' => $shipper->name, 'tracking' => $tracking];
                Event::dispatch(new AuditCustom($deliveryNote));
            }

            $shipment->update([
                'shipper_id'    => $shipper->id,
                'trade_as'      => $shipper->trade_as,
                'tracking'      => $tracking,
                'trackings'     => [$tracking],
                'tracking_urls' => [],
            ]);
        });

        foreach ($deliveryNotes as $deliveryNote) {
            DeliveryNoteHydrateShipments::run($deliveryNote->id);
            foreach ($deliveryNote->orders as $order) {
                OrderHydrateShipments::run($order->id);
            }
            $this->emailCustomer($deliveryNote);
        }

        return $shipment->refresh();
    }

    private function emailCustomer(DeliveryNote $deliveryNote): void
    {
        if ($deliveryNote->type === DeliveryNoteTypeEnum::REPLACEMENT) {
            SendDispatchedReplacementOrderEmailToCustomer::dispatch($deliveryNote);

            return;
        }

        foreach ($deliveryNote->orders as $order) {
            SendDispatchedOrderEmailToCustomer::dispatch($order, $deliveryNote);
        }
    }

    public function rules(): array
    {
        return [
            'shipper_id' => [
                'required',
                'integer',
                Rule::exists(Shipper::class, 'id')
                    ->where('organisation_id', $this->organisation->id)
                    ->whereNull('deleted_at'),
            ],
            'tracking'   => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function asController(Shipment $shipment, ActionRequest $request): void
    {
        $this->initialisation($shipment->organisation, $request);

        $this->handle($shipment, $this->validatedData, $request->user());
    }
}
