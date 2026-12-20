<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 20 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\UI;

use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Shop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Where a shop's customers stand: new in the last 30 days and whether they ordered, and the ones registered earlier
 * split into active (invoiced in 90 days), lost (invoiced before that), tried (started an order, added products or
 * connected a real store, but never invoiced) and the rest, who only registered.
 */
class GetCustomerFlow
{
    use AsAction;

    private const array CACHE_FRESH_AND_STALE_SECONDS = [600, 1800];

    /**
     * @param  list<int>  $shopIds
     * @return array<int, array{customers: int, active: int, new: int, new_ordered: int, active_earlier: int, lapsed: int, tried: int}>
     */
    public function handle(array $shopIds, ?Carbon $today = null): array
    {
        $today   = ($today ?? now('UTC'))->copy()->startOfDay();
        $since30 = $today->copy()->subDays(29);
        $since90 = $today->copy()->subDays(90);

        $counts = DB::table('customers')
            ->whereIn('shop_id', $shopIds)
            ->whereNull('deleted_at')
            ->groupBy('shop_id')
            ->selectRaw("shop_id, count(*) as customers, count(*) filter (where last_invoiced_at >= ?) as active, count(*) filter (where created_at >= ?) as new,
                count(*) filter (where created_at >= ? and exists (select 1 from orders where orders.customer_id = customers.id and orders.submitted_at is not null and orders.state != ? and orders.deleted_at is null)) as new_ordered,
                count(*) filter (where last_invoiced_at >= ? and created_at < ?) as active_earlier,
                count(*) filter (where last_invoiced_at < ? and created_at < ?) as lapsed,
                count(*) filter (where last_invoiced_at is null and created_at < ? and exists (select 1 from customer_stats where customer_stats.customer_id = customers.id and (customer_stats.number_orders > 0 or customer_stats.number_portfolios > 0 or customer_stats.number_customer_sales_channels > customer_stats.number_customer_sales_channels_platform_type_manual))) as tried", [
                $since90,
                $since30,
                $since30,
                OrderStateEnum::CANCELLED->value,
                $since90,
                $since30,
                $since90,
                $since30,
                $since30,
            ])
            ->get()
            ->keyBy('shop_id');

        $keys = ['customers', 'active', 'new', 'new_ordered', 'active_earlier', 'lapsed', 'tried'];

        return collect($shopIds)->mapWithKeys(fn (int $shopId) => [
            $shopId => collect($keys)->mapWithKeys(fn (string $key) => [$key => (int) ($counts[$shopId]->{$key} ?? 0)])->all(),
        ])->all();
    }

    /**
     * @return array{customers: int, active: int, new: int, new_ordered: int, active_earlier: int, lapsed: int, tried: int}
     */
    public function forShop(Shop $shop): array
    {
        return Cache::flexible('customer-flow:v1:'.$shop->id, self::CACHE_FRESH_AND_STALE_SECONDS, fn () => $this->handle([$shop->id])[$shop->id]);
    }
}
