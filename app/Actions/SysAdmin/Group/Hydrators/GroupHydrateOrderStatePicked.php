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

class GroupHydrateOrderStatePicked implements ShouldBeUnique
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

        $pickedOrders = $group->orders()
            ->where('state', OrderStateEnum::PICKED)
            ->selectRaw('count(*) as total, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersPickedToday = $group->orders()
            ->whereDate('picked_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_picked'              => $pickedOrders->total,
            'orders_state_picked_amount_grp_currency' => $pickedOrders->grp_amount ?: 0,

            'number_orders_picked_today'              => $ordersPickedToday->total,
            'orders_picked_today_amount_grp_currency' => $ordersPickedToday->grp_amount ?: 0,
        ];

        $group->orderHandlingStats()->update($stats);
    }


}
