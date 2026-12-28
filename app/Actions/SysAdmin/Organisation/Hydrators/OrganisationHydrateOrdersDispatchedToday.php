<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Oct 2025 22:04:55 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Organisation\Hydrators;

use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class OrganisationHydrateOrdersDispatchedToday implements ShouldBeUnique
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

        $today = Carbon::today();

        $ordersDispatchedToday = $organisation->orders()
            ->where('dispatched_at', '>=', $today)
            ->where('dispatched_at', '<', $today->copy()->addDay())
            ->selectRaw('count(*) as total, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_dispatched_today'              => $ordersDispatchedToday->total,
            'orders_dispatched_today_amount_org_currency' => $ordersDispatchedToday->org_amount ?: 0,
            'orders_dispatched_today_amount_grp_currency' => $ordersDispatchedToday->grp_amount ?: 0,
        ];

        $organisation->orderHandlingStats()->update($stats);
    }


}
