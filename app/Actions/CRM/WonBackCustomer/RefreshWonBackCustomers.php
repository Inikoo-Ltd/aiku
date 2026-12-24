<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\WonBackCustomer;

use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\CRM\WonBackCustomer;
use App\Models\CRM\WonBackCustomerMonth;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Counts, per shop and month, the customers won back: an order of 150 or more net (organisation currency) at least 180
 * days after the previous order of the same person, and the new ones: such an order with none before it. The person is
 * the customer and every account of the group with the same email, so moving from one shop to another is neither.
 * Months are cut at the organisation's midnight. A month is locked at the start of day LOCK_DAY of the next one, which
 * leaves the last orders time to be picked or cancelled, and is never written again. Somebody counted in a locked month
 * is not counted again within MIN_DAYS_AWAY days, even when that order was cancelled or placed again after the lock.
 */
class RefreshWonBackCustomers
{
    use AsAction;

    public const int MIN_NET_AMOUNT = 150;
    public const int MIN_DAYS_AWAY  = 180;
    public const int LOCK_DAY       = 4;
    public const string FIRST_MONTH = '2026-01-01';

    public string $commandSignature = 'customers:count-won-back';
    public string $commandDescription = 'Count the customers won back per shop in every month not locked yet';

    public function handle(Organisation $organisation, ?Carbon $firstMonth = null): void
    {
        $timezone = $organisation->timezone->name;
        $shopIds  = self::shopsQuery($organisation)->pluck('id');
        $month    = Carbon::parse(($firstMonth ?? Carbon::parse(self::FIRST_MONTH))->format('Y-m-01'), $timezone);

        for (; $month->lte(now()); $month = $month->copy()->addMonth()) {
            $lockedShopIds = WonBackCustomerMonth::where('month', $month->toDateString())->whereNotNull('locked_at')->pluck('shop_id');
            $openShopIds   = $shopIds->diff($lockedShopIds);

            if ($openShopIds->isNotEmpty()) {
                $this->storeMonth($openShopIds, $month, $this->customersOfMonth($openShopIds, $month, $timezone));
            }
        }
    }

    public static function shopsQuery(Organisation $organisation): \Illuminate\Database\Eloquent\Builder
    {
        return Shop::where('organisation_id', $organisation->id)
            ->whereIn('type', [ShopTypeEnum::B2B, ShopTypeEnum::B2C, ShopTypeEnum::DROPSHIPPING, ShopTypeEnum::EXTERNAL])
            ->where(fn ($query) => $query
                ->whereIn('state', [ShopStateEnum::OPEN, ShopStateEnum::CLOSING_DOWN])
                ->orWhereIn('shops.id', WonBackCustomerMonth::select('shop_id')));
    }

    public static function lockDate(Carbon $month): Carbon
    {
        return $month->copy()->addMonth()->setDay(self::LOCK_DAY);
    }

    private function storeMonth(Collection $shopIds, Carbon $month, Collection $customers): void
    {
        $lockedAt        = self::lockDate($month)->lte(now()) ? now() : null;
        $customersByShop = $customers->groupBy('shop_id');

        DB::transaction(function () use ($shopIds, $month, $customersByShop, $lockedAt) {
            foreach ($shopIds as $shopId) {
                $shopCustomers = $customersByShop->get($shopId, collect());
                $shopMonth     = WonBackCustomerMonth::firstOrCreate(['shop_id' => $shopId, 'month' => $month->toDateString()]);
                $shopMonth     = WonBackCustomerMonth::whereKey($shopMonth->id)->lockForUpdate()->first();

                if ($shopMonth->locked_at) {
                    continue;
                }

                $shopMonth->update([
                    'number_won_back' => $shopCustomers->where('is_new', false)->count(),
                    'number_new'      => $shopCustomers->where('is_new', true)->count(),
                    'locked_at'       => $lockedAt,
                ]);

                $shopMonth->customers()->delete();
                WonBackCustomer::insert($shopCustomers->map(fn (object $customer) => [
                    'won_back_customer_month_id' => $shopMonth->id,
                    ...collect((array) $customer)->except('shop_id')->all(),
                ])->all());
            }
        });
    }

    private function customersOfMonth(Collection $shopIds, Carbon $month, string $timezone): Collection
    {
        $shops = $shopIds->map(fn ($id) => (int) $id)->implode(',');

        return collect(DB::select(
            <<<SQL
            with recent as materialized (
                select orders.id, orders.shop_id, orders.customer_id, orders.reference, orders.submitted_at, orders.org_net_amount,
                    customers.group_id, lower(trim(customers.email)) as email
                from orders
                join customers on customers.id = orders.customer_id
                where orders.shop_id in ($shops)
                    and orders.submitted_at >= :from and orders.submitted_at < :to
                    and orders.state not in ('creating', 'cancelled')
                    and orders.deleted_at is null
                    and orders.org_net_amount >= :min_net_amount
                    and coalesce(customers.is_staff, false) = false
            ), accounts as materialized (
                select id, customer_id from recent
                union
                select recent.id, customers.id
                from recent
                join customers on customers.group_id = recent.group_id and lower(trim(customers.email)) = recent.email
                    and customers.email is not null and customers.deleted_at is null
                where recent.email <> ''
            ), previous as materialized (
                select distinct on (recent.id) recent.id as recent_id, orders.id, orders.reference, orders.shop_id,
                    coalesce(orders.submitted_at, orders.date) as ordered_at
                from recent
                join accounts on accounts.id = recent.id
                join orders on orders.customer_id = accounts.customer_id
                    and orders.state not in ('creating', 'cancelled')
                    and orders.deleted_at is null
                    and (coalesce(orders.submitted_at, orders.date), orders.id) < (recent.submitted_at, recent.id)
                order by recent.id, coalesce(orders.submitted_at, orders.date) desc, orders.id desc
            ), counted as (
                select recent.shop_id, previous.id is null as is_new, recent.customer_id, recent.id as order_id, recent.reference as order_reference,
                    recent.submitted_at as ordered_at, recent.org_net_amount as net_amount,
                    previous.id as previous_order_id, previous.reference as previous_order_reference, previous.shop_id as previous_shop_id,
                    previous.ordered_at as previous_ordered_at,
                    (recent.submitted_at at time zone :timezone)::date - (previous.ordered_at at time zone :timezone_previous)::date as days_since_previous
                from recent
                left join previous on previous.recent_id = recent.id
            )
            select * from counted
            where (is_new or days_since_previous >= :min_days)
                and not exists (
                    select 1
                    from accounts
                    join won_back_customers on won_back_customers.customer_id = accounts.customer_id
                    join won_back_customer_months on won_back_customer_months.id = won_back_customers.won_back_customer_month_id
                    where accounts.id = counted.order_id
                        and won_back_customer_months.locked_at is not null
                        and won_back_customer_months.month < :month
                        and (counted.ordered_at at time zone :timezone_counted)::date - (won_back_customers.ordered_at at time zone :timezone_locked)::date < :min_days_locked
                )
            order by ordered_at
            SQL,
            [
                'from'              => $month->toIso8601String(),
                'to'                => $month->copy()->addMonth()->toIso8601String(),
                'min_net_amount'    => self::MIN_NET_AMOUNT,
                'timezone'          => $timezone,
                'timezone_previous' => $timezone,
                'min_days'          => self::MIN_DAYS_AWAY,
                'month'             => $month->toDateString(),
                'timezone_counted'  => $timezone,
                'timezone_locked'   => $timezone,
                'min_days_locked'   => self::MIN_DAYS_AWAY,
            ]
        ));
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        Organisation::where('type', OrganisationTypeEnum::SHOP)->orderBy('id')->each(function (Organisation $organisation) use ($command) {
            rescue(fn () => $this->handle($organisation));
            $command->line($organisation->code);
        });

        return Command::SUCCESS;
    }
}
