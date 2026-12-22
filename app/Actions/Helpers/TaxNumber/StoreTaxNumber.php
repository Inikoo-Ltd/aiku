<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 25 Mar 2023 17:48:12 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\TaxNumber;

use App\Actions\CRM\Customer\CompanyIdLabels;
use App\Actions\Helpers\TaxNumber\Concerns\HasTaxNumberType;
use App\Enums\Helpers\TaxNumber\TaxNumberTypeEnum;
use App\Models\Accounting\Invoice;
use App\Models\CRM\Customer;
use App\Models\Helpers\Country;
use App\Models\Helpers\TaxNumber;
use App\Models\Catalogue\Shop;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreTaxNumber
{
    use AsAction;
    use HasTaxNumberType;

    public function handle(Shop|Customer|Invoice $owner, array $modelData = [], bool $strict = true): TaxNumber
    {
        $adoszam = Arr::pull($modelData, 'adoszam');

        $country = Country::find($modelData['country_id']);
        if ($country) {
            data_set($modelData, 'country_code', $country->code, false);
            data_set($modelData, 'type', $this->getTaxNumberType($country), false);

        }
        data_set($modelData, 'checksum', hash('sha512', implode('', [
            Arr::get($modelData, 'number', ''),
            Arr::get($modelData, 'country_id', '')
        ])));



        /** @var TaxNumber $taxNumber */
        $taxNumber = $owner->taxNumber()->create($modelData);

        if ($strict) {
            if ($taxNumber->type == TaxNumberTypeEnum::EU_VAT) {
                $taxNumber = ValidateEuropeanTaxNumber::run($taxNumber);
            } elseif ($taxNumber->type == TaxNumberTypeEnum::GB_VAT) {
                $taxNumber = ValidateGBTaxNumber::run($taxNumber);
            }
        }

        CompanyIdLabels::keepAdoszam($owner, $adoszam, $taxNumber->number);

        return $taxNumber;
    }

}
