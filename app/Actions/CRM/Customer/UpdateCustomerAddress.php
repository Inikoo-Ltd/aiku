<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer;

use App\Actions\Helpers\Address\UpdateAddress;
use App\Actions\OrgAction;
use App\Models\CRM\Customer;
use App\Models\Helpers\Country;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Traits\Authorisations\WithCustomerAddressEditAuthorisation;

class UpdateCustomerAddress extends OrgAction
{
    use WithCustomerAddressEditAuthorisation;

    public function handle(Customer $customer, array $modelData): void
    {
        $addressData = Arr::get($modelData, 'address');
        $countryCode = Country::find($addressData['country_id'])->code;
        data_set($addressData, 'country_code', $countryCode);
        $label = isset($addressData['label']) ? $addressData['label'] : null;
        unset($addressData['label']);
        unset($addressData['can_edit']);
        unset($addressData['can_delete']);
        $address = $customer->addresses()->where('addresses.id', Arr::get($addressData, 'id'))->first();
        if (!$address) {
            throw ValidationException::withMessages(['address' => __('validation.exists', ['attribute' => 'address'])]);
        }

        $previousDeliveryChecksum = $address->id == $customer->delivery_address_id ? $address->getChecksum() : null;

        $updatedAddress     = UpdateAddress::run($address, $addressData);
        $pivotData['label'] = $label;
        $customer->addresses()->updateExistingPivot(
            $updatedAddress->id,
            $pivotData
        );

        if ($previousDeliveryChecksum) {
            UpdateCustomer::basketsFollowTheDefaultDeliveryAddress($customer->refresh(), $previousDeliveryChecksum);
        }
    }

    public function rules(): array
    {
        return [
            'address'             => ['sometimes'],
        ];
    }



    public function asController(Customer $customer, ActionRequest $request): void
    {
        $this->scope = $customer;
        $this->initialisationFromShop($customer->shop, $request);

        $this->handle($customer, $this->validatedData);
    }


    public function action(Customer $customer, $modelData): void
    {
        $this->asAction = true;
        $this->initialisationFromShop($customer->shop, $modelData);

        $this->handle($customer, $this->validatedData);
    }
}
