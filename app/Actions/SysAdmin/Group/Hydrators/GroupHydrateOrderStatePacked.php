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

class GroupHydrateOrderStatePacked implements ShouldBeUnique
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

        $packedOrders = $group->orders()
            ->where('state', OrderStateEnum::PACKED)
            ->selectRaw('count(*) as total, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersPackedToday = $group->orders()
            ->whereDate('packed_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_packed'              => $packedOrders->total,
            'orders_state_packed_amount_grp_currency' => $packedOrders->grp_amount ?: 0,

            'number_orders_packed_today'              => $ordersPackedToday->total,
            'orders_packed_today_amount_grp_currency' => $ordersPackedToday->grp_amount ?: 0,
        ];

        $group->orderHandlingStats()->update($stats);
    }


}
