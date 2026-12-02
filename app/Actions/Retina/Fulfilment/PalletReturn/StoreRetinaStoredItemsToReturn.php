<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 24 Jan 2024 16:14:16 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Fulfilment\PalletReturn;

use App\Actions\Fulfilment\StoredItem\StoreStoredItemsToReturn;
use App\Actions\RetinaAction;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class StoreRetinaStoredItemsToReturn extends RetinaAction
{
    private PalletReturn $palletReturn;

    public function handle(PalletReturn $palletReturn, array $modelData): PalletReturn
    {
        return StoreStoredItemsToReturn::run($palletReturn, $modelData);
    }


    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if ($this->fulfilmentCustomer->id == $request->route()->parameter('palletReturn')->fulfilmentCustomer->id) {
            return true;
        }

        return false;
    }

    public function rules(): array
    {
        return [
            'stored_items.*.quantity' => ['required', 'integer']
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if ($this->palletReturn->state !== PalletReturnStateEnum::IN_PROCESS) {
            $validator->errors()->add('stored_items', __('This order was already submitted and can no longer be changed here.'));
        }
    }

    public function asController(PalletReturn $palletReturn, ActionRequest $request): PalletReturn
    {
        $this->palletReturn = $palletReturn;
        $this->initialisation($request);
        return $this->handle($palletReturn, $this->validatedData);
    }

    public function action(PalletReturn $palletReturn, array $modelData): PalletReturn
    {
        $this->asAction       = true;
        $this->palletReturn   = $palletReturn;
        $this->initialisationFulfilmentActions($palletReturn->fulfilmentCustomer, $modelData);
        return $this->handle($palletReturn, $this->validatedData);
    }

    public function htmlResponse(PalletReturn $palletReturn, ActionRequest $request): RedirectResponse
    {
        return Redirect::route('retina.fulfilment.storage.pallet_returns.show', [
            'palletReturn'     => $palletReturn->slug
        ]);
    }
}
