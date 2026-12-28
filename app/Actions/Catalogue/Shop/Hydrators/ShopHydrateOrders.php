<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 25 Mar 2023 01:58:36 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Shop\Hydrators;

use App\Enums\Ordering\Order\OrderHandingTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Models\Catalogue\Shop;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class ShopHydrateOrders implements ShouldBeUnique
{
    use AsAction;

    public function getJobUniqueId(Shop $shop): string
    {
        return $shop->id;
    }


    public function handle(Shop $shop): void
    {
        $groups = DB::table('orders')
            ->selectRaw('state, status, handing_type, deleted_at is null as is_live, count(*) as total')
            ->where('shop_id', $shop->id)
            ->groupByRaw('1, 2, 3, 4')
            ->get();

        $liveGroups = $groups->where('is_live', true);

        $stats = [
            'number_orders' => (int) $groups->sum('total'),
        ];

        foreach (['state' => OrderStateEnum::class, 'status' => OrderStatusEnum::class, 'handing_type' => OrderHandingTypeEnum::class] as $field => $enum) {
            foreach ($enum::cases() as $case) {
                $stats["number_orders_{$field}_".$case->snake()] = (int) $liveGroups->where($field, $case->value)->sum('total');
            }
        }

        $shop->orderingStats()->update($stats);
    }

}
