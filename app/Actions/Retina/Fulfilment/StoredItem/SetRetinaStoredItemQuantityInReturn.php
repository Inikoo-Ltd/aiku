<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Fulfilment\StoredItem;

use App\Actions\Fulfilment\StoredItem\AllocateStoredItemToReturn;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5053: the customer says how many of an SKO they want and Aiku picks the pallets,
 * the same way it does for Shopify, TikTok and the API orders.
 */
class SetRetinaStoredItemQuantityInReturn extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;

    private PalletReturn $palletReturn;

    private StoredItem $storedItem;

    public function handle(PalletReturn $palletReturn, StoredItem $storedItem, array $modelData): void
    {
        AllocateStoredItemToReturn::run($palletReturn, $storedItem, (float) $modelData['quantity_ordered']);
    }

    public function rules(): array
    {
        return [
            'quantity_ordered' => ['required', 'integer', 'min:0', 'max:'.(int) AllocateStoredItemToReturn::freeQuantity($this->palletReturn, $this->storedItem)],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'quantity_ordered.max' => __('Only :max available, the rest is already reserved by other open orders.'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!\in_array($this->palletReturn->state, [PalletReturnStateEnum::IN_PROCESS, PalletReturnStateEnum::SUBMITTED, PalletReturnStateEnum::CONFIRMED], true)) {
            $validator->errors()->add('quantity_ordered', __('This order is already being picked and can no longer be changed. Please contact us.'));
        }

        if ($this->storedItem->fulfilment_customer_id !== $this->palletReturn->fulfilment_customer_id) {
            $validator->errors()->add('quantity_ordered', __('This SKO is not yours.'));
        }
    }

    public function asController(PalletReturn $palletReturn, StoredItem $storedItem, ActionRequest $request): void
    {
        $this->palletReturn = $palletReturn;
        $this->storedItem   = $storedItem;
        $this->initialisation($request);

        $this->handle($palletReturn, $storedItem, $this->validatedData);
    }

    public function action(PalletReturn $palletReturn, StoredItem $storedItem, array $modelData): void
    {
        $this->asAction     = true;
        $this->palletReturn = $palletReturn;
        $this->storedItem   = $storedItem;
        $this->initialisationFulfilmentActions($palletReturn->fulfilmentCustomer, $modelData);

        $this->handle($palletReturn, $storedItem, $this->validatedData);
    }
}
