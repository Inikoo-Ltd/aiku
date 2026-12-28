<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Oct 2025 22:01:14 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Group\Hydrators;

use App\Actions\Traits\WithEnumStats;
use App\Models\SysAdmin\Group;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class GroupHydrateOrdersDispatchedToday implements ShouldBeUnique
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

        $today = Carbon::today();

        $ordersDispatchedToday = $group->orders()
            ->where('dispatched_at', '>=', $today)
            ->where('dispatched_at', '<', $today->copy()->addDay())
            ->selectRaw('count(*) as total, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_dispatched_today'              => $ordersDispatchedToday->total,
            'orders_dispatched_today_amount_grp_currency' => $ordersDispatchedToday->grp_amount ?: 0,
        ];

        $group->orderHandlingStats()->update($stats);
    }


}
