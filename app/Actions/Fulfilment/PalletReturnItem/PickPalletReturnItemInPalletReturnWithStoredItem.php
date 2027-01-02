<?php

/*
 * author Arya Permana - Kirin
 * created on 10-02-2025-13h-08m
 * GitHub: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Fulfilment\PalletReturnItem;

use App\Actions\Fulfilment\PickingSession\AutoFinishPickingFulfilmentPickingSession;
use App\Actions\Fulfilment\PickingSession\CalculateFulfilmentPickingSessionPicks;
use App\Actions\Fulfilment\PalletReturn\SetStoredItemReturnAutoServices;
use App\Actions\Fulfilment\PalletReturn\UpdatePalletReturn;
use App\Actions\Fulfilment\PalletStoredItem\SetPalletStoredItemStateToReturned;
use App\Actions\Fulfilment\StoredItemMovement\StoreStoredItemMovementFromPicking;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithFulfilmentWarehouseEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Http\Resources\Fulfilment\PalletReturnItemResource;
use App\Http\Resources\Fulfilment\PalletReturnItemUIResource;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\PalletReturnItem;
use App\Models\Fulfilment\PalletStoredItem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use App\Models\SysAdmin\User;

class PickPalletReturnItemInPalletReturnWithStoredItem extends OrgAction
{
    use WithFulfilmentWarehouseEditAuthorisation;
    use WithActionUpdate;


    /**
     * The picked quantity sent is a total, worked out from what the picker's screen last showed. The pallet's stock row is
     * locked and the line read again before anything is counted, so the same pick sent twice takes the stock once, and a
     * total lower than what is already picked changes nothing (INI-697). The return is always locked before the pallet's
     * stock: every pick recounts the charges of its return, and two lines picked at once deadlocked on them.
     *
     * @throws \Throwable
     */
    public function handle(PalletReturnItem $palletReturnItem, array $modelData, ?User $user = null): PalletReturnItem
    {
        return DB::transaction(function () use ($palletReturnItem, $modelData, $user) {
            PalletReturn::whereKey($palletReturnItem->pallet_return_id)->lockForUpdate()->first();
            $palletStoredItemQuantity = PalletStoredItem::whereKey($palletReturnItem->pallet_stored_item_id)->lockForUpdate()->firstOrFail()->quantity;
            $palletReturnItem->refresh();

            $previousPickedQuantity = (float) ($palletReturnItem->quantity_picked ?? 0);
            $quantity = (float) Arr::get($modelData, 'quantity_picked', 0);
            $maxPickableQuantity = max(0, (float) $palletReturnItem->quantity_ordered - (float) ($palletReturnItem->quantity_not_picked ?? 0));
            $maxQuantityInPallet = $previousPickedQuantity + max(0, (float) $palletStoredItemQuantity);
            $quantity = max($previousPickedQuantity, min(max(0, $quantity), $maxPickableQuantity, $maxQuantityInPallet));
            $movementQuantity = $quantity - $previousPickedQuantity;
            data_set($modelData, 'quantity_picked', $quantity);

            if ($user && !$palletReturnItem->palletReturn->packer_user_id) {
                UpdatePalletReturn::run($palletReturnItem->palletReturn, [
                    'packer_user_id' => $user->id
                ]);
            }

            $this->update($palletReturnItem, $modelData);

            if ($movementQuantity > 0) {
                StoreStoredItemMovementFromPicking::run($palletReturnItem, [
                    'quantity' => $movementQuantity
                ]);
            }

            if ($quantity > 0 && $palletReturnItem->palletStoredItem->refresh()->quantity <= 0) {
                SetPalletStoredItemStateToReturned::run($palletReturnItem->palletStoredItem);
            }

            SetStoredItemReturnAutoServices::run($palletReturnItem->palletReturn, true);

            if ($palletReturnItem->picking_session_id) {
                $pickingSession = $palletReturnItem->pickingSession;
                if ($pickingSession) {
                    new CalculateFulfilmentPickingSessionPicks()->action($pickingSession);
                    new AutoFinishPickingFulfilmentPickingSession()->action($pickingSession);
                }
            }

            return $palletReturnItem;
        });
    }

    public function rules(): array
    {
        return [
            'quantity_picked'       => ['sometimes', 'numeric', 'min:0'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function asController(PalletReturnItem $palletReturnItem, ActionRequest $request): PalletReturnItem
    {

        $this->initialisationFromWarehouse($palletReturnItem->palletReturn->warehouse, $request);

        $user = $request->user() instanceof User ? $request->user() : null;
        return $this->handle($palletReturnItem, $this->validatedData, $user);
    }

    /**
     * @throws \Throwable
     */
    public function action(PalletReturnItem $palletReturnItem, array $modelData): PalletReturnItem
    {
        $this->asAction = true;
        $this->initialisationFromFulfilment($palletReturnItem->palletReturn->fulfilment, $modelData);

        return $this->handle($palletReturnItem, $this->validatedData);
    }

    public function jsonResponse(PalletReturnItem $palletReturnItem, ActionRequest $request): PalletReturnItemResource|PalletReturnItemUIResource
    {
        return PalletReturnItemUIResource::make($palletReturnItem);
    }
}
