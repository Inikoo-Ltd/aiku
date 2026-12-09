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
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Throwable;

/**
 * Every day, each agent billed monthly whose invoice day of this month has come issues what is still due: last month's
 * commission (when the agent fee is invoiced monthly) and this month's retainer, both on one invoice when it charges
 * both. A day missed (the day moved earlier, the server down) is caught up the next day. The retainer is issued once a
 * month, on its own or combined. The commission takes the orders shipped up to the end of last month that no invoice
 * charged yet, so whatever the agent invoiced straight after a dispatch is not charged again. With nothing to invoice
 * yet it tries again the next day; any other failure is reported and the other agents go on. Each
 * one issued is sent to the payers of the invoiced organisation.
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
        $month  = $date->startOfMonth();
        $issued = [];

        foreach (Agent::whereNotNull('monthly_billing_mode')->where('monthly_invoice_day', '<=', $date->day)->get()->filter(fn (Agent $agent) => $agent->issuesMonthlyInvoices()) as $agent) {
            foreach ($this->due($agent, $month) as [$type, $invoiceMonth]) {
                try {
                    foreach (IssueAgentMonthlyInvoice::make()->handle($agent, $type, $invoiceMonth) as $invoice) {
                        $issued[] = $invoice->reference;
                        try {
                            NotifyAgentMonthlyInvoiceIssued::run($invoice);
                        } catch (Throwable $exception) {
                            report($exception);
                        }
                    }
                } catch (ValidationException $exception) {
                    if (!array_key_exists('nothing', $exception->errors())) {
                        report(new RuntimeException("Agent $agent->code could not issue its {$type->value} invoice of {$invoiceMonth->format('Y-m')}: ".implode(' ', Arr::flatten($exception->errors()))));
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }

        return $issued;
    }

    /**
     * @return list<array{AgentMonthlyInvoiceTypeEnum, CarbonImmutable}>
     */
    private function due(Agent $agent, CarbonImmutable $month): array
    {
        $issued = fn (AgentMonthlyInvoiceTypeEnum $type, CarbonImmutable $invoiceMonth) => AgentMonthlyInvoice::where('agent_id', $agent->id)->where('type', $type)->whereDate('month', $invoiceMonth)->exists();
        $combinedIssued = $issued(AgentMonthlyInvoiceTypeEnum::COMBINED, $month);

        $commission = $agent->chargesAgentFeeMonthly();
        $retainer   = $agent->chargesRetainer() && !$combinedIssued && !$issued(AgentMonthlyInvoiceTypeEnum::RETAINER, $month);

        if ($commission && $retainer) {
            return [[AgentMonthlyInvoiceTypeEnum::COMBINED, $month]];
        }

        return array_values(array_filter([
            $commission ? [AgentMonthlyInvoiceTypeEnum::COMMISSION, $month->subMonthNoOverflow()] : null,
            $retainer ? [AgentMonthlyInvoiceTypeEnum::RETAINER, $month] : null,
        ]));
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
