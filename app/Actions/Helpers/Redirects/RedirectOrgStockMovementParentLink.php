<?php

/*
 * Author Louis Perez
 * Created on 27-07-2026-14h-22m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Helpers\Redirects;

use App\Actions\OrgAction;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\OrgStockMovement;
use App\Models\Production\JobOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class RedirectOrgStockMovementParentLink extends OrgAction
{
    public function handle(OrgStockMovement $orgStockMovement): ?RedirectResponse
    {
        $parent = $orgStockMovement->parent;

        $url        = 'grp.org.warehouses.show.dispatching.delivery_notes.show';
        $parameter  = [
            $parent->organisation->slug,
            $parent->warehouse?->slug,
            $parent->slug
        ];

        if ($parent instanceof ReturnDeliveryNote) {
            $url = 'grp.org.warehouses.show.incoming.return_delivery_notes.show';
        } elseif ($parent instanceof JobOrder) {
            $url       = 'grp.org.productions.show.operations.job-orders.show';
            $parameter = [
                $parent->organisation->slug,
                $parent->production->slug,
                $parent->slug
            ];
        } elseif ($parent instanceof StockDelivery) {
            $url = 'grp.org.procurement.stock_deliveries.show';
            $parameter = [
                $parent->organisation->slug,
                $parent->slug
            ];
        }

        return Redirect::to(route($url, $parameter));
    }



    public function asController(OrgStockMovement $orgStockMovement, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromWarehouse($orgStockMovement->warehouse, $request);

        return $this->handle($orgStockMovement);
    }

}
