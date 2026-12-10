<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\Fulfilment\UI;

use App\Enums\Billables\Service\ServiceChargeGroupEnum;
use App\Enums\Billables\Service\ServiceStateEnum;
use App\Models\Fulfilment\Fulfilment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Fulfilment invoice lines split into charge groups: rentals count as Fulfilment, services by the charge group set on
 * each service. Built from invoices, so charges typed straight onto an invoice (re-charges) count as well, and the
 * groups add up to the shop's invoiced net. Only complete months are shown: fulfilment is invoiced at month end.
 */
class GetFulfilmentCharges
{
    use AsObject;

    public const string NOT_SET = 'not_set';

    private Fulfilment $fulfilment;
    private string $timezone;

    public function handle(Fulfilment $fulfilment, ?string $month = null): array
    {
        $this->fulfilment = $fulfilment;
        $this->timezone   = $fulfilment->shop->timezoneName();

        $lastMonth    = CarbonImmutable::now($this->timezone)->startOfMonth()->subMonth();
        $firstMonth   = $lastMonth->subMonths(11);
        $months       = collect(range(0, 11))->map(fn (int $offset) => $firstMonth->addMonths($offset)->format('Y-m'));
        $month        = $months->contains($month) ? $month : null;

        $monthTotals    = $this->monthTotals($firstMonth->subYear(), $lastMonth->endOfMonth());
        $customerMonths = $this->customerMonths($firstMonth->subYear(), $lastMonth->endOfMonth());

        return [
            'currency_code'      => $fulfilment->shop->currency->code,
            'groups'             => $this->groups(),
            'month'              => $month,
            'months'             => $months->reverse()->values()->map(fn (string $value) => [
                'month'     => $value,
                'amounts'   => $this->amountsOf($monthTotals->get($value)),
                'last_year' => $this->amountsOf($monthTotals->get(CarbonImmutable::createFromFormat('Y-m-d', $value.'-01')->subYear()->format('Y-m'))),
            ])->all(),
            'customers'          => $this->customers($customerMonths, $month ? collect([$month]) : $months),
            'ungrouped_services' => $this->ungroupedServices($firstMonth, $lastMonth->endOfMonth()),
        ];
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public function groups(): array
    {
        return collect(ServiceChargeGroupEnum::labels())
            ->put(self::NOT_SET, __('Not set'))
            ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
            ->values()
            ->all();
    }

    private function groupSql(): string
    {
        return "case when invoice_transactions.model_type = 'Rental' then '".ServiceChargeGroupEnum::FULFILMENT->value."' when invoice_transactions.model_type = 'Service' then coalesce(services.charge_group, '".self::NOT_SET."') else '".self::NOT_SET."' end";
    }

    private function lines(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('invoice_transactions')
            ->join('invoices', 'invoices.id', 'invoice_transactions.invoice_id')
            ->leftJoin('services', function ($join) {
                $join->on('services.id', 'invoice_transactions.model_id')->where('invoice_transactions.model_type', 'Service');
            })
            ->where('invoice_transactions.shop_id', $this->fulfilment->shop_id)
            ->whereNull('invoice_transactions.deleted_at')
            ->whereNull('invoices.deleted_at')
            ->where('invoices.in_process', false)
            ->whereBetween('invoice_transactions.date', [$from->startOfDay()->utc(), $to->endOfDay()->utc()]);
    }

    private function monthSql(string $column): string
    {
        return "to_char(date_trunc('month', $column at time zone ".DB::getPdo()->quote($this->timezone)."), 'YYYY-MM')";
    }

    /**
     * @return Collection<string, Collection<string, float>>
     */
    private function monthTotals(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->lines($from, $to)
            ->selectRaw($this->monthSql('invoice_transactions.date').' as month, '.$this->groupSql().' as charge_group, sum(invoice_transactions.net_amount)::float as amount')
            ->groupByRaw('1, 2')
            ->get()
            ->groupBy('month')
            ->map(fn (Collection $rows) => $rows->pluck('amount', 'charge_group'));
    }

    private function customerMonths(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->lines($from, $to)
            ->selectRaw('invoice_transactions.customer_id, '.$this->monthSql('invoice_transactions.date').' as month, '.$this->groupSql().' as charge_group, sum(invoice_transactions.net_amount)::float as amount')
            ->groupByRaw('1, 2, 3')
            ->get();
    }

    /**
     * @return array<string, float>
     */
    private function amountsOf(?Collection $amounts): array
    {
        $amounts = collect($this->groups())->mapWithKeys(fn (array $group) => [$group['key'] => round((float) ($amounts?->get($group['key']) ?? 0), 2)]);

        return $amounts->put('total', round($amounts->sum(), 2))->all();
    }

    /**
     * @param  Collection<int, string>  $months
     */
    private function customers(Collection $customerMonths, Collection $months): array
    {
        $lastYearMonths = $months->map(fn (string $month) => CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->subYear()->format('Y-m'));
        $current        = $customerMonths->whereIn('month', $months)->groupBy('customer_id');
        $lastYear       = $customerMonths->whereIn('month', $lastYearMonths)->groupBy('customer_id');
        $customerIds    = $current->keys()->merge($lastYear->keys())->unique();

        $customers = DB::table('customers')
            ->leftJoin('fulfilment_customers', 'fulfilment_customers.customer_id', 'customers.id')
            ->whereIn('customers.id', $customerIds->filter())
            ->get(['customers.id', 'customers.name', 'customers.reference', 'fulfilment_customers.slug'])
            ->keyBy('id');

        return $customerIds
            ->map(function ($customerId) use ($current, $lastYear, $customers) {
                $customer = $customers->get($customerId);

                return [
                    'id'        => $customerId,
                    'name'      => $customer?->name,
                    'reference' => $customer?->reference,
                    'route'     => $customer?->slug ? [
                        'name'       => 'grp.org.fulfilments.show.crm.customers.show',
                        'parameters' => [$this->fulfilment->organisation->slug, $this->fulfilment->slug, $customer->slug],
                    ] : null,
                    'amounts'   => $this->amountsOf($current->get($customerId, collect())->groupBy('charge_group')->map->sum('amount')),
                    'last_year' => $this->amountsOf($lastYear->get($customerId, collect())->groupBy('charge_group')->map->sum('amount')),
                ];
            })
            ->sortByDesc(fn (array $row) => [$row['amounts']['total'], $row['last_year']['total']])
            ->values()
            ->all();
    }

    private function ungroupedServices(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $amounts = $this->lines($from, $to)
            ->where('invoice_transactions.model_type', 'Service')
            ->whereNull('services.charge_group')
            ->groupBy('invoice_transactions.model_id')
            ->selectRaw('invoice_transactions.model_id, sum(invoice_transactions.net_amount)::float as amount')
            ->pluck('amount', 'model_id');

        return DB::table('services')
            ->where('shop_id', $this->fulfilment->shop_id)
            ->whereNull('deleted_at')
            ->whereNull('charge_group')
            ->where(fn ($query) => $query->where('state', '!=', ServiceStateEnum::DISCONTINUED->value)->orWhereIn('id', $amounts->keys()))
            ->get(['id', 'slug', 'code', 'name'])
            ->map(fn ($service) => [
                'code'   => $service->code,
                'name'   => $service->name,
                'amount' => round((float) ($amounts->get($service->id) ?? 0), 2),
                'route'  => [
                    'name'       => 'grp.org.fulfilments.show.catalogue.services.edit',
                    'parameters' => [$this->fulfilment->organisation->slug, $this->fulfilment->slug, $service->slug],
                ],
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }
}
