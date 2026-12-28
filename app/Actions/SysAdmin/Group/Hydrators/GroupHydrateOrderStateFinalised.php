<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Oct 2025 20:34:37 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Group\Hydrators;

use App\Actions\Traits\WithEnumStats;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\SysAdmin\Group;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class GroupHydrateOrderStateFinalised implements ShouldBeUnique
{
    use AsAction;
    use WithEnumStats;


    public string $jobQueue = 'sales';

    public function getJobUniqueId(int $groupID): string
    {
        return $groupID;
    }

    public function handle(int $groupID): void
    {
        $group = Group::find($groupID);
        if (!$group) {
            return;
        }

        $finalisedOrders = $group->orders()
            ->where('state', OrderStateEnum::FINALISED)
            ->selectRaw('count(*) as total, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersFinalisedToday = $group->orders()
            ->whereDate('finalised_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_finalised'              => $finalisedOrders->total,
            'orders_state_finalised_amount_grp_currency' => $finalisedOrders->grp_amount ?: 0,

            'number_orders_finalised_today'              => $ordersFinalisedToday->total,
            'orders_finalised_today_amount_grp_currency' => $ordersFinalisedToday->grp_amount ?: 0,
        ];

        $group->orderHandlingStats()->update($stats);
    }


}
