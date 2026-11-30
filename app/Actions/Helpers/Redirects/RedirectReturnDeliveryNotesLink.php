<?php

/*
 * author Louis Perez
 * created on 11-05-2026-15h-51m
 * github: https://github.com/louis-perez
 * copyright 2026
*/

namespace App\Actions\Helpers\Redirects;

use App\Actions\OrgAction;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class RedirectReturnDeliveryNotesLink extends OrgAction
{
    /**
     * INI-484. A return to another company's warehouse opens on the shop's page for staff who cannot open that
     * warehouse's returns.
     */
    public function handle(ReturnDeliveryNote $returnDeliveryNote, ?User $user = null): ?RedirectResponse
    {
        if ($returnDeliveryNote->organisation_id !== $returnDeliveryNote->shop->organisation_id
            && !$user?->authTo(["incoming.{$returnDeliveryNote->warehouse_id}.view", "returns.{$returnDeliveryNote->warehouse_id}"])) {
            $url = route('grp.org.shops.show.ordering.return_delivery_notes.show', [
                $returnDeliveryNote->shop->organisation->slug,
                $returnDeliveryNote->shop->slug,
                $returnDeliveryNote->slug
            ]);
        } else {
            $url = route('grp.org.warehouses.show.incoming.return_delivery_notes.show', [
                $returnDeliveryNote->organisation->slug,
                $returnDeliveryNote->warehouse->slug,
                $returnDeliveryNote->slug
            ]);
        }
        return Redirect::to($url);
    }



    public function asController(ReturnDeliveryNote $returnDeliveryNote, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromShop($returnDeliveryNote->shop, $request);

        return $this->handle($returnDeliveryNote, $request->user());
    }

}
