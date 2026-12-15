<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Traits\Authorisations;

use App\Actions\Inventory\WarehouseTeam\UI\ShowWarehouseTeam;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;

/**
 * Fulfilment labour is recorded by whoever moves the people: the fulfilment's supervisors and the supervisors of its
 * warehouses (the same people who run the warehouse team section). Everyone who can see the fulfilment can look.
 */
trait WithFulfilmentLabourAuthorisation
{
    public static function canRecordFulfilmentLabour(User $user, Fulfilment $fulfilment): bool
    {
        return $user->authTo(["supervisor-fulfilment-shop.$fulfilment->id"])
            || $fulfilment->warehouses->contains(fn (Warehouse $warehouse) => ShowWarehouseTeam::canManageWarehouseTeam($user, $warehouse));
    }

    public static function canSeeFulfilmentLabour(User $user, Fulfilment $fulfilment): bool
    {
        return $user->authTo([
            "fulfilment-shop.$fulfilment->id.view",
            "fulfilment-shop.$fulfilment->id.edit",
            "accounting.$fulfilment->organisation_id.view",
        ]) || self::canRecordFulfilmentLabour($user, $fulfilment);
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return self::canRecordFulfilmentLabour($request->user(), $this->fulfilment);
    }
}
