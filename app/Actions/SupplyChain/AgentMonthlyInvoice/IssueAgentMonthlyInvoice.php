<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentMonthlyInvoice;

use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum;
use App\Models\SupplyChain\Agent;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\AgentMonthlyInvoice;
use Carbon\CarbonImmutable;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Issues the commission or retainer invoices of a month of an agent billed monthly, on its invoice day
 * (IssueAgentsMonthlyInvoices): one to the organisation set on the agent, or one to each client organisation, with the
 * commission of its own orders and its share of the retainer by its goods over the last 12 months. Each order charged is
 * marked with its invoice (purchase_orders.agent_monthly_invoice_id), so no other invoice charges it again. Issuing
 * again replaces them with what is due now, until one is paid. The commission is issued only for a month that has
 * ended, as orders shipped later in the month would change it.
 */
class IssueAgentMonthlyInvoice
{
    use AsAction;

    /**
     * @return Collection<int, AgentMonthlyInvoice>
     *
     * @throws ValidationException
     */
    public function handle(Agent $agent, AgentMonthlyInvoiceTypeEnum $type, CarbonImmutable $month, ?int $userId = null): Collection
    {
        return DB::transaction(fn () => $this->issue($agent, $type, $month, $userId));
    }

    /**
     * @return Collection<int, AgentMonthlyInvoice>
     *
     * @throws ValidationException
     */
    private function issue(Agent $agent, AgentMonthlyInvoiceTypeEnum $type, CarbonImmutable $month, ?int $userId): Collection
    {
        $month = $month->startOfMonth();
        $applies = match ($type) {
            AgentMonthlyInvoiceTypeEnum::COMMISSION => $agent->chargesAgentFeeMonthly(),
            AgentMonthlyInvoiceTypeEnum::RETAINER   => $agent->chargesRetainer(),
            AgentMonthlyInvoiceTypeEnum::COMBINED   => $agent->mergesMonthlyInvoices(),
        };
        if (!$applies) {
            throw ValidationException::withMessages(['type' => __('This agent does not issue this invoice: check its monthly invoice settings.')]);
        }
        $commissionMonth = $type === AgentMonthlyInvoiceTypeEnum::COMBINED ? $month->subMonthNoOverflow() : $month;

        $existing = AgentMonthlyInvoice::where('agent_id', $agent->id)->where('type', $type)->whereDate('month', $month)->get();
        if ($existing->contains(fn (AgentMonthlyInvoice $invoice) => $invoice->paid_at !== null)) {
            throw ValidationException::withMessages(['type' => __('This invoice is already paid.')]);
        }
        if ($type !== AgentMonthlyInvoiceTypeEnum::RETAINER && $commissionMonth->gte(CarbonImmutable::now()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => __('The commission is invoiced once the month has ended.')]);
        }
        if ($type !== AgentMonthlyInvoiceTypeEnum::COMMISSION && AgentMonthlyInvoice::where('agent_id', $agent->id)->whereIn('type', [AgentMonthlyInvoiceTypeEnum::RETAINER, AgentMonthlyInvoiceTypeEnum::COMBINED])->where('type', '!=', $type)->whereDate('month', $month)->exists()) {
            throw ValidationException::withMessages(['type' => __('The retainer of this month is already invoiced.')]);
        }
        PurchaseOrder::whereIn('agent_monthly_invoice_id', $existing->pluck('id'))->update(['agent_monthly_invoice_id' => null]);

        $currency = CalculateAgentCommission::billingCurrency($agent);
        $each     = $agent->billsEachOrganisation();
        $targets  = $each
            ? Organisation::whereIn('id', $agent->orgAgents()->select('organisation_id'))->where('id', '!=', $agent->organisation_id)->orderBy('code')->get(['id', 'code'])
            : Organisation::whereKey($agent->monthly_billing_organisation_id)->get(['id', 'code']);

        $amounts = match ($type) {
            AgentMonthlyInvoiceTypeEnum::COMMISSION => $this->commissions($agent, $month, $targets, $each),
            AgentMonthlyInvoiceTypeEnum::RETAINER   => $this->retainers($agent, $month, $targets, $each),
            AgentMonthlyInvoiceTypeEnum::COMBINED   => $this->combined($this->commissions($agent, $commissionMonth, $targets, $each), $this->retainers($agent, $month, $targets, $each), $commissionMonth),
        };

        $amounts = array_filter($amounts, fn (array $due) => $due['amount'] > 0);
        if (!$amounts) {
            throw ValidationException::withMessages(['nothing' => __('There is nothing to invoice for this month.')]);
        }

        $invoices = collect();
        foreach ($targets as $organisation) {
            if (!isset($amounts[$organisation->id])) {
                continue;
            }
            $values = [
                'group_id'    => $agent->group_id,
                'reference'   => $type->referencePrefix().'-'.strtoupper($agent->code).'-'.$month->format('Y-m').($each ? '-'.strtoupper($organisation->code) : ''),
                'currency_id' => $currency->id,
                'amount'      => $amounts[$organisation->id]['amount'],
                'data'        => $amounts[$organisation->id]['data'],
                'issued_by'   => $userId,
            ];

            $invoice = AgentMonthlyInvoice::updateOrCreate(
                ['agent_id' => $agent->id, 'type' => $type, 'month' => $month->toDateString(), 'organisation_id' => $organisation->id],
                $values
            );
            PurchaseOrder::whereIn('id', $values['data']['commission']['purchase_order_ids'] ?? [])->update(['agent_monthly_invoice_id' => $invoice->id]);
            $invoices->push($invoice);
        }

        $existing->reject(fn (AgentMonthlyInvoice $invoice) => $invoices->contains('id', $invoice->id))->each->delete();

        return $invoices;
    }

    /**
     * @param  Collection<int, Organisation>  $targets
     * @return array<int, array{amount: float, data: array<string, mixed>}>
     */
    private function commissions(Agent $agent, CarbonImmutable $month, Collection $targets, bool $each): array
    {
        $amounts = [];
        foreach ($targets as $organisation) {
            $data   = CalculateAgentCommission::invoiceData($agent, $month, $each ? $organisation->id : null);
            $amount = $data['converted']['commission'] ?? null;
            if ($amount === null) {
                throw ValidationException::withMessages(['type' => __('No exchange rate to :currency is available for this month.', ['currency' => $data['currency_code']])]);
            }
            $amounts[$organisation->id] = ['amount' => $amount, 'data' => $data];
        }

        return $amounts;
    }

    /**
     * One invoice per organisation with last month's commission and this month's retainer.
     *
     * @param  array<int, array{amount: float, data: array<string, mixed>}>  $commissions
     * @param  array<int, array{amount: float, data: array<string, mixed>}>  $retainers
     * @return array<int, array{amount: float, data: array<string, mixed>}>
     */
    private function combined(array $commissions, array $retainers, CarbonImmutable $commissionMonth): array
    {
        $amounts = [];
        foreach (array_unique([...array_keys($commissions), ...array_keys($retainers)]) as $organisationId) {
            $commission = $commissions[$organisationId] ?? ['amount' => 0.0, 'data' => []];
            $retainer   = $retainers[$organisationId] ?? ['amount' => 0.0, 'data' => []];
            $amounts[$organisationId] = [
                'amount' => round($commission['amount'] + $retainer['amount'], 2),
                'data'   => [
                    ...$commission['data'],
                    'commission_month'  => $commissionMonth->toDateString(),
                    'commission_amount' => $commission['amount'],
                    'retainer_amount'   => $retainer['amount'],
                    'retainer'          => $retainer['data']['retainer'] ?? null,
                ],
            ];
        }

        return $amounts;
    }

    /**
     * @param  Collection<int, Organisation>  $targets
     * @return array<int, array{amount: float, data: array<string, mixed>}>
     */
    private function retainers(Agent $agent, CarbonImmutable $month, Collection $targets, bool $each): array
    {
        $retainer = round((float) $agent->monthly_retainer_amount, 2);
        if (!$each) {
            return [$targets->first()?->id => ['amount' => $retainer, 'data' => []]];
        }

        $split = CalculateAgentCommission::retainerShares($agent, $month, $targets->pluck('id')->all());
        if ($split === null) {
            throw ValidationException::withMessages(['type' => __('No exchange rate to :currency is available for this month.', ['currency' => CalculateAgentCommission::billingCurrency($agent)?->code])]);
        }

        $amounts = [];
        foreach ($split['shares'] as $organisationId => $share) {
            $amounts[$organisationId] = ['amount' => round($retainer * $share, 2), 'data' => ['retainer' => ['total' => $retainer, 'share' => round($share, 4), 'goods' => $split['goods'][$organisationId], 'goods_total' => round(array_sum($split['goods']), 2), 'from' => $split['from'], 'to' => $split['to']]]];
        }
        $largest                       = collect($amounts)->sortByDesc('amount')->keys()->first();
        $amounts[$largest]['amount'] = round($amounts[$largest]['amount'] + $retainer - collect($amounts)->sum('amount'), 2);

        return $amounts;
    }
}
