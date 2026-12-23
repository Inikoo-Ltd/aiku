<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentMonthlyInvoice;

use App\Actions\OrgAction;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum;
use App\Models\Helpers\Currency;
use App\Models\Procurement\OrgAgent;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\AgentMonthlyInvoice;
use App\Models\SysAdmin\Organisation;
use Carbon\CarbonImmutable;
use Lorisleiva\Actions\ActionRequest;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The PDF of a monthly invoice: an issued one from what it was issued with, or the commission of a month not
 * issued yet as a preview.
 */
class PdfAgentMonthlyInvoice extends OrgAction
{
    use WithAgentOrganisation;

    /**
     * The agent's own staff need its accounting; the organisation it bills opens the invoice from the agent's page in
     * its procurement.
     */
    public function authorize(ActionRequest $request): bool
    {
        $module = $request->route('orgAgent') ? 'procurement' : 'accounting';

        return $request->user()->authTo("$module.{$this->organisation->id}.view");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function render(Agent $agent, AgentMonthlyInvoiceTypeEnum $type, CarbonImmutable $month, array $data, ?AgentMonthlyInvoice $invoice = null): HttpResponse
    {
        $organisation = $agent->organisation->loadMissing('address');
        $billed       = Organisation::with('address')->find($invoice?->organisation_id ?? $agent->monthly_billing_organisation_id);
        $currencyCode = $invoice?->currency->code ?? $data['currency_code'] ?? 'USD';
        $codes        = collect($data['commission']['totals'] ?? [])->pluck('currency_code')->push($currencyCode);

        $pdf = PDF::loadView('supplyChain.templates.pdf.agent-monthly-invoice', [
            'type'               => $type,
            'organisation'       => $organisation,
            'billedOrganisation' => $billed,
            'month'              => $month,
            'invoice'            => $invoice,
            'currencyCode'       => $currencyCode,
            'commission'         => $data['commission'] ?? null,
            'converted'          => $data['converted'] ?? null,
            'retainer'           => $data['retainer'] ?? null,
            'currencySymbols'    => Currency::whereIn('code', $codes)->pluck('symbol', 'code'),
        ]);

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$type->value.'-'.$organisation->slug.'-'.$month->format('Y-m').'.pdf"');
    }

    public function inOrgAgent(Organisation $organisation, OrgAgent $orgAgent, AgentMonthlyInvoice $agentMonthlyInvoice, ActionRequest $request): HttpResponse
    {
        $this->initialisation($organisation, $request);
        abort_unless($orgAgent->organisation_id === $organisation->id && $agentMonthlyInvoice->agent_id === $orgAgent->agent_id && $agentMonthlyInvoice->organisation_id === $organisation->id, 404);

        return $this->render($agentMonthlyInvoice->agent, $agentMonthlyInvoice->type, CarbonImmutable::parse($agentMonthlyInvoice->month), $agentMonthlyInvoice->data, $agentMonthlyInvoice);
    }

    public function asController(Organisation $organisation, AgentMonthlyInvoice $agentMonthlyInvoice, ActionRequest $request): HttpResponse
    {
        $this->initialisation($organisation, $request);
        abort_unless($this->getOrganisationAgent($organisation)?->id === $agentMonthlyInvoice->agent_id, 404);

        return $this->render($agentMonthlyInvoice->agent, $agentMonthlyInvoice->type, CarbonImmutable::parse($agentMonthlyInvoice->month), $agentMonthlyInvoice->data, $agentMonthlyInvoice);
    }
}
