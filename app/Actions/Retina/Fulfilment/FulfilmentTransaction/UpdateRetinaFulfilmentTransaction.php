<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 19 Jan 2025 02:07:32 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Fulfilment\FulfilmentTransaction;

use App\Actions\Fulfilment\FulfilmentTransaction\UpdateFulfilmentTransaction;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Models\Fulfilment\FulfilmentTransaction;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class UpdateRetinaFulfilmentTransaction extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;

    private FulfilmentTransaction $fulfilmentTransaction;

    public function handle(FulfilmentTransaction $fulfilmentTransaction, array $modelData): FulfilmentTransaction
    {
        return UpdateFulfilmentTransaction::run($fulfilmentTransaction, $modelData);
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->fulfilmentTransaction->canBeChangedByCustomer()) {
            $validator->errors()->add('quantity', __('This charge can no longer be changed here. Please contact us.'));
        }
    }

    public function asController(FulfilmentTransaction $fulfilmentTransaction, ActionRequest $request)
    {
        $this->fulfilmentTransaction = $fulfilmentTransaction;
        $this->initialisation($request);

        $this->handle($fulfilmentTransaction, $this->validatedData);
    }

    public function action(FulfilmentTransaction $fulfilmentTransaction, array $modelData): FulfilmentTransaction
    {
        $this->asAction              = true;
        $this->fulfilmentTransaction = $fulfilmentTransaction;
        $this->initialisationFulfilmentActions($fulfilmentTransaction->fulfilmentCustomer, $modelData);
        return $this->handle($fulfilmentTransaction, $modelData);
    }
}
