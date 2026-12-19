<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 29 Sep 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order;

use App\Enums\UI\Dashboard\PartnerSalesTypeEnum;
use App\Helpers\OwnProductionSales;
use App\Actions\Accounting\Invoice\CategoriseInvoice;
use App\Enums\DateIntervals\DateIntervalEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Models\Accounting\InvoiceCategory;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Net value of orders submitted but not invoiced yet, a snapshot of now repeated for every dashboard interval.
 */
class GetOrderBacklog
{
    use AsObject;

    public const array STATES = [
        OrderStateEnum::SUBMITTED,
        OrderStateEnum::IN_WAREHOUSE,
        OrderStateEnum::HANDLING,
        OrderStateEnum::HANDLING_BLOCKED,
        OrderStateEnum::PICKED,
        OrderStateEnum::PACKING,
        OrderStateEnum::PACKED,
    ];

    private const string PRODUCT_BRAND_SQL = "(select min(model_has_brands.brand_id) from model_has_brands where model_has_brands.model_type = 'Product' and model_has_brands.model_id = transactions.model_id)";

    private const array AMOUNT_FIELDS = [
        'backlog'                       => 'net_amount',
        'backlog_org_currency_external' => 'org_net_amount',
        'backlog_grp_currency_external' => 'grp_net_amount',
    ];

    /**
     * @return array{organisations: array<int, array<string, float>>, shops: array<int, array<string, float>>, invoiceCategories: array<int, array<string, float>>, platforms: array<int, array<string, float>>, salesChannels: array<int, array<string, float>>, brands: array<int, array<string, float>>}
     */
    public function handle(Group|Organisation $parent, PartnerSalesTypeEnum $partnerSales = PartnerSalesTypeEnum::EXTERNAL): array
    {
        $totals = [
            'organisations'     => [],
            'shops'             => [],
            'invoiceCategories' => [],
            'platforms'         => [],
            'salesChannels'     => [],
            'brands'            => [],
        ];

        $organisations = $parent instanceof Organisation ? collect([$parent]) : $parent->organisations()->get();

        foreach ($organisations as $organisation) {
            $categoriser       = CategoriseInvoice::make();
            $invoiceCategories = $categoriser->getActiveInvoiceCategories($organisation);
            $categoryIds       = [];

            $this->backlogOrders($organisation, $partnerSales)
                ->each(function (Order $order) use ($categoriser, $invoiceCategories, &$categoryIds, &$totals) {
                    $amounts = array_map(fn ($amountField) => (float) $order->getRawOriginal($amountField), self::AMOUNT_FIELDS);

                    $this->add($totals['organisations'], $order->organisation_id, $amounts);
                    $this->add($totals['shops'], $order->shop_id, $amounts);
                    $this->add($totals['platforms'], $order->platform_id, $amounts);
                    $this->add($totals['salesChannels'], $order->sales_channel_id, $amounts);
                    $this->add($totals['invoiceCategories'], $order->as_organisation_id
                        ? $categoriser->getInvoiceCategory($order, $invoiceCategories)?->id
                        : ($categoryIds[$this->categorySignature($order)] ??= $categoriser->getInvoiceCategory($order, $invoiceCategories)?->id ?? 0), $amounts);
                });
        }

        $this->brandsQuery($organisations->pluck('id')->all(), $partnerSales)->get()->each(function ($row) use (&$totals) {
            $this->add($totals['brands'], $row->brand_id, array_map(fn ($amountField) => (float) $row->{$amountField}, self::AMOUNT_FIELDS));
        });

        return array_map(fn (array $dimension) => array_map($this->toIntervals(...), $dimension), $totals);
    }

    /**
     * What the invoice category of an order that is not to one of our companies depends on: orders alike
     * in all of it land in the same category, so it is worked out once for them.
     */
    private function categorySignature(Order $order): string
    {
        return implode(':', [$order->shop_id, $order->billing_country_id, (int) $order->is_vip, $order->sales_channel_id]);
    }

    /**
     * @return array<int>
     */
    public function orderIdsInInvoiceCategory(InvoiceCategory $invoiceCategory, PartnerSalesTypeEnum $partnerSales = PartnerSalesTypeEnum::EXTERNAL): array
    {
        $categoriser       = CategoriseInvoice::make();
        $invoiceCategories = $categoriser->getActiveInvoiceCategories($invoiceCategory->organisation);

        return $this->backlogOrders($invoiceCategory->organisation, $partnerSales)
            ->filter(fn (Order $order) => $categoriser->getInvoiceCategory($order, $invoiceCategories)?->id === $invoiceCategory->id)
            ->pluck('id')
            ->all();
    }

    /**
     * @return EloquentCollection<int, Order>
     */
    private function backlogOrders(Organisation $organisation, PartnerSalesTypeEnum $partnerSales): EloquentCollection
    {
        $orders = Order::query()
            ->select(array_merge(['id', 'organisation_id', 'shop_id', 'platform_id', 'billing_country_id', 'as_organisation_id', 'is_vip', 'sales_channel_id'], array_values(self::AMOUNT_FIELDS)))
            ->with(['shop' => fn ($q) => $q->select(['id', 'type'])])
            ->where('organisation_id', $organisation->id)
            ->whereIn('state', self::STATES)
            ->when($partnerSales === PartnerSalesTypeEnum::EXTERNAL, fn ($q) => $q->whereNull('as_organisation_id'))
            ->get();

        return $partnerSales === PartnerSalesTypeEnum::PRODUCTION ? $this->onlyProductionOfPartnerOrders($organisation, $orders) : $orders;
    }

    /**
     * Partner orders count in full when the seller counts whole sales, otherwise for their production lines only.
     * A discount changes the net amount of a line but not its organisation and group amounts, so those two
     * take the production share of the order amounts.
     *
     * @param EloquentCollection<int, Order> $orders
     * @return EloquentCollection<int, Order>
     */
    private function onlyProductionOfPartnerOrders(Organisation $organisation, EloquentCollection $orders): EloquentCollection
    {
        $production = new OwnProductionSales();
        if ($production->countsWholeSales($organisation->id)) {
            return $orders;
        }

        $query = $this->backlogLines([$organisation->id])
            ->whereNotNull('orders.as_organisation_id')
            ->whereRaw($production->lineSql('orders.organisation_id', self::PRODUCT_BRAND_SQL))
            ->groupBy('transactions.order_id')
            ->selectRaw('transactions.order_id, sum(transactions.net_amount) as net_amount');
        $productionNetAmounts = $query->pluck('net_amount', 'order_id');

        return $orders
            ->filter(fn (Order $order) => !$order->as_organisation_id || $productionNetAmounts->has($order->id))
            ->each(function (Order $order) use ($productionNetAmounts) {
                if ($order->as_organisation_id) {
                    $orderNetAmount = (float) $order->getRawOriginal('net_amount');
                    $share          = $orderNetAmount ? (float) $productionNetAmounts[$order->id] / $orderNetAmount : 0;
                    $amounts        = array_map(fn ($amountField) => (float) $order->getRawOriginal($amountField) * $share, self::AMOUNT_FIELDS);
                    $order->setRawAttributes([...$order->getAttributes(), ...array_combine(self::AMOUNT_FIELDS, $amounts)], true);
                }
            })
            ->values();
    }

    /**
     * @param array<int, array> $rows dashboard stats rows keyed by their model id in 'id'
     * @param array<int, array<string, float>> $backlog
     */
    public static function addTo(array $rows, array $backlog): array
    {
        return array_map(fn (array $row) => array_merge($row, $backlog[$row['id'] ?? 0] ?? []), $rows);
    }

    /**
     * @param array<int, array<string, float>> $dimensionTotals
     * @param array<string, float> $amounts
     */
    private function add(array &$dimensionTotals, ?int $id, array $amounts): void
    {
        if (!$id) {
            return;
        }

        foreach ($amounts as $field => $amount) {
            $dimensionTotals[$id][$field] = ($dimensionTotals[$id][$field] ?? 0) + $amount;
        }
    }

    /**
     * @param array<string, float> $fieldTotals
     * @return array<string, float>
     */
    private function toIntervals(array $fieldTotals): array
    {
        $values = [];
        foreach (DateIntervalEnum::cases() as $interval) {
            foreach ($fieldTotals as $field => $total) {
                $values[$field.'_'.$interval->value] = $total;
            }
        }

        return $values;
    }

    /**
     * @param array<int> $organisationIds
     */
    private function backlogLines(array $organisationIds): Builder
    {
        return DB::table('transactions')
            ->join('orders', 'orders.id', '=', 'transactions.order_id')
            ->where('transactions.model_type', 'Product')
            ->where('transactions.state', '!=', TransactionStateEnum::CANCELLED->value)
            ->whereNull('transactions.deleted_at')
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.organisation_id', $organisationIds)
            ->whereIn('orders.state', array_map(fn (OrderStateEnum $state) => $state->value, self::STATES));
    }

    /**
     * The organisation and group amounts of a line can be older than its discount, so each line takes its share
     * of the order amounts. An order with a net amount of 0 adds nothing to them.
     *
     * @param array<int> $organisationIds
     */
    private function brandsQuery(array $organisationIds, PartnerSalesTypeEnum $partnerSales): Builder
    {
        $query = $this->backlogLines($organisationIds)
            ->select(DB::raw(self::PRODUCT_BRAND_SQL.' as brand_id'))
            ->when($partnerSales === PartnerSalesTypeEnum::EXTERNAL, fn ($q) => $q->whereNull('orders.as_organisation_id'))
            ->when($partnerSales === PartnerSalesTypeEnum::PRODUCTION, fn ($q) => $q->whereRaw('(orders.as_organisation_id is null or '.(new OwnProductionSales())->lineSql('orders.organisation_id', self::PRODUCT_BRAND_SQL).')'))
            ->groupBy(DB::raw('1'));

        return $query->addSelect([
            DB::raw('sum(transactions.net_amount) as net_amount'),
            DB::raw('coalesce(sum(transactions.net_amount * orders.org_net_amount / nullif(orders.net_amount, 0)), 0) as org_net_amount'),
            DB::raw('coalesce(sum(transactions.net_amount * orders.grp_net_amount / nullif(orders.net_amount, 0)), 0) as grp_net_amount'),
        ]);
    }
}
