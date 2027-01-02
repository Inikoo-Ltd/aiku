<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 24 Jan 2024 16:14:16 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Fulfilment\FulfilmentTransaction\DeleteFulfilmentTransaction;
use App\Actions\Fulfilment\PickingSession\AutoFinishPackingFulfilmentPickingSession;
use App\Actions\Fulfilment\Fulfilment\Hydrators\FulfilmentHydratePalletReturns;
use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydrateFulfilmentOrders;
use App\Actions\Fulfilment\FulfilmentCustomer\Hydrators\FulfilmentCustomerHydratePalletReturns;
use App\Actions\Fulfilment\FulfilmentCustomer\Hydrators\FulfilmentCustomerHydratePallets;
use App\Actions\Fulfilment\PalletReturn\Notifications\SendPalletReturnNotification;
use App\Actions\Inventory\Warehouse\Hydrators\WarehouseHydratePalletReturns;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydratePalletReturns;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydratePalletReturns;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Enums\Fulfilment\Pallet\PalletStatusEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Http\Resources\Fulfilment\PalletReturnResource;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use App\Models\Fulfilment\PalletReturnItem;
use App\Enums\Fulfilment\PalletReturn\PalletReturnItemStateEnum;
use App\Actions\Fulfilment\PalletReturnItem\UndoPickingPalletFromReturn;
use App\Models\Fulfilment\PalletStoredItem;
use App\Models\Fulfilment\StoredItemMovement;
use App\Enums\Fulfilment\PalletStoredItem\PalletStoredItemStateEnum;
use Illuminate\Validation\ValidationException;

class CancelPalletReturn extends OrgAction
{
    use WithActionUpdate;


    /**
     * The stock rows of the pallets are locked before the stored items are written, the order picking uses, so cancelling
     * one return while another that shares the stock is picked does not deadlock.
     * The state is read after the lock, so a second cancel at the same moment is refused instead of returning the stock twice.
     * $keepCharges: the return was picked and packed outside aiku, so it is charged although nothing is picked here.
     */
    public function handle(PalletReturn $palletReturn, array $modelData, bool $keepCharges = false): PalletReturn
    {
        $palletReturn = DB::transaction(function () use ($palletReturn, $modelData, $keepCharges) {
            PalletReturn::whereKey($palletReturn->id)->lockForUpdate()->first();
            $palletReturn->refresh();

            if (in_array($palletReturn->state, [PalletReturnStateEnum::CANCEL, PalletReturnStateEnum::DISPATCHED])) {
                throw ValidationException::withMessages([
                    'message'   => __('Unable to cancel this pallet return. Invalid current state [:_state]', ['_state' => $palletReturn->state->value])
                ]);
            }

            $modelData[PalletReturnStateEnum::CANCEL->value.'_at']    = now();
            $modelData['state']                                       = PalletReturnStateEnum::CANCEL;

            $nothingPicked = !$palletReturn->items()
                ->where(fn ($query) => $query->where('quantity_picked', '>', 0)->orWhere('state', PalletReturnItemStateEnum::PICKED))
                ->exists();

            if ($palletReturn->type == PalletReturnTypeEnum::PALLET) {
                $palletItems = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
                    ->where('type', 'Pallet')
                    ->get();

                foreach ($palletItems as $palletReturnItem) {
                    if ($palletReturnItem->state === PalletReturnItemStateEnum::PICKED) {
                        UndoPickingPalletFromReturn::run($palletReturnItem);
                    }
                }
            }

            if ($palletReturn->type == PalletReturnTypeEnum::STORED_ITEM) {
                StoredItemMovement::where('pallet_return_id', $palletReturn->id)->delete();
                $palletStoredItems = PalletStoredItem::whereIn('id', $palletReturn->storedItems->pluck('pivot.pallet_stored_item_id'))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $palletReturn->storedItems->sortBy('id')->each(function ($storedItem) use ($palletStoredItems) {
                    $palletStoredItem = $palletStoredItems->get($storedItem->pivot->pallet_stored_item_id);
                    $storedItem->increment('total_quantity', (float) $storedItem->pivot->quantity_picked);
                    if ($palletStoredItem) {
                        $palletStoredItem->increment('quantity', (float) $storedItem->pivot->quantity_picked);
                        if ($palletStoredItem->state === PalletStoredItemStateEnum::RETURNED) {
                            $palletStoredItem->update([
                                'state' => PalletStoredItemStateEnum::ACTIVE,
                            ]);
                        }
                    }
                });
            }

            $palletReturn->pallets()->update([
                'status'            => PalletStatusEnum::STORING,
                'state'             => PalletStateEnum::STORING,
                'pallet_return_id'  => null,
                'set_as_incident_at' => null,
                'incident_report'   => [],
            ]);
            $palletReturn = $this->update($palletReturn, $modelData);
            if ($nothingPicked && !$keepCharges) {
                $this->removeChargesNotYetInvoiced($palletReturn);
            }
            $palletReturn->pallets()->updateExistingPivot($palletReturn->pallets->pluck('id'), [
                'state'  => PalletReturnStateEnum::CANCEL
            ]);
            $palletReturn->refresh();


            GroupHydratePalletReturns::dispatch($palletReturn->group);
            OrganisationHydratePalletReturns::dispatch($palletReturn->organisation);
            WarehouseHydratePalletReturns::dispatch($palletReturn->warehouse);
            FulfilmentCustomerHydratePalletReturns::dispatch($palletReturn->fulfilmentCustomer);
            FulfilmentCustomerHydratePallets::dispatch($palletReturn->fulfilmentCustomer);
            FulfilmentHydratePalletReturns::dispatch($palletReturn->fulfilment);
            if ($palletReturn->customerSalesChannel) {
                CustomerSalesChannelsHydrateFulfilmentOrders::dispatch($palletReturn->customerSalesChannel);
            }
            SendPalletReturnNotification::run($palletReturn);
            return $palletReturn;

        });

        $pickingSessions = $palletReturn->pickingSessions()->get();
        foreach ($pickingSessions as $pickingSession) {
            (new AutoFinishPackingFulfilmentPickingSession())->action($pickingSession);
        }

        return $palletReturn;
    }

    /**
     * A return cancelled before anything was picked is not charged; once picked it is charged in full (TASK-7333).
     * A charge already on an invoiced bill stays, invoiced money is never rewritten.
     */
    private function removeChargesNotYetInvoiced(PalletReturn $palletReturn): void
    {
        foreach ($palletReturn->transactions()->with('recurringBillTransaction.recurringBill')->get() as $transaction) {
            $recurringBill = $transaction->recurringBillTransaction?->recurringBill;

            if ($recurringBill && $recurringBill->status !== RecurringBillStatusEnum::CURRENT) {
                continue;
            }

            DeleteFulfilmentTransaction::run($transaction);
        }
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("fulfilment-shop.{$this->fulfilment->id}.edit");
    }

    public function jsonResponse(PalletReturn $palletReturn): JsonResource
    {
        return new PalletReturnResource($palletReturn);
    }

    public function asController(PalletReturn $palletReturn, ActionRequest $request): PalletReturn
    {

        $this->initialisationFromFulfilment($palletReturn->fulfilment, $request);

        return $this->handle($palletReturn, $this->validatedData);
    }

    public function action(FulfilmentCustomer $fulfilmentCustomer, PalletReturn $palletReturn, bool $keepCharges = false): PalletReturn
    {
        $this->asAction = true;
        $this->initialisationFromFulfilment($fulfilmentCustomer->fulfilment, []);

        return $this->handle($palletReturn, $this->validatedData, $keepCharges);
    }
}
