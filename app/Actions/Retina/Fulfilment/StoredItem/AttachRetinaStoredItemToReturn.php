<?php

/*
 * author Arya Permana - Kirin
 * created on 19-03-2025-09h-00m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Retina\Fulfilment\StoredItem;

use App\Actions\Fulfilment\StoredItem\AttachStoredItemToReturn;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\PalletStoredItem;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class AttachRetinaStoredItemToReturn extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;

    private PalletReturn $palletReturn;

    private PalletStoredItem $palletStoredItem;

    public function handle(PalletReturn $palletReturn, PalletStoredItem $palletStoredItem, array $modelData)
    {
        AttachStoredItemToReturn::run($palletReturn, $palletStoredItem, $modelData);
    }

    public function rules(): array
    {
        return [
            'quantity_ordered' => ['required', 'numeric', 'min:0', 'max:'.$this->palletStoredItem->getMaxQuantityForReturn($this->palletReturn)]
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'quantity_ordered.max' => __('Only :max available on this pallet, the rest is already reserved by other open returns.'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if ($this->palletReturn->state !== PalletReturnStateEnum::IN_PROCESS) {
            $validator->errors()->add('quantity_ordered', __('This order was already submitted and can no longer be changed here.'));
        }
    }

    public function asController(PalletReturn $palletReturn, PalletStoredItem $palletStoredItem, ActionRequest $request)
    {
        $this->palletReturn = $palletReturn;
        $this->palletStoredItem = $palletStoredItem;
        $this->initialisation($request);

        $this->handle($palletReturn, $palletStoredItem, $this->validatedData);
    }

    public function action(PalletReturn $palletReturn, PalletStoredItem $palletStoredItem, array $modelData, int $hydratorsDelay = 0)
    {
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->palletReturn = $palletReturn;
        $this->palletStoredItem = $palletStoredItem;
        $this->initialisationFulfilmentActions($palletReturn->fulfilmentCustomer, $modelData);

        $this->handle($palletReturn, $palletStoredItem, $this->validatedData);
    }
}
