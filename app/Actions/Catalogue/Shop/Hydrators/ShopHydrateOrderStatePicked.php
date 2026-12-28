<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 25 Feb 2026 19:08:02 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Shop\Hydrators;

use App\Actions\Traits\WithEnumStats;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Shop;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class ShopHydrateOrderStatePicked implements ShouldBeUnique
{
    use AsAction;
    use WithEnumStats;


    public string $jobQueue = 'sales';

    public function getJobUniqueId(int $shopId): int
    {
        return $shopId;
    }

    public function handle(int $shopId): void
    {
        $shop = Shop::find($shopId);
        if (!$shop) {
            return;
        }

        $pickedOrders = $shop->orders()
            ->where('state', OrderStateEnum::PICKED)
            ->selectRaw('count(*) as total, sum(net_amount) as amount, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersPickedToday = $shop->orders()
            ->whereDate('picked_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(net_amount) as amount, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_picked'              => $pickedOrders->total,
            'orders_state_picked_amount'              => $pickedOrders->amount ?: 0,
            'orders_state_picked_amount_org_currency' => $pickedOrders->org_amount ?: 0,
            'orders_state_picked_amount_grp_currency' => $pickedOrders->grp_amount ?: 0,

            'number_orders_picked_today'              => $ordersPickedToday->total,
            'orders_picked_today_amount'              => $ordersPickedToday->amount ?: 0,
            'orders_picked_today_amount_org_currency' => $ordersPickedToday->org_amount ?: 0,
            'orders_picked_today_amount_grp_currency' => $ordersPickedToday->grp_amount ?: 0,
        ];

        $shop->orderHandlingStats()->update($stats);
    }


}
