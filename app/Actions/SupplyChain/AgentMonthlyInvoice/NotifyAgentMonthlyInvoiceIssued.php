<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentMonthlyInvoice;

use App\Actions\SupplyChain\DepositRequest\WithMoneyRequestRecipients;
use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Procurement\OrgAgent;
use App\Models\SupplyChain\AgentMonthlyInvoice;
use App\Notifications\AgentMonthlyInvoiceIssuedNotification;
use Carbon\CarbonImmutable;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the people who pay the agent's money requests in the invoiced organisation, and those copied on them, that a
 * monthly invoice was issued, with its PDF attached to the email, and notes on the invoice who was told.
 */
class NotifyAgentMonthlyInvoiceIssued
{
    use AsAction;
    use WithMoneyRequestRecipients;

    public function handle(AgentMonthlyInvoice $invoice): AgentMonthlyInvoice
    {
        $invoice->loadMissing(['agent.organisation', 'organisation', 'currency']);
        $orgAgent   = OrgAgent::where('agent_id', $invoice->agent_id)->where('organisation_id', $invoice->organisation_id)->first();
        $recipients = $orgAgent ? $this->recipients(['payer' => $orgAgent->moneyRequestPayerIds(), 'cc' => $orgAgent->moneyRequestCcIds()]) : collect();

        if ($recipients->isNotEmpty()) {
            $pdf    = PdfAgentMonthlyInvoice::make()->render($invoice->agent, $invoice->type, CarbonImmutable::parse($invoice->month), $invoice->data, $invoice)->getContent();
            $amount = $invoice->currency->code.' '.number_format((float) $invoice->amount, 2);

            foreach ($recipients as ['user' => $user]) {
                $route = $user->authTo("procurement.{$invoice->agent->organisation_id}.view")
                    ? ['name' => 'grp.org.agent.accounting.commission.index', 'parameters' => ['organisation' => $invoice->agent->organisation->slug]]
                    : ['name' => 'grp.org.procurement.org_agents.show', 'parameters' => ['organisation' => $invoice->organisation->slug, 'orgAgent' => $orgAgent->slug, 'tab' => 'money']];

                $this->inLanguageOf($user, function () use ($invoice, $user, $amount, $pdf, $route) {
                    $notification = new AgentMonthlyInvoiceIssuedNotification($invoice, $amount, $pdf, $route);
                    NotifyUserOnChosenChannels::run($user, UserNotificationEnum::AGENT_MONTHLY_INVOICE_ISSUED, $notification, $notification->title(), $notification->body(), route($route['name'], $route['parameters']));
                });
            }
        }

        $invoice->update(['data' => [...$invoice->data, 'notified_at' => now()->toIso8601String(), 'notified' => $recipients->map(fn (array $recipient) => $recipient['user']->contact_name ?: $recipient['user']->username)->values()->all()]]);

        return $invoice;
    }
}
