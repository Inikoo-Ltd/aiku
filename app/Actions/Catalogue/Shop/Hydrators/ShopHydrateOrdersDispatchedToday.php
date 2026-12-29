<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Oct 2025 23:14:44 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Shop\Hydrators;

use App\Actions\Traits\WithEnumStats;
use App\Models\Catalogue\Shop;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class ShopHydrateOrdersDispatchedToday implements ShouldBeUnique
{
    use AsAction;
    use WithEnumStats;


    public string $jobQueue = 'sales';

    public function getJobUniqueId(int $shopId): string
    {
        return 'dispatched_today_'.$shopId;
    }

    public function handle(int $shopId): void
    {
        $shop = Shop::find($shopId);
        if (!$shop) {
            return;
        }

        $today = Carbon::today();

        $ordersDispatchedToday = $shop->orders()
            ->where('dispatched_at', '>=', $today)
            ->where('dispatched_at', '<', $today->copy()->addDay())
            ->selectRaw('count(*) as total, sum(net_amount) as amount, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_dispatched_today'              => $ordersDispatchedToday->total,
            'orders_dispatched_today_amount'              => $ordersDispatchedToday->amount ?: 0,
            'orders_dispatched_today_amount_org_currency' => $ordersDispatchedToday->org_amount ?: 0,
            'orders_dispatched_today_amount_grp_currency' => $ordersDispatchedToday->grp_amount ?: 0,
        ];

        $shop->orderHandlingStats()->update($stats);
    }


}
