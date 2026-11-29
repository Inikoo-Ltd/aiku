<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 19 Sept 2025 02:58:02 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Redirects;

use App\Actions\OrgAction;
use App\Models\Dispatching\DeliveryNote;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class RedirectDeliveryNotesLink extends OrgAction
{
    /**
     * INI-484. A note worked in another company's warehouse opens on the shop's page for staff who have no access to
     * that company, so the ordering company's staff are not sent to a page they cannot open.
     */
    public function handle(DeliveryNote $deliveryNote, ?string $queryString = null, ?User $user = null): ?RedirectResponse
    {
        if ($deliveryNote->isCrossDispatch() && !$user?->isAuthorisedInOrganisation($deliveryNote->organisation_id)) {
            $url = route('grp.org.shops.show.ordering.delivery-notes.show', [
                $deliveryNote->shop->organisation->slug,
                $deliveryNote->shop->slug,
                $deliveryNote->slug
            ]);
        } else {
            $url = route('grp.org.warehouses.show.dispatching.delivery_notes.show', [
                $deliveryNote->organisation->slug,
                $deliveryNote->warehouse->slug,
                $deliveryNote->slug
            ]);
        }

        return Redirect::to($url.($queryString ? '?'.$queryString : ''));
    }



    public function asController(DeliveryNote $deliveryNote, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromShop($deliveryNote->shop, $request);

        return $this->handle($deliveryNote, $request->getQueryString(), $request->user());
    }

}
