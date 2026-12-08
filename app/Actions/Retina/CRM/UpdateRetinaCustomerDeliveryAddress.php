<?php

/*
 * author Arya Permana - Kirin
 * created on 17-01-2025-09h-19m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Retina\CRM;

use App\Actions\CRM\Customer\UpdateCustomerDeliveryAddress;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Models\CRM\Customer;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class UpdateRetinaCustomerDeliveryAddress extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;

    public function handle(Customer $customer, array $modelData): Customer
    {
        return UpdateCustomerDeliveryAddress::run($customer, $modelData);

    }

    public function rules(): array
    {
        return [
            'delivery_address_id'         => ['sometimes', 'nullable', Rule::exists('model_has_addresses', 'address_id')->where('model_type', 'Customer')->where('model_id', $this->customer->id)],
        ];
    }

    public function asController(Customer $customer, ActionRequest $request): void
    {
        $this->initialisation($request);

        $this->handle($this->customer, $this->validatedData);
    }

    public function action(Customer $customer, array $modelData): Customer
    {
        $this->asAction = true;
        $this->initialisationFulfilmentActions($customer->fulfilmentCustomer, $modelData);

        return $this->handle($customer, $this->validatedData);
    }
}
