<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Mon, 28 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Api\Group\Seo;

use App\Actions\CRM\TrafficSource\WithAggregatedChannelQueries;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Catalogue\Shop;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\ActionRequest;

/**
 * Registrations, orders and revenue from organic traffic per day, shop and organic channel, for the
 * Looker Studio connector (HELP-5392). Same attribution as the organisation marketing dashboard:
 * the customer's touches weighted by share and kept to the attribution window, revenue in
 * invoice net, so the figures match what Aiku shows.
 */
class GetApiSeoOrganic extends OrgAction
{
    use WithShopPpcPermissions;
    use WithAggregatedChannelQueries;

    private const array FIELDS = [
        ['date', 'Date', 'YEAR_MONTH_DAY'],
        ['organisation', 'Organisation', 'STRING'],
        ['shop', 'Shop', 'STRING'],
        ['website', 'Website', 'STRING'],
        ['traffic_source_type', 'Traffic source type', 'STRING'],
        ['currency', 'Currency', 'STRING'],
        ['registrations', 'Registrations', 'NUMBER'],
        ['orders', 'Orders', 'NUMBER'],
        ['revenue', 'Revenue', 'NUMBER'],
        ['revenue_gbp', 'Revenue (GBP)', 'NUMBER'],
    ];

    public function rules(): array
    {
        return [
            'from'         => ['required', 'date_format:Y-m-d'],
            'to'           => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'organisation' => ['sometimes', 'integer'],
            'shop'         => ['sometimes', 'integer'],
        ];
    }

    /**
     * @return array{fields: array<int, array{name: string, label: string, type: string}>, rows: array<int, array<int, mixed>>}
     */
    public function handle(ActionRequest $request): array
    {
        $shops = Shop::where('group_id', $this->group->id)
            ->when($this->get('organisation'), fn ($query, $id) => $query->where('organisation_id', $id))
            ->when($this->get('shop'), fn ($query, $id) => $query->where('id', $id))
            ->with(['organisation.currency', 'website'])
            ->get()
            ->filter(fn (Shop $shop) => $this->canViewSeo($request->user(), $shop))
            ->keyBy('id');

        $from = $this->clipToAttributionStart(Carbon::parse($this->get('from'))->startOfDay());
        $to   = Carbon::parse($this->get('to'))->endOfDay();

        $rows = [];
        $add  = function ($results) use (&$rows) {
            foreach ($results as $result) {
                $key = $result->date.'|'.$result->shop_id.'|'.$result->type;

                $rows[$key] ??= ['date' => $result->date, 'shop_id' => $result->shop_id, 'type' => $result->type, 'registrations' => 0, 'orders' => 0, 'revenue' => 0, 'revenue_gbp' => 0];
                foreach (['registrations', 'orders', 'revenue', 'revenue_gbp'] as $metric) {
                    $rows[$key][$metric] += (float) ($result->$metric ?? 0);
                }
            }
        };

        foreach ($this->shopsByWindow($shops->values()) as $group) {
            $add($this->organic($this->attributedCustomers($group, $from, $to, null), 'customers.created_at', 'customers.shop_id', ['SUM(p.share) as registrations']));
            $add($this->organic($this->attributedOrders($group, $from, $to, null), self::ORDER_PLACED_AT, 'orders.shop_id', ['SUM(p.share) as orders']));
            $add($this->organic($this->attributedInvoices($group, $from, $to, null), 'invoices.date', 'invoices.shop_id', [
                'SUM(invoices.org_net_amount * p.share) as revenue',
                'SUM(invoices.grp_net_amount * p.share) as revenue_gbp',
            ]));
        }

        ksort($rows);

        return [
            'fields' => array_map(fn (array $field) => ['name' => $field[0], 'label' => $field[1], 'type' => $field[2]], self::FIELDS),
            'rows'   => array_values(array_map(function (array $row) use ($shops) {
                $shop = $shops[$row['shop_id']];

                return [
                    Carbon::parse($row['date'])->format('Ymd'),
                    $shop->organisation->name,
                    $shop->name,
                    $shop->website?->domain,
                    $row['type'],
                    $shop->organisation->currency->code,
                    round($row['registrations'], 4),
                    round($row['orders'], 4),
                    round($row['revenue'], 2),
                    round($row['revenue_gbp'], 2),
                ];
            }, $rows)),
        ];
    }

    /**
     * @param \Illuminate\Database\Query\Builder $query
     * @param array<int, string>                 $sums
     */
    private function organic($query, string $dateColumn, string $shopColumn, array $sums)
    {
        return $query->where('ts.type', 'like', 'organic-%')
            ->groupByRaw("({$dateColumn})::date, {$shopColumn}, ts.type")
            ->selectRaw("({$dateColumn})::date as date, {$shopColumn} as shop_id, ts.type, ".implode(', ', $sums))
            ->get();
    }

    public function asController(ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($request);
    }
}
