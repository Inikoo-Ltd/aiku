<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 24 Jan 2024 16:14:16 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletDelivery;

use App\Actions\Fulfilment\Fulfilment\Hydrators\FulfilmentHydratePalletDeliveries;
use App\Actions\Inventory\PalletMovement\ReversePalletMovements;
use App\Actions\Fulfilment\FulfilmentCustomer\Hydrators\FulfilmentCustomerHydratePalletDeliveries;
use App\Actions\Fulfilment\Pallet\UpdatePallet;
use App\Actions\Fulfilment\PalletDelivery\Notifications\SendPalletDeliveryNotification;
use App\Actions\Helpers\SerialReference\GetSerialReference;
use App\Actions\Inventory\Warehouse\Hydrators\WarehouseHydratePalletDeliveries;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydratePalletDeliveries;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydratePalletDeliveries;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Enums\Fulfilment\Pallet\PalletStatusEnum;
use App\Enums\Fulfilment\PalletDelivery\PalletDeliveryStateEnum;
use App\Enums\Helpers\SerialReference\SerialReferenceModelEnum;
use App\Http\Resources\Fulfilment\PalletDeliveryResource;
use App\Models\Fulfilment\PalletDelivery;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Actions\Fulfilment\RecurringBillTransaction\DeleteRecurringBillTransaction;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Models\Fulfilment\RecurringBillTransaction;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class ConfirmPalletDelivery extends OrgAction
{
    use WithActionUpdate;

    private PalletDelivery $palletDelivery;
    private bool $sendNotifications = false;

    public function handle(PalletDelivery $palletDelivery): PalletDelivery
    {
        if ($palletDelivery->state == PalletDeliveryStateEnum::IN_PROCESS) {
            SubmitPalletDelivery::run($palletDelivery);
        }

        $isRevertFromReceived = $palletDelivery->state == PalletDeliveryStateEnum::RECEIVED;

        if ($isRevertFromReceived) {
            ReversePalletMovements::run($palletDelivery, request()->user()?->id);
            $this->removeReceivedBilling($palletDelivery);
            $modelData['received_at']       = null;
            $modelData['recurring_bill_id'] = null;
        } else {
            $modelData['confirmed_at'] = now();
            foreach ($palletDelivery->pallets as $pallet) {
                UpdatePallet::run($pallet, [
                    'reference' => GetSerialReference::run(
                        container: $palletDelivery->fulfilmentCustomer,
                        modelType: SerialReferenceModelEnum::PALLET
                    ),
                    'state'     => PalletStateEnum::SUBMITTED,
                    'status'    => PalletStatusEnum::RECEIVING
                ], hydrateParents: false);
                $pallet->generateSlug();
            }
        }


        $modelData['state'] = PalletDeliveryStateEnum::CONFIRMED;

        if (!$palletDelivery->{PalletDeliveryStateEnum::SUBMITTED->value.'_at'}) {
            $modelData[PalletDeliveryStateEnum::SUBMITTED->value.'_at'] = now();
        }

        foreach ($palletDelivery->pallets as $pallet) {
            UpdatePallet::run($pallet, [
                'state'  => PalletStateEnum::CONFIRMED,
                'status' => PalletStatusEnum::RECEIVING,
            ], hydrateParents: false);
        }

        $palletDelivery = $this->update($palletDelivery, $modelData);

        if ($this->sendNotifications) {
            SendPalletDeliveryNotification::dispatch($palletDelivery);
        }

        $palletDelivery = SetPalletDeliveryDate::run($palletDelivery);
        GroupHydratePalletDeliveries::dispatch($palletDelivery->group);
        OrganisationHydratePalletDeliveries::dispatch($palletDelivery->organisation);
        WarehouseHydratePalletDeliveries::dispatch($palletDelivery->warehouse);
        FulfilmentCustomerHydratePalletDeliveries::dispatch($palletDelivery->fulfilmentCustomer);
        FulfilmentHydratePalletDeliveries::dispatch($palletDelivery->fulfilment);

        return $palletDelivery;
    }

    /**
     * Receiving put the delivery's services and goods and each pallet's storage on the customer's
     * current recurring bill; going back to confirmed takes them off again, or receiving once more
     * would bill them twice. Once that bill is no longer current they have been invoiced.
     *
     * @throws ValidationException
     */
    private function removeReceivedBilling(PalletDelivery $palletDelivery): void
    {
        $recurringBill = $palletDelivery->recurringBill;
        if (!$recurringBill) {
            return;
        }

        if ($recurringBill->status != RecurringBillStatusEnum::CURRENT) {
            throw ValidationException::withMessages([
                'state' => __('This delivery has already been invoiced, so it can not go back to confirmed.'),
            ]);
        }

        $palletIds = $palletDelivery->pallets()->pluck('id');

        RecurringBillTransaction::where('recurring_bill_id', $recurringBill->id)
            ->where(function ($query) use ($palletDelivery, $palletIds) {
                $query->where('pallet_delivery_id', $palletDelivery->id)
                    ->orWhere(fn ($query) => $query->where('item_type', 'Pallet')->whereIn('item_id', $palletIds));
            })
            ->get()
            ->each(fn (RecurringBillTransaction $recurringBillTransaction) => DeleteRecurringBillTransaction::make()->action($recurringBillTransaction));
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if (!in_array($this->palletDelivery->state, [
            PalletDeliveryStateEnum::SUBMITTED,
            PalletDeliveryStateEnum::IN_PROCESS,
            PalletDeliveryStateEnum::RECEIVED
        ])) {
            return false;
        }

        return $request->user()->authTo("fulfilment-shop.{$this->fulfilment->id}.edit");
    }

    public function jsonResponse(PalletDelivery $palletDelivery): JsonResource
    {
        return new PalletDeliveryResource($palletDelivery);
    }

    public function asController(PalletDelivery $palletDelivery, ActionRequest $request): PalletDelivery
    {
        $this->palletDelivery    = $palletDelivery;
        $this->sendNotifications = true;
        $this->initialisationFromFulfilment($palletDelivery->fulfilment, $request);

        return $this->handle($palletDelivery);
    }

    public function action(PalletDelivery $palletDelivery, bool $sendNotification = false): PalletDelivery
    {
        $this->asAction          = true;
        $this->palletDelivery    = $palletDelivery;
        $this->sendNotifications = $sendNotification;

        $this->initialisation($palletDelivery->organisation, []);

        return $this->handle($palletDelivery);
    }
}
