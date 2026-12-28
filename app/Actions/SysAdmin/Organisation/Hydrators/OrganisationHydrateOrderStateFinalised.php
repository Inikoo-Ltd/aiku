<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Oct 2025 22:10:08 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Organisation\Hydrators;

use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class OrganisationHydrateOrderStateFinalised implements ShouldBeUnique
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

        $finalisedOrders = $organisation->orders()
            ->where('state', OrderStateEnum::FINALISED)
            ->selectRaw('count(*) as total, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersFinalisedToday = $organisation->orders()
            ->whereDate('finalised_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_finalised'              => $finalisedOrders->total,
            'orders_state_finalised_amount_org_currency' => $finalisedOrders->org_amount ?: 0,
            'orders_state_finalised_amount_grp_currency' => $finalisedOrders->grp_amount ?: 0,

            'number_orders_finalised_today'              => $ordersFinalisedToday->total,
            'orders_finalised_today_amount_org_currency' => $ordersFinalisedToday->org_amount ?: 0,
            'orders_finalised_today_amount_grp_currency' => $ordersFinalisedToday->grp_amount ?: 0,
        ];

        $organisation->orderHandlingStats()->update($stats);
    }


}
