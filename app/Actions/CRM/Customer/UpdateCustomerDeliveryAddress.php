<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer;

use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\CRM\Customer;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Traits\Authorisations\WithCustomerAddressEditAuthorisation;

class UpdateCustomerDeliveryAddress extends OrgAction
{
    use WithActionUpdate;
    use WithCustomerAddressEditAuthorisation;

    public function handle(Customer $customer, array $modelData): Customer
    {
        if (isset($modelData['delivery_address_id']) && $modelData['delivery_address_id'] != $customer->delivery_address_id) {
            $previousDeliveryChecksum = $customer->deliveryAddress?->getChecksum();

            $customer->delivery_address_id = $modelData['delivery_address_id'];
            $customer->save();

            UpdateCustomer::basketsFollowTheDefaultDeliveryAddress($customer->refresh(), $previousDeliveryChecksum);
        }

        return $customer;
    }

    public function rules(): array
    {
        return [
            'delivery_address_id' => ['sometimes', 'nullable', 'exists:addresses,id'],
        ];
    }

    public function asController(Customer $customer, ActionRequest $request): Customer
    {
        $this->initialisationFromShop($customer->shop, $request);

        return $this->handle($customer, $this->validatedData);
    }


}
