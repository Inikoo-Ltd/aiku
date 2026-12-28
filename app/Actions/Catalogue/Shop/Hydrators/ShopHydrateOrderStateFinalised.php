<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 29 Oct 2025 23:30:45 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Shop\Hydrators;

use App\Actions\Traits\WithEnumStats;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Shop;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class ShopHydrateOrderStateFinalised implements ShouldBeUnique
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

        $finalisedOrders = $shop->orders()
            ->where('state', OrderStateEnum::FINALISED)
            ->selectRaw('count(*) as total, sum(net_amount) as amount, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $ordersFinalisedToday = $shop->orders()
            ->whereDate('finalised_at', Carbon::today())
            ->selectRaw('count(*) as total, sum(net_amount) as amount, sum(org_net_amount) as org_amount, sum(grp_net_amount) as grp_amount')
            ->toBase()
            ->first();

        $stats = [
            'number_orders_state_finalised'              => $finalisedOrders->total,
            'orders_state_finalised_amount'              => $finalisedOrders->amount ?: 0,
            'orders_state_finalised_amount_org_currency' => $finalisedOrders->org_amount ?: 0,
            'orders_state_finalised_amount_grp_currency' => $finalisedOrders->grp_amount ?: 0,

            'number_orders_finalised_today'              => $ordersFinalisedToday->total,
            'orders_finalised_today_amount'              => $ordersFinalisedToday->amount ?: 0,
            'orders_finalised_today_amount_org_currency' => $ordersFinalisedToday->org_amount ?: 0,
            'orders_finalised_today_amount_grp_currency' => $ordersFinalisedToday->grp_amount ?: 0,
        ];

        $shop->orderHandlingStats()->update($stats);
    }


}
