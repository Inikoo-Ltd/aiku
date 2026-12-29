<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Oct 2025 22:17:08 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Organisation\Hydrators;

use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class OrganisationHydrateOrderStatePacked implements ShouldBeUnique
{
    use AsAction;

    public function getJobUniqueId(int $organisationID): string
    {
        return (string) $organisationID;
    }

    public function handle(int $organisationID): void
    {
        $organisation = Organisation::find($organisationID);
        if (!$organisation) {
            return;
        }

        $packedOrders = $organisation->orders()
            ->where('state', OrderStateEnum::PACKED)
            ->selectRaw('count(*) as total, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersPackedToday = $organisation->orders()
            ->whereDate('packed_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_packed'              => $packedOrders->total,
            'orders_state_packed_amount_org_currency' => $packedOrders->org_amount ?: 0,
            'orders_state_packed_amount_grp_currency' => $packedOrders->grp_amount ?: 0,

            'number_orders_packed_today'              => $ordersPackedToday->total,
            'orders_packed_today_amount_org_currency' => $ordersPackedToday->org_amount ?: 0,
            'orders_packed_today_amount_grp_currency' => $ordersPackedToday->grp_amount ?: 0,
        ];

        $organisation->orderHandlingStats()->update($stats);
    }


}
