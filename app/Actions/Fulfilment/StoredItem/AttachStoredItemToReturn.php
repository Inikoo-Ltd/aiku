<?php

/*
 * author Arya Permana - Kirin
 * created on 07-02-2025-10h-24m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Fulfilment\StoredItem;

use App\Actions\Fulfilment\FulfilmentCustomer\StoreRetinaFulfilmentCustomerNotification;
use App\Actions\Fulfilment\PalletReturn\SetStoredItemReturnAutoServices;
use App\Actions\OrgAction;
use App\Enums\Fulfilment\Pallet\PalletStatusEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\PalletReturnItem;
use App\Models\Fulfilment\PalletStoredItem;
use App\Notifications\Work\WorkNotifier;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

class AttachStoredItemToReturn extends OrgAction
{
    private PalletReturn $palletReturn;

    private PalletStoredItem $palletStoredItem;

    public function handle(PalletReturn $palletReturn, PalletStoredItem $palletStoredItem, array $modelData)
    {
        $quantityOrdered = Arr::pull($modelData, 'quantity_ordered');
        $pickingSessionId = Arr::pull($modelData, 'picking_session_id');
        $existingPalletReturnItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
            ->where('pallet_stored_item_id', $palletStoredItem->id)
            ->first();

        if (!$pickingSessionId) {
            $pickingSessionId = PalletReturnItem::query()
                ->where('pallet_return_id', $palletReturn->id)
                ->whereNotNull('picking_session_id')
                ->value('picking_session_id');
        }

        if ($quantityOrdered == 0) {
            if ($existingPalletReturnItem) {
                $existingPalletReturnItem->delete();
            }
        } else {
            if ($existingPalletReturnItem) {
                $updateData = [
                    'quantity_ordered' => $quantityOrdered
                ];

                if ($pickingSessionId && !$existingPalletReturnItem->picking_session_id) {
                    $updateData['picking_session_id'] = $pickingSessionId;
                }

                $existingPalletReturnItem->update($updateData);
            } else {
                if ($palletStoredItem->storedItem->state === StoredItemStateEnum::DISCONTINUED) {
                    throw ValidationException::withMessages(['quantity_ordered' => __('The SKO ":reference" is :state and cannot be added to a return.', ['reference' => $palletStoredItem->storedItem->reference, 'state' => $palletStoredItem->storedItem->state->labelGenerated()])]);
                }
                $palletReturn->storedItems()->attach(
                    [
                        $palletStoredItem->storedItem->id => [
                        'type'                 => 'StoredItem',
                        'pallet_id'            => $palletStoredItem->pallet_id,
                        'pallet_stored_item_id' => $palletStoredItem->id,
                        'quantity_ordered'      => $quantityOrdered,
                        'picking_location_id'   => $palletStoredItem->pallet->location_id,
                        'picking_session_id'    => $pickingSessionId,
                        ]
                    ]
                );
            }
        }
        WorkNotifier::modified($palletReturn, 'lines');
        $palletReturn = SetStoredItemReturnAutoServices::run($palletReturn);
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $fulfilmentId = $this->palletReturn->fulfilment_id;
        $warehouseId  = $this->palletReturn->warehouse_id;

        return $request->user()->authTo([
            "fulfilment-shop.$fulfilmentId.edit",
            "supervisor-fulfilment-shop.$fulfilmentId",
            "fulfilment.$warehouseId.edit",
            "supervisor-incoming.$warehouseId",
            "supervisor-fulfilment.$warehouseId",
        ]);
    }

    public function rules(): array
    {
        return [
            'quantity_ordered' => ['required', 'numeric', 'min:0', 'max:'.$this->palletStoredItem->getMaxQuantityForReturn($this->palletReturn)],
            'picking_session_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'quantity_ordered.max' => __('Only :max available on this pallet, the rest is already reserved by other open returns.'),
        ];
    }

    public function asController(PalletReturn $palletReturn, PalletStoredItem $palletStoredItem, ActionRequest $request)
    {
        $this->palletReturn = $palletReturn;
        $this->palletStoredItem = $palletStoredItem;
        $this->initialisationFromWarehouse($palletReturn->warehouse, $request);

        $oldQuantity = (float) PalletReturnItem::where('pallet_return_id', $palletReturn->id)
            ->where('pallet_stored_item_id', $palletStoredItem->id)
            ->value('quantity_ordered');

        $this->handle($palletReturn, $palletStoredItem, $this->validatedData);

        if (\in_array($palletReturn->state, [PalletReturnStateEnum::SUBMITTED, PalletReturnStateEnum::CONFIRMED], true)) {
            $this->recordStaffChangeAfterSubmit($palletReturn, $palletStoredItem, $oldQuantity, (float) $this->validatedData['quantity_ordered']);
        }
    }

    /**
     * HELP-5053: staff change an order the customer already submitted, so it goes in the order's
     * history and the customer is told, once per quarter hour so a round of edits is one notice.
     */
    private function recordStaffChangeAfterSubmit(PalletReturn $palletReturn, PalletStoredItem $palletStoredItem, float $oldQuantity, float $newQuantity): void
    {
        if ($oldQuantity == $newQuantity) {
            return;
        }

        $line = [
            'sko'    => $palletStoredItem->storedItem->reference,
            'pallet' => $palletStoredItem->pallet->reference,
        ];

        $palletReturn->auditEvent     = 'stored_item_quantity_changed';
        $palletReturn->isCustomEvent  = true;
        $palletReturn->auditCustomOld = [...$line, 'quantity' => $oldQuantity];
        $palletReturn->auditCustomNew = [...$line, 'quantity' => $newQuantity];
        Event::dispatch(new AuditCustom($palletReturn));

        if (Cache::add("pallet-return-changed-by-staff:$palletReturn->id", true, now()->addMinutes(15))) {
            StoreRetinaFulfilmentCustomerNotification::dispatch($palletReturn, [
                'title'    => __('Order :reference changed', ['reference' => $palletReturn->reference]),
                'subtitle' => __('Our team changed the quantities of your order. Please check them.'),
            ])->delay(now()->addMinutes(5));
        }
    }

    public function action(PalletReturn $palletReturn, PalletStoredItem|array $palletStoredItem, array $modelData = [], int $hydratorsDelay = 0)
    {
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;

        if (is_array($palletStoredItem)) {
            $modelData = $palletStoredItem;
            $palletStoredItem = $this->resolvePalletStoredItemFromImport($palletReturn, $modelData);
        }

        $this->palletReturn = $palletReturn;
        $this->palletStoredItem = $palletStoredItem;
        $this->initialisationFromFulfilment($palletReturn->fulfilment, $modelData);

        $this->handle($palletReturn, $palletStoredItem, $this->validatedData);
    }

    private function resolvePalletStoredItemFromImport(PalletReturn $palletReturn, array $modelData): PalletStoredItem
    {
        $reference = Arr::get($modelData, 'reference');

        $palletStoredItem = PalletStoredItem::query()
            ->whereHas('storedItem', function ($query) use ($reference, $palletReturn) {
                $query
                    ->where('reference', $reference)
                    ->where('fulfilment_customer_id', $palletReturn->fulfilment_customer_id);
            })
            ->whereHas('pallet', function ($query) {
                $query->where('status', PalletStatusEnum::STORING);
            })
            ->orderByDesc('quantity')
            ->first();

        if (!$palletStoredItem) {
            throw ValidationException::withMessages([
                'message' => ['reference' => 'stored item does not exist'],
            ]);
        }

        return $palletStoredItem;
    }
}
