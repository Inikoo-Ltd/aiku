<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentMonthlyInvoice;

use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\AgentMonthlyInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Every day, the agents whose invoice day it is issue by themselves last month's commission (that month has ended,
 * when the agent fee is invoiced monthly) and this month's retainer, or both on one invoice when set to merge. An
 * invoice already issued is left as it is, and one with nothing to invoice (nothing shipped, no exchange rate) is
 * skipped. Each one issued is sent to the payers of the invoiced organisation.
 */
class IssueAgentsMonthlyInvoices
{
    use AsAction;

    public string $commandSignature = 'agents:issue_monthly_invoices {--date= : Y-m-d, today when empty}';

    /**
     * @return list<string> references issued
     */
    public function handle(?CarbonImmutable $date = null): array
    {
        $date   = ($date ?? CarbonImmutable::today())->startOfDay();
        $issued = [];

        foreach (Agent::whereNotNull('monthly_billing_mode')->where('monthly_invoice_day', $date->day)->get()->filter(fn (Agent $agent) => $agent->issuesMonthlyInvoices()) as $agent) {
            $due = $agent->mergesMonthlyInvoices()
                ? [[AgentMonthlyInvoiceTypeEnum::COMBINED, $date->startOfMonth()]]
                : array_values(array_filter([
                    $agent->chargesAgentFeeMonthly() ? [AgentMonthlyInvoiceTypeEnum::COMMISSION, $date->subMonthNoOverflow()->startOfMonth()] : null,
                    $agent->chargesRetainer() ? [AgentMonthlyInvoiceTypeEnum::RETAINER, $date->startOfMonth()] : null,
                ]));

            foreach ($due as [$type, $month]) {
                if (AgentMonthlyInvoice::where('agent_id', $agent->id)->where('type', $type)->whereDate('month', $month)->exists()) {
                    continue;
                }

                try {
                    foreach (IssueAgentMonthlyInvoice::make()->handle($agent, $type, $month) as $invoice) {
                        $issued[] = $invoice->reference;
                        NotifyAgentMonthlyInvoiceIssued::run($invoice);
                    }
                } catch (ValidationException) {
                    continue;
                }
            }
        }

        return $issued;
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $date   = $command->option('date');
        $issued = $this->handle($date ? CarbonImmutable::parse($date) : null);
        $command->info($issued ? 'Issued: '.implode(', ', $issued) : 'Nothing to issue');

        return 0;
    }
}
