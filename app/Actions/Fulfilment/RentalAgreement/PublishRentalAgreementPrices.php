<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 22:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\RentalAgreement;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentShopEditAuthorisation;
use App\Models\Fulfilment\RentalAgreement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * Saved apart from UpdateRentalAgreement, which also rewrites the clauses and recalculates the current bill.
 */
class PublishRentalAgreementPrices extends OrgAction
{
    use WithFulfilmentShopEditAuthorisation;

    public function handle(RentalAgreement $rentalAgreement, bool $published): RentalAgreement
    {
        $wasPublished = $rentalAgreement->hasPublishedPrices();
        if ($wasPublished === $published) {
            return $rentalAgreement;
        }

        RentalAgreement::withoutTimestamps(fn () => $rentalAgreement->update(['data->agreed_prices_published' => $published]));

        $customer                 = $rentalAgreement->fulfilmentCustomer->customer;
        $customer->auditEvent     = 'update';
        $customer->isCustomEvent  = true;
        $customer->auditCustomOld = ['agreed_prices_published' => $wasPublished];
        $customer->auditCustomNew = ['agreed_prices_published' => $published];
        Event::dispatch(new AuditCustom($customer));

        return $rentalAgreement;
    }

    public function rules(): array
    {
        return [
            'agreed_prices_published' => ['required', 'boolean'],
        ];
    }

    public function asController(RentalAgreement $rentalAgreement, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromShop($rentalAgreement->fulfilment->shop, $request);
        $this->handle($rentalAgreement, (bool) $this->validatedData['agreed_prices_published']);

        return Redirect::back();
    }
}
