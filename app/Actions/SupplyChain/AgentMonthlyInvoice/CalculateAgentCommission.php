<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentMonthlyInvoice;

use App\Actions\Helpers\CurrencyExchange\GetHistoricCurrencyExchange;
use App\Actions\SupplyChain\AgentInvoice\SyncAgentInvoiceChargesFromLedger;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Helpers\Currency;
use App\Models\Helpers\CurrencyExchange;
use App\Models\SupplyChain\Agent;
use Carbon\CarbonImmutable;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Models\Procurement\PurchaseOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The commission of an agent billed monthly on the products of its purchase orders, each order at the agent fee of its
 * supplier, else of its organisation, else 2%, as containers are. A purchase order ships on the first dispatch of a
 * container it is in, when the agent's work on it is done (Raul, 9 Dec 2026), not when handed over. A commission invoice charges every order shipped up to the end of
 * its month that no commission invoice charged yet (purchase_orders.agent_monthly_invoice_id) and whose container did
 * not charge the agent fee, so an order whose dates move is still charged once. Orders shipped before
 * agents.monthly_commission_from count only while not settled: the settled ones paid their fee before Aiku billed it.
 */
class CalculateAgentCommission
{
    public static function shippedAtSql(): string
    {
        return '(select min(stock_deliveries.dispatched_at) from purchase_order_stock_delivery join stock_deliveries on stock_deliveries.id = purchase_order_stock_delivery.stock_delivery_id where purchase_order_stock_delivery.purchase_order_id = purchase_orders.id and stock_deliveries.deleted_at is null and stock_deliveries.state != \''.StockDeliveryStateEnum::CANCELLED->value.'\')';
    }

    /**
     * An order in a container whose invoice already charged the agent fee (before the fee went monthly) paid it there.
     */
    public static function feeChargedOnContainerSql(): string
    {
        return 'exists (select 1 from purchase_order_stock_delivery join agent_payments on agent_payments.stock_delivery_id = purchase_order_stock_delivery.stock_delivery_id where purchase_order_stock_delivery.purchase_order_id = purchase_orders.id and agent_payments.type = \''.AgentPaymentTypeEnum::AGENT_FEE->value.'\' and agent_payments.deleted_at is null)';
    }

    /**
     * One row per purchase order shipped from $from (included) to $to (excluded), either open, with its products,
     * percentage and commission; orders charged 0% are left out. Unless $withFeeCharged (the goods a retainer is
     * shared by count them all), only the orders still to charge: not on a commission invoice, not charged the agent
     * fee on a container, and shipped since monthly_commission_from or not settled yet.
     */
    public static function query(Agent $agent, ?CarbonImmutable $from, ?CarbonImmutable $to, ?int $organisationId = null, bool $withFeeCharged = false): Builder
    {
        $shippedAt  = self::shippedAtSql();
        $products   = '(select coalesce(sum(net_amount), 0) from purchase_order_transactions where purchase_order_transactions.purchase_order_id = purchase_orders.id and purchase_order_transactions.deleted_at is null and purchase_order_transactions.state != \''.PurchaseOrderTransactionStateEnum::CANCELLED->value.'\')';
        $percentage = 'coalesce(suppliers.agent_fee_percentage, org_agents.agent_fee_percentage, '.SyncAgentInvoiceChargesFromLedger::DEFAULT_AGENT_FEE_PERCENTAGE.')';

        return PurchaseOrder::query()
            ->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->join('currencies', 'currencies.id', '=', 'purchase_orders.currency_id')
            ->join('organisations', 'organisations.id', '=', 'purchase_orders.organisation_id')
            ->leftJoin('org_agents', fn ($join) => $join->on('org_agents.organisation_id', '=', 'purchase_orders.organisation_id')->where('org_agents.agent_id', $agent->id))
            ->where('purchase_orders.agent_id', $agent->id)
            ->when($organisationId, fn (Builder $query) => $query->where('purchase_orders.organisation_id', $organisationId))
            ->when(!$withFeeCharged, fn (Builder $query) => $query->whereRaw('not '.self::feeChargedOnContainerSql())
                ->whereNull('purchase_orders.agent_monthly_invoice_id')
                ->where(fn (Builder $query) => $query->where('purchase_orders.state', '!=', PurchaseOrderStateEnum::SETTLED->value)
                    ->when($agent->monthly_commission_from, fn (Builder $query) => $query->orWhereRaw("$shippedAt >= ?", [$agent->monthly_commission_from->toDateString()]))))
            ->where('purchase_orders.state', '!=', PurchaseOrderStateEnum::CANCELLED->value)
            ->whereRaw("$shippedAt is not null")
            ->whereRaw("$percentage > 0")
            ->when($from, fn (Builder $query) => $query->whereRaw("$shippedAt >= ?", [$from]))
            ->when($to, fn (Builder $query) => $query->whereRaw("$shippedAt < ?", [$to]))
            ->select('purchase_orders.id', 'purchase_orders.reference', 'purchase_orders.slug', 'purchase_orders.organisation_id', 'suppliers.code as supplier_code', 'suppliers.full_name as supplier_name', 'currencies.code as currency_code', 'organisations.code as organisation_code', 'organisations.name as organisation')
            ->selectRaw("$shippedAt as shipped_at")
            ->selectRaw("round($products::numeric, 2) as products")
            ->selectRaw("$percentage::float as percentage")
            ->selectRaw("round(($products * $percentage / 100)::numeric, 2) as commission");
    }

    /**
     * The commission still to charge on the orders shipped up to the end of $month (or up to $upTo, when the agent
     * invoices it straight after a dispatch), and the orders of that month left out as their container charged the fee.
     *
     * @return array{purchase_order_ids: list<int>, left_out: list<string>, suppliers: list<array<string, mixed>>, partners: list<array{organisation_code: string, organisation: string, currency_code: string, products: float, commission: float}>, totals: list<array{currency_code: string, products: float, commission: float}>}
     */
    public static function handle(Agent $agent, CarbonImmutable $month, ?int $organisationId = null, ?CarbonImmutable $upTo = null): array
    {
        $month          = $month->startOfMonth();
        $purchaseOrders = self::query($agent, null, $upTo ?? $month->addMonthNoOverflow(), $organisationId)
            ->orderBy('suppliers.code')
            ->orderByRaw(self::shippedAtSql())
            ->orderBy('purchase_orders.reference')
            ->toBase()
            ->get()
            ->map(function ($row) {
                $row->products   = (float) $row->products;
                $row->commission = (float) $row->commission;
                $row->percentage = (float) $row->percentage;

                return $row;
            });

        $suppliers = $purchaseOrders->groupBy(fn ($row) => $row->supplier_code.'|'.$row->currency_code)->values()->map(fn ($rows) => [
            'code'            => $rows[0]->supplier_code,
            'name'            => $rows[0]->supplier_name,
            'currency_code'   => $rows[0]->currency_code,
            'purchase_orders' => $rows->map(fn ($row) => [
                'reference'    => $row->reference,
                'organisation' => $row->organisation,
                'shipped_at'   => CarbonImmutable::parse($row->shipped_at)->toDateString(),
                'products'     => $row->products,
                'percentage'   => $row->percentage,
                'commission'   => $row->commission,
            ])->values()->all(),
            'products'        => round($rows->sum('products'), 2),
            'commission'      => round($rows->sum('commission'), 2),
        ]);

        $leftOut = self::query($agent, $month, $month->addMonthNoOverflow(), $organisationId, withFeeCharged: true)
            ->whereRaw(self::feeChargedOnContainerSql())
            ->orderBy('purchase_orders.reference')
            ->pluck('purchase_orders.reference')
            ->all();

        return [
            'purchase_order_ids' => $purchaseOrders->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'left_out'  => $leftOut,
            'suppliers' => $suppliers->all(),
            'partners'  => $purchaseOrders->sortBy('organisation_code')->groupBy(fn ($row) => $row->organisation_code.'|'.$row->currency_code)->values()->map(fn ($rows) => [
                'organisation_code' => $rows[0]->organisation_code,
                'organisation'      => $rows[0]->organisation,
                'currency_code'     => $rows[0]->currency_code,
                'products'          => round($rows->sum('products'), 2),
                'commission'        => round($rows->sum('commission'), 2),
            ])->all(),
            'totals'    => $suppliers->groupBy('currency_code')->map(fn ($groups, $currencyCode) => [
                'currency_code' => $currencyCode,
                'products'      => round($groups->sum('products'), 2),
                'commission'    => round($groups->sum('commission'), 2),
            ])->values()->all(),
        ];
    }

    public static function billingCurrency(Agent $agent): ?Currency
    {
        return $agent->monthlyBillingCurrency ?? Currency::where('code', 'USD')->first();
    }

    /**
     * Everything a commission invoice of a month shows: the commission and its totals in the billing currency at the
     * rate of the last day of the month. This is what an issued invoice keeps.
     *
     * @return array<string, mixed>
     */
    public static function invoiceData(Agent $agent, CarbonImmutable $month, ?int $organisationId = null, ?CarbonImmutable $upTo = null): array
    {
        $month      = $month->startOfMonth();
        $commission = self::handle($agent, $month, $organisationId, $upTo);
        $currency   = self::billingCurrency($agent);
        $date       = $month->endOfMonth()->startOfDay()->min(CarbonImmutable::today());

        return [
            'commission'    => $commission,
            'up_to'         => ($upTo ?? $month->endOfMonth())->toDateString(),
            'currency_code' => $currency?->code,
            'converted'     => $currency ? self::totalsIn($commission['totals'], $currency, $date) : null,
        ];
    }

    /**
     * What the next monthly invoices will come to with the saved settings: last month's commission (so far, while that
     * month has not ended) and the retainer, in the invoice currency.
     *
     * @return array{date: string, commission_month: string|null, commission: float|null, partial: bool, retainer: float, total: float|null, currency_code: string|null}|null
     */
    public static function nextInvoiceEstimate(Agent $agent): ?array
    {
        $day = $agent->monthly_invoice_day;
        if (!$day || !$agent->issuesMonthlyInvoices()) {
            return null;
        }

        $today           = CarbonImmutable::today();
        $issueOn         = $today->day < $day ? $today->setDay($day) : $today->startOfMonth()->addMonthNoOverflow()->setDay($day);
        $commissionMonth = $agent->chargesAgentFeeMonthly() ? $issueOn->subMonthNoOverflow()->startOfMonth() : null;
        $commission      = $commissionMonth ? (self::invoiceData($agent, $commissionMonth)['converted']['commission'] ?? null) : null;
        $retainer        = $agent->chargesRetainer() ? round((float) $agent->monthly_retainer_amount, 2) : 0.0;

        return [
            'date'             => $issueOn->toDateString(),
            'commission_month' => $commissionMonth?->toDateString(),
            'commission'       => $commission,
            'partial'          => $commissionMonth !== null && $commissionMonth->gte($today->startOfMonth()),
            'retainer'         => $retainer,
            'total'            => $commissionMonth && $commission === null ? null : round(($commission ?? 0) + $retainer, 2),
            'currency_code'    => self::billingCurrency($agent)?->code,
        ];
    }

    /**
     * Each client organisation's share of the retainer of a month: its goods shipped through the agent over the 12
     * months up to that month, in the billing currency at the rate of the month's last day. With nothing shipped in
     * those months the retainer is split evenly.
     *
     * @param  list<int>  $organisationIds
     * @return array{shares: array<int, float>, goods: array<int, float>, from: string, to: string}|null null when a rate is missing
     */
    public static function retainerShares(Agent $agent, CarbonImmutable $month, array $organisationIds): ?array
    {
        $month    = $month->startOfMonth();
        $from     = $month->subMonthsNoOverflow(11);
        $currency = self::billingCurrency($agent);
        $date     = $month->endOfMonth()->startOfDay()->min(CarbonImmutable::today());
        $goods    = array_fill_keys($organisationIds, 0.0);

        foreach (self::query($agent, $from, $month->addMonthNoOverflow(), withFeeCharged: true)->whereIn('purchase_orders.organisation_id', $organisationIds)->toBase()->get() as $row) {
            $rowCurrency = Currency::where('code', $row->currency_code)->first();
            $exchange    = $rowCurrency && $currency ? self::exchangeTo($rowCurrency, $currency, $date) : null;
            if (!$exchange) {
                return null;
            }
            $goods[$row->organisation_id] += (float) $row->products * $exchange['exchange'];
        }

        $total = array_sum($goods);

        return [
            'shares' => array_map(fn (float $amount) => $total > 0 ? $amount / $total : 1 / count($goods), $goods),
            'goods'  => array_map(fn (float $amount) => round($amount, 2), $goods),
            'from'   => $from->toDateString(),
            'to'     => $month->toDateString(),
        ];
    }

    /**
     * @param  list<array{currency_code: string, products: float, commission: float}>  $totals
     * @return array{lines: list<array{currency_code: string, exchange: float, exchange_date: string, products: float, commission: float}>, products: float, commission: float}|null
     */
    private static function totalsIn(array $totals, Currency $target, CarbonImmutable $date): ?array
    {
        $lines = [];

        foreach ($totals as $total) {
            $currency = Currency::where('code', $total['currency_code'])->first();
            $exchange = $currency ? self::exchangeTo($currency, $target, $date) : null;
            if (!$exchange) {
                return null;
            }

            $lines[] = [
                'currency_code' => $total['currency_code'],
                'exchange'      => $exchange['exchange'],
                'exchange_date' => $exchange['date']->toDateString(),
                'products'      => round($total['products'] * $exchange['exchange'], 2),
                'commission'    => round($total['commission'] * $exchange['exchange'], 2),
            ];
        }

        return [
            'lines'      => $lines,
            'products'   => round(collect($lines)->sum('products'), 2),
            'commission' => round(collect($lines)->sum('commission'), 2),
        ];
    }

    /**
     * The rate of the given day, or else the latest stored rates before it.
     *
     * @return array{exchange: float, date: CarbonImmutable}|null
     */
    private static function exchangeTo(Currency $currency, Currency $usd, CarbonImmutable $date): ?array
    {
        if ($currency->id === $usd->id) {
            return ['exchange' => 1.0, 'date' => $date];
        }

        try {
            $exchange = GetHistoricCurrencyExchange::run($currency, $usd, Carbon::parse($date->toDateString()));
        } catch (Throwable) {
            $exchange = null;
        }

        if ($exchange) {
            return ['exchange' => (float) $exchange, 'date' => $date];
        }

        $pivotCode     = config('app.currency_exchange.pivot');
        $againstPivot  = fn (Currency $pivoted): ?CurrencyExchange => CurrencyExchange::where('currency_id', $pivoted->id)
            ->where('date', '<=', $date->toDateString())
            ->orderByDesc('date')
            ->first();
        $baseExchange   = $currency->code === $pivotCode ? null : $againstPivot($currency);
        $targetExchange = $usd->code === $pivotCode ? null : $againstPivot($usd);

        if (($currency->code !== $pivotCode && !$baseExchange) || ($usd->code !== $pivotCode && !$targetExchange)) {
            return null;
        }

        $baseRate   = $baseExchange ? (float) $baseExchange->exchange : 1.0;
        $targetRate = $targetExchange ? (float) $targetExchange->exchange : 1.0;
        $rateDate   = collect([$baseExchange?->date, $targetExchange?->date])->filter()->map(fn ($day) => CarbonImmutable::parse($day))->min();

        return ['exchange' => $targetRate / $baseRate, 'date' => $rateDate ?? $date];
    }
}
