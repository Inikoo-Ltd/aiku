<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Oct 2025 23:33:23 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Shop\Hydrators;

use App\Actions\Traits\WithEnumStats;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Shop;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class ShopHydrateOrderStatePacked implements ShouldBeUnique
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

        $packedOrders = $shop->orders()
            ->where('state', OrderStateEnum::PACKED)
            ->selectRaw('count(*) as total, sum(net_amount) as amount, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersPackedToday = $shop->orders()
            ->whereDate('packed_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(net_amount) as amount, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_packed'              => $packedOrders->total,
            'orders_state_packed_amount'              => $packedOrders->amount ?: 0,
            'orders_state_packed_amount_org_currency' => $packedOrders->org_amount ?: 0,
            'orders_state_packed_amount_grp_currency' => $packedOrders->grp_amount ?: 0,

            'number_orders_packed_today'              => $ordersPackedToday->total,
            'orders_packed_today_amount'              => $ordersPackedToday->amount ?: 0,
            'orders_packed_today_amount_org_currency' => $ordersPackedToday->org_amount ?: 0,
            'orders_packed_today_amount_grp_currency' => $ordersPackedToday->grp_amount ?: 0,
        ];

        $shop->orderHandlingStats()->update($stats);
    }


}
